<?php

namespace App\Http\Controllers;

use App\Enums\SantriImportStatus;
use App\Enums\UserRole;
use App\Jobs\ProcessSantriImport;
use App\Models\AnggotaPeriodeSik;
use App\Models\Kelompok;
use App\Models\PeriodeSik;
use App\Models\Santri;
use App\Models\SantriImportBatch;
use App\Models\User;
use App\Services\SantriImportService;
use App\Services\SantriSpreadsheet;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SantriController extends Controller
{
    public function __construct(private readonly SantriImportService $importService)
    {
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['Aktif', 'Tidak Aktif'])],
            'periode_sik_id' => ['nullable', 'integer', 'exists:periode_sik,id'],
            'kelompok_id' => [
                'nullable',
                'integer',
                'exists:kelompok,id',
                function (string $attribute, mixed $value, $fail) use ($request): void {
                    $periodeId = $request->input('periode_sik_id');

                    if ($value === null || $value === '' || empty($periodeId)) {
                        return;
                    }

                    if (! Kelompok::query()->whereKey($value)->where('periode_sik_id', $periodeId)->exists()) {
                        $fail('Kelompok harus berada pada periode yang dipilih.');
                    }
                },
            ],
        ], [
            'kelompok_id.exists' => 'Kelompok yang dipilih tidak ditemukan.',
        ]);

        $query = Santri::query();

        if (filled($filters['search'] ?? null)) {
            $search = trim($filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder->where('nomor_induk', 'like', "%{$search}%")
                    ->orWhere('nama', 'like', "%{$search}%");
            });
        }

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        $membershipFilters = array_filter([
            'periode_sik_id' => $filters['periode_sik_id'] ?? null,
            'kelompok_id' => $filters['kelompok_id'] ?? null,
        ], fn ($value): bool => filled($value));

        if ($membershipFilters !== []) {
            $query->whereHas('anggotaPeriode', function ($builder) use ($membershipFilters): void {
                foreach ($membershipFilters as $column => $value) {
                    $builder->where($column, $value);
                }
            });

            $query->with(['anggotaPeriode' => function ($builder) use ($membershipFilters): void {
                foreach ($membershipFilters as $column => $value) {
                    $builder->where($column, $value);
                }

                $builder->with(['periode', 'kelompok']);
            }]);
        } else {
            $query->with(['anggotaPeriodeTerbaru.periode', 'anggotaPeriodeTerbaru.kelompok']);
        }

        $santris = $query->with('fingerprint')->latest()->paginate(15)->withQueryString();
        $totalSantri = Santri::query()->count();
        $santriAktif = Santri::query()->where('status', 'Aktif')->count();
        $periodes = PeriodeSik::query()->orderByDesc('tahun')->orderByDesc('id')->get();
        $kelompoks = Kelompok::query()
            ->with('periode')
            ->where('status', 'Aktif')
            ->orderBy('nama_kelompok')
            ->get();

        return view('santris.index', compact(
            'santris', 'filters', 'totalSantri', 'santriAktif', 'periodes', 'kelompoks'
        ));
    }

    public function importForm(Request $request): View
    {
        $oldToken = $request->session()->pull('santri_import_token');
        $request->session()->forget('santri_import_corrections');
        $request->session()->forget('santri_import_periode_id');

        if (is_string($oldToken) && Str::isUuid($oldToken)) {
            Storage::disk('local')->delete($this->importService->importStoragePath((int) $request->user()->id, $oldToken));
        }

        return view('santris.import', [
            'periodes' => PeriodeSik::query()
                ->where('status', 'Aktif')
                ->orderByDesc('tahun')
                ->orderBy('nama_periode')
                ->get(),
        ]);
    }

    public function downloadImportTemplate(Request $request, SantriSpreadsheet $spreadsheet): StreamedResponse
    {
        $validated = $request->validate([
            'periode_sik_id' => ['nullable', 'integer', 'exists:periode_sik,id'],
            'periode' => ['nullable', 'string', 'max:100'],
        ]);
        $periodName = trim((string) ($validated['periode'] ?? ''));

        if ($periodName === '') {
            $activePeriods = PeriodeSik::query()->where('status', 'Aktif');
            $period = isset($validated['periode_sik_id'])
                ? (clone $activePeriods)->find($validated['periode_sik_id'])
                : null;
            $period ??= (clone $activePeriods)
                ->orderByDesc('tahun')
                ->orderByDesc('tanggal_mulai')
                ->first();
            $periodName = (string) $period?->nama_periode;
        }

        return response()->streamDownload(
            function () use ($spreadsheet, $periodName): void {
                echo $spreadsheet->template($periodName !== '' ? $periodName : null);
            },
            'template-data-santri.xlsx',
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'no-store, private',
            ]
        );
    }

    public function downloadImportCredentials(Request $request, string $token): BinaryFileResponse
    {
        $batch = SantriImportBatch::query()->where('credentials_token', $token)->first();

        abort_unless(
            $batch !== null
            && (int) $batch->user_id === (int) $request->user()->id
            && $batch->status === SantriImportStatus::Berhasil,
            403
        );

        $path = $this->importService->credentialsStoragePath((int) $batch->user_id, $token);
        abort_unless(Storage::disk('local')->exists($path), 404);

        $batch->forceFill(['credentials_token' => null])->save();

        return response()->download(
            Storage::disk('local')->path($path),
            'kredensial-santri.csv',
            ['Cache-Control' => 'no-store, private']
        )->deleteFileAfterSend(true);
    }

    public function previewImport(Request $request, SantriSpreadsheet $spreadsheet): View|RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'max:10240'],
            'periode_sik_id' => ['nullable', 'integer', Rule::exists('periode_sik', 'id')->where('status', 'Aktif')],
        ]);

        try {
            $rows = $spreadsheet->read($request->file('file')->getPathname());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File Excel belum memiliki baris data.']);
        }

        $oldToken = $request->session()->get('santri_import_token');

        if (is_string($oldToken) && Str::isUuid($oldToken)) {
            Storage::disk('local')->delete($this->importService->importStoragePath((int) $request->user()->id, $oldToken));
        }

        $token = (string) Str::uuid();
        $path = $this->importService->importStoragePath((int) $request->user()->id, $token);

        if (! Storage::disk('local')->put($path, $request->file('file')->getContent())) {
            throw ValidationException::withMessages(['file' => 'File Excel tidak dapat disimpan untuk proses pratinjau.']);
        }

        $request->session()->put('santri_import_token', $token);
        $request->session()->forget('santri_import_corrections');

        if (! empty($validated['periode_sik_id'])) {
            $request->session()->put('santri_import_periode_id', (int) $validated['periode_sik_id']);
        } else {
            $request->session()->forget('santri_import_periode_id');
        }

        return $this->renderImportPreview($request, $rows);
    }

    public function recheckImport(Request $request, SantriSpreadsheet $spreadsheet): View|RedirectResponse
    {
        $validated = $request->validate([
            'import_token' => ['required', 'uuid'],
            'corrections' => ['nullable', 'array'],
            'corrections.*' => ['array:kelompok'],
            'corrections.*.kelompok' => ['nullable', 'string', 'max:20'],
        ]);

        abort_unless(hash_equals((string) $request->session()->get('santri_import_token'), $validated['import_token']), 403);

        $path = $this->importService->importStoragePath((int) $request->user()->id, $validated['import_token']);

        if (! Storage::disk('local')->exists($path)) {
            $request->session()->forget('santri_import_token');

            return redirect()->route('santris.import')
                ->withErrors(['file' => 'File pratinjau sudah kedaluwarsa. Silakan unggah kembali.']);
        }

        try {
            $rows = $spreadsheet->read(Storage::disk('local')->path($path));
        } catch (RuntimeException $exception) {
            return redirect()->route('santris.import')
                ->withErrors(['file' => $exception->getMessage()]);
        }

        $corrections = $this->importService->normalizeCorrections($validated['corrections'] ?? [], $rows);
        $request->session()->put('santri_import_corrections', $corrections);

        return $this->renderImportPreview($request, $rows, $corrections);
    }

    public function commitImport(Request $request, SantriSpreadsheet $spreadsheet): RedirectResponse|View
    {
        $validated = $request->validate([
            'import_token' => ['required', 'uuid'],
            'corrections' => ['nullable', 'array'],
            'corrections.*' => ['array:kelompok'],
            'corrections.*.kelompok' => ['nullable', 'string', 'max:20'],
        ]);

        $existingBatch = SantriImportBatch::query()
            ->where('import_token', $validated['import_token'])
            ->where('user_id', $request->user()->id)
            ->first();

        if ($existingBatch !== null) {
            $request->session()->forget('santri_import_token');
            $request->session()->forget('santri_import_corrections');
            $request->session()->forget('santri_import_periode_id');

            return redirect()->route('santris.import.status', $existingBatch);
        }

        abort_unless(hash_equals((string) $request->session()->get('santri_import_token'), $validated['import_token']), 403);

        $path = $this->importService->importStoragePath((int) $request->user()->id, $validated['import_token']);

        if (! Storage::disk('local')->exists($path)) {
            $request->session()->forget('santri_import_token');

            return redirect()->route('santris.import')
                ->withErrors(['file' => 'File pratinjau sudah kedaluwarsa. Silakan unggah kembali.']);
        }

        try {
            $rows = $spreadsheet->read(Storage::disk('local')->path($path));
        } catch (RuntimeException $exception) {
            return redirect()->route('santris.import')
                ->withErrors(['file' => $exception->getMessage()]);
        }

        $corrections = $this->importService->normalizeCorrections(
            $validated['corrections'] ?? $request->session()->get('santri_import_corrections', []),
            $rows
        );
        $request->session()->put('santri_import_corrections', $corrections);
        $rows = $this->importService->applyCorrections($rows, $corrections);
        $selectedPeriodId = $request->session()->get('santri_import_periode_id');
        $preview = $this->importService->analyze($rows, is_numeric($selectedPeriodId) ? (int) $selectedPeriodId : null);
        $validRows = array_values(array_filter($preview['rows'], fn (array $row): bool => $row['category'] === 'valid'));

        if ($validRows === []) {
            return $this->renderImportPreview($request, $rows, $corrections);
        }

        $batch = $this->queueImportBatch(
            $request,
            $validated['import_token'],
            $path,
            $corrections,
            $preview,
            is_numeric($selectedPeriodId) ? (int) $selectedPeriodId : null
        );

        try {
            ProcessSantriImport::dispatch($batch->id)->afterCommit();
        } catch (Throwable $exception) {
            report($exception);
            $batch->refresh();

            if ($batch->status === SantriImportStatus::Menunggu) {
                $batch->forceFill([
                    'status' => SantriImportStatus::Gagal,
                    'error_message' => 'Import tidak dapat dimulai karena antrean gagal. Periksa konfigurasi queue lalu unggah ulang file.',
                    'finished_at' => now(),
                ])->save();
            }
        }

        $request->session()->forget('santri_import_token');
        $request->session()->forget('santri_import_corrections');
        $request->session()->forget('santri_import_periode_id');

        return redirect()->route('santris.import.status', $batch);
    }

    public function importStatus(Request $request, SantriImportBatch $batch): View
    {
        abort_unless((int) $batch->user_id === (int) $request->user()->id, 403);

        return view('santris.import-status', ['batch' => $batch]);
    }

    public function retryImport(Request $request, SantriImportBatch $batch): RedirectResponse
    {
        abort_unless((int) $batch->user_id === (int) $request->user()->id, 403);

        $isStale = $batch->status === SantriImportStatus::Diproses
            && $batch->started_at !== null
            && $batch->started_at->lt(now()->subMinutes(15));

        abort_unless($isStale, 422);

        try {
            ProcessSantriImport::dispatch($batch->id)->afterCommit();
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('santris.import.status', $batch)
                ->withErrors(['queue' => 'Antrean import belum dapat dijalankan. Periksa konfigurasi queue.']);
        }

        return redirect()->route('santris.import.status', $batch);
    }

    /**
     * @param  array<int, array{kelompok: string}>  $corrections
     * @param  array{rows: list<array<string, mixed>>, valid: int, invalid: int, duplicate: int, total: int}  $preview
     */
    private function queueImportBatch(
        Request $request,
        string $importToken,
        string $filePath,
        array $corrections,
        array $preview,
        ?int $selectedPeriodId
    ): SantriImportBatch {
        $userId = (int) $request->user()->id;

        $existing = SantriImportBatch::query()
            ->where('import_token', $importToken)
            ->where('user_id', $userId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return SantriImportBatch::create([
                'token' => (string) Str::uuid(),
                'import_token' => $importToken,
                'user_id' => $userId,
                'file_path' => $filePath,
                'corrections' => $corrections,
                'periode_sik_id' => $selectedPeriodId,
                'status' => SantriImportStatus::Menunggu,
                'total_rows' => $preview['total'],
                'valid_rows' => $preview['valid'],
                'invalid_rows' => $preview['invalid'],
                'duplicate_rows' => $preview['duplicate'],
            ]);
        } catch (QueryException $exception) {
            $existing = SantriImportBatch::query()
                ->where('import_token', $importToken)
                ->where('user_id', $userId)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function create(): View
    {
        return view('santris.create');
    }

    /**
     * @param  list<array{row: int, sheet: string, nomor_induk: string, nama: string, program_studi: string, kelompok: string, periode: string, status: string, email: string}>  $rows
     * @param  array<int, array{kelompok: string}>  $corrections
     */
    private function renderImportPreview(Request $request, array $rows, array $corrections = []): View
    {
        $rows = $this->importService->applyCorrections($rows, $corrections);
        $selectedPeriodId = $request->session()->get('santri_import_periode_id');
        $selectedPeriod = is_numeric($selectedPeriodId)
            ? PeriodeSik::query()->find((int) $selectedPeriodId)
            : null;

        return view('santris.import-preview', [
            'preview' => $this->importService->analyze($rows, $selectedPeriod?->id),
            'importToken' => $request->session()->get('santri_import_token'),
            'selectedPeriod' => $selectedPeriod,
        ]);
    }


    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_induk' => ['required', 'string', 'max:255', 'regex:/^[0-9]+$/', 'unique:santris,nomor_induk'],
            'nama' => ['required', 'string', 'max:255'],
            'email' => [
                Rule::requiredIf(config('sik.auth.require_email_verification')),
                'nullable',
                'string',
                'lowercase',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'jenis_kelamin' => ['nullable', Rule::in(['Laki-laki', 'Perempuan'])],
            'program_studi' => ['nullable', 'string', 'max:255'],
            'fingerprint_id' => ['nullable', 'string', 'max:255', 'unique:fingerprints,fingerprint_id'],
            'status' => ['required', Rule::in(['Aktif', 'Tidak Aktif'])],
        ], [
            'nomor_induk.regex' => 'NIM hanya boleh berisi angka 0-9.',
            'nomor_induk.unique' => 'NIM sudah terdaftar.',
        ]);

        $temporaryPassword = Str::random(12);
        $fingerprintId = $validated['fingerprint_id'] ?? null;
        $accountEmail = $validated['email'] ?? strtolower($validated['nomor_induk']).'@sik.test';
        unset($validated['email']);
        unset($validated['fingerprint_id']);

        $user = DB::transaction(function () use ($validated, $temporaryPassword, $fingerprintId, $accountEmail): User {
            $user = new User;

            $user->name = $validated['nama'];
            $user->email = $accountEmail;
            $user->email_verified_at = config('sik.auth.require_email_verification') ? null : now();
            $user->password = $temporaryPassword;
            $user->role = UserRole::Santri;
            $user->must_change_password = true;

            $user->save();

            $validated['user_id'] = $user->id;

            $santri = Santri::create($validated);

            if (filled($fingerprintId)) {
                $santri->fingerprint()->create([
                    'fingerprint_id' => $fingerprintId,
                    'tanggal_pendaftaran' => now()->toDateString(),
                    'status' => 'Aktif',
                ]);
            }

            return $user;
        });

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return redirect()->route('santris.index')
            ->with('success', 'Data santri dan akun login berhasil dibuat.')
            ->with('account_created', [
                'nomor_induk' => $validated['nomor_induk'],
                'email' => $accountEmail,
                'password' => $temporaryPassword,
            ]);
    }

    public function edit(Santri $santri): View
    {
        $santri->load('fingerprint');

        return view('santris.edit', compact('santri'));
    }

    public function show(Santri $santri): View
    {
        $santri->load([
            'user',
            'fingerprint',
            'anggotaPeriode.periode',
            'anggotaPeriode.kelompok',
        ]);

        return view('santris.show', compact('santri'));
    }

    public function update(Request $request, Santri $santri): RedirectResponse
    {
        $santri->load(['user', 'fingerprint']);

        $validated = $request->validate([
            'nomor_induk' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, $fail) use ($santri): void {
                    if ((string) $value === (string) $santri->nomor_induk) {
                        return;
                    }

                    if (preg_match('/^[0-9]+$/', (string) $value) !== 1) {
                        $fail('NIM hanya boleh berisi angka 0-9.');
                    }
                },
                Rule::unique('santris')->ignore($santri->id),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'email' => [
                Rule::requiredIf(config('sik.auth.require_email_verification')),
                'nullable',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($santri->user_id),
            ],
            'jenis_kelamin' => ['nullable', Rule::in(['Laki-laki', 'Perempuan'])],
            'program_studi' => ['nullable', 'string', 'max:255'],
            'fingerprint_id' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('fingerprints', 'fingerprint_id')->ignore($santri->fingerprint?->id),
            ],
            'status' => ['required', Rule::in(['Aktif', 'Tidak Aktif'])],
        ], [
            'nomor_induk.unique' => 'NIM sudah terdaftar.',
        ]);

        $fingerprintId = $validated['fingerprint_id'] ?? null;
        $accountEmail = $validated['email'] ?? $santri->user?->email;
        unset($validated['fingerprint_id']);
        unset($validated['email']);

        DB::transaction(function () use ($santri, $validated, $fingerprintId, $accountEmail): void {
            $santri->update($validated);

            if ($santri->user !== null) {
                $santri->user->name = $validated['nama'];

                if ($accountEmail !== null && $santri->user->email !== $accountEmail) {
                    $santri->user->email = $accountEmail;
                    $santri->user->email_verified_at = config('sik.auth.require_email_verification') ? null : now();
                }

                $santri->user->save();
            }

            if (filled($fingerprintId)) {
                $fingerprint = $santri->fingerprint()->firstOrNew();
                $fingerprint->fingerprint_id = $fingerprintId;
                $fingerprint->tanggal_pendaftaran ??= now()->toDateString();
                $fingerprint->status ??= 'Aktif';
                $fingerprint->save();
            }
        });

        if ($santri->user !== null && ! $santri->user->hasVerifiedEmail()) {
            $santri->user->sendEmailVerificationNotification();
        }

        return redirect()->route('santris.index')
            ->with('success', 'Data santri berhasil diperbarui.');
    }

    public function destroy(Santri $santri): RedirectResponse
    {
        $hasHistory = $santri->absensi()->exists()
            || $santri->nilai()->exists()
            || $santri->kelulusan()->exists()
            || $santri->sertifikat()->exists()
            || $santri->rekapKehadiran()->exists()
            || AnggotaPeriodeSik::where('santri_id', $santri->id)->exists();

        if ($hasHistory) {
            return back()->with(
                'error',
                'Data santri tidak dapat dihapus karena masih memiliki riwayat akademik atau kehadiran.'
            );
        }

        try {
            DB::transaction(function () use ($santri): void {
                $santri->user?->delete();
                $santri->delete();
            });
        } catch (QueryException) {
            return back()->with(
                'error',
                'Data santri tidak dapat dihapus karena masih memiliki data terkait.'
            );
        }

        return redirect()->route('santris.index')
            ->with('success', 'Data santri berhasil dihapus.');
    }
}
