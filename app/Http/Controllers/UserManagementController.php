<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AbsensiDosen;
use App\Models\AbsensiSik;
use App\Models\BuktiKetidakhadiran;
use App\Models\InfrastrukturSik;
use App\Models\RiwayatAbsensi;
use App\Models\RiwayatPerubahanAbsensi;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    private const CODE_GENERATION_ATTEMPTS = 5;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['Aktif', 'Tidak Aktif'])],
        ]);

        $userQuery = User::query()
            ->with('infrastrukturSik.kelompok')
            ->where('role', UserRole::InfrastrukturSik->value);

        if (filled($filters['search'] ?? null)) {
            $search = trim($filters['search']);
            $userQuery->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('infrastrukturSik', function ($profileQuery) use ($search): void {
                        $profileQuery->where('nip', 'like', "%{$search}%")
                            ->orWhereHas('kelompok', fn ($groupQuery) => $groupQuery->where('nama_kelompok', 'like', "%{$search}%"));
                    });
            });
        }

        if (filled($filters['status'] ?? null)) {
            $userQuery->whereHas('infrastrukturSik', fn ($query) => $query->where('status', $filters['status']));
        }

        $users = $userQuery->latest()
            ->paginate(15)
            ->withQueryString()
            ->through(function (User $user): User {
                $kelompokNames = $user->infrastrukturSik?->kelompok
                    ->pluck('nama_kelompok')
                    ->filter()
                    ->sort()
                    ->values()
                    ->all() ?? [];

                $user->setAttribute('dosen_kelompok', $kelompokNames);

                return $user;
            });

        $totalDosen = User::query()
            ->where('role', UserRole::InfrastrukturSik->value)
            ->count();
        $dosenAktif = User::query()
            ->where('role', UserRole::InfrastrukturSik->value)
            ->whereHas('infrastrukturSik', fn ($query) => $query->where('status', 'Aktif'))
            ->count();
        $absensiDosenAvailable = Schema::hasTable('absensi_dosen');

        $profileIds = $users->getCollection()
            ->map(fn (User $user): ?int => $user->infrastrukturSik?->id)
            ->filter()
            ->values();
        $attendanceSummaries = $absensiDosenAvailable && $profileIds->isNotEmpty()
            ? AbsensiDosen::query()
                ->whereIn('infrastruktur_sik_id', $profileIds)
                ->selectRaw('infrastruktur_sik_id, COUNT(*) as total_pertemuan')
                ->selectRaw("SUM(CASE WHEN status = 'Hadir' THEN 1 ELSE 0 END) as total_hadir")
                ->groupBy('infrastruktur_sik_id')
                ->get()
                ->keyBy('infrastruktur_sik_id')
            : collect();

        $users->getCollection()->each(function (User $user) use ($attendanceSummaries): void {
            $summary = $attendanceSummaries->get($user->infrastrukturSik?->id);
            $meetings = (int) ($summary?->total_pertemuan ?? 0);
            $present = (int) ($summary?->total_hadir ?? 0);

            $user->setAttribute('dosen_attendance_count', $meetings);
            $user->setAttribute('dosen_attendance_present', $present);
            $user->setAttribute('dosen_attendance_percentage', $meetings > 0 ? round(($present / $meetings) * 100, 1) : null);
        });

        return view('users.index', compact('users', 'totalDosen', 'dosenAktif', 'filters', 'absensiDosenAvailable'));
    }

    public function create(): View
    {
        return view('users.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizeEmailInput($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => $this->emailValidationRules(),
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.max' => 'Nama lengkap tidak boleh lebih dari 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $temporaryPassword = Str::random(14);
        $user = null;

        for ($attempt = 1; $attempt <= self::CODE_GENERATION_ATTEMPTS; $attempt++) {
            try {
                $user = DB::transaction(function () use ($validated, $temporaryPassword): User {
                    $kode = $this->nextInstructorCode();

                    $user = new User;
                    $user->name = $validated['name'];
                    $user->email = $validated['email'];
                    $user->email_verified_at = config('sik.auth.require_email_verification') ? null : now();
                    $user->password = $temporaryPassword;
                    $user->must_change_password = true;
                    $user->role = UserRole::InfrastrukturSik;
                    $user->save();

                    $this->syncRoleProfile($user, 'Aktif', ['nip' => $kode]);

                    return $user;
                });

                break;
            } catch (QueryException $exception) {
                if ($this->isDuplicateEmailViolation($exception)) {
                    return back()->withInput()->withErrors([
                        'email' => 'Email sudah terdaftar pada akun lain.',
                    ]);
                }

                if (! $this->isRetryableInstructorCodeException($exception)) {
                    throw $exception;
                }

                if ($attempt === self::CODE_GENERATION_ATTEMPTS) {
                    return back()->withInput()->withErrors([
                        'name' => 'Kode instruktur gagal dibuat karena proses penyimpanan sedang sibuk. Silakan coba lagi.',
                    ]);
                }

                usleep(50_000 * $attempt);
            }
        }

        if (! $user instanceof User) {
            return back()->withInput()->withErrors([
                'name' => 'Akun instruktur gagal dibuat. Silakan coba lagi.',
            ]);
        }

        $this->sendEmailVerificationIfNeeded($user);

        return redirect()->route('users.index')
            ->with('success', 'Data instruktur berhasil dibuat. Sampaikan kredensial sementara ini kepada pemilik akun.')
            ->with('account_created', [
                'name' => $user->name,
                'email' => $user->email,
                'password' => $temporaryPassword,
            ]);
    }

    public function edit(User $user): View
    {
        abort_unless($user->resolvedRole() === UserRole::InfrastrukturSik, 404);

        $user->load('infrastrukturSik');
        $status = $user->infrastrukturSik?->status;

        return view('users.edit', compact('user', 'status'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->resolvedRole() === UserRole::InfrastrukturSik, 404);

        $this->normalizeEmailInput($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => $this->emailValidationRules($user),
            'password' => ['nullable', 'confirmed', Password::min(8)],
            'status' => ['nullable', Rule::in(['Aktif', 'Tidak Aktif'])],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.max' => 'Nama lengkap tidak boleh lebih dari 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'status.in' => 'Status instruktur tidak valid.',
        ]);

        $emailChanged = $user->email !== $validated['email'];

        try {
            DB::transaction(function () use ($user, $validated, $emailChanged): void {
                $user->name = $validated['name'];
                $user->email = $validated['email'];

                if ($emailChanged) {
                    $user->email_verified_at = config('sik.auth.require_email_verification') ? null : now();
                }

                if (filled($validated['password'] ?? null)) {
                    $user->password = $validated['password'];
                    $user->must_change_password = true;
                }

                $user->save();
                $this->syncRoleProfile($user, $validated['status'] ?? null);
            });
        } catch (QueryException $exception) {
            if ($this->isDuplicateEmailViolation($exception)) {
                return back()->withInput()->withErrors([
                    'email' => 'Email sudah terdaftar pada akun lain.',
                ]);
            }

            throw $exception;
        }

        $this->sendEmailVerificationIfNeeded($user);

        return redirect()->route('users.index')
            ->with('success', 'Data akun berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->resolvedRole() === UserRole::InfrastrukturSik, 404);

        if ((int) $user->id === (int) $request->user()->id) {
            return back()->with('error', 'Akun yang sedang digunakan tidak dapat dihapus.');
        }

        $instruktur = $user->infrastrukturSik;

        if ($instruktur instanceof InfrastrukturSik && $this->hasOperationalData($instruktur)) {
            return back()->with(
                'error',
                'Akun instruktur tidak dapat dihapus karena masih terkait data operasional; nonaktifkan statusnya sebagai gantinya.'
            );
        }

        if ($instruktur instanceof InfrastrukturSik && str_starts_with((string) $instruktur->nip, 'INS-')) {
            return back()->with(
                'error',
                'Instruktur dengan kode instruktur tidak dapat dihapus agar kode tidak digunakan ulang; nonaktifkan statusnya sebagai gantinya.'
            );
        }

        try {
            $user->delete();
        } catch (QueryException) {
            return back()->with('error', 'Akun tidak dapat dihapus karena masih memiliki data terkait.');
        }

        return redirect()->route('users.index')->with('success', 'Akun berhasil dihapus.');
    }

    /**
     * Menyeragamkan email sebelum validasi agar kapitalisasi dan spasi tidak
     * memengaruhi format, keunikan, maupun nilai yang disimpan.
     */
    private function normalizeEmailInput(Request $request): void
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
    }

    /**
     * Aturan email dengan pemeriksaan keunikan yang tidak membedakan
     * kapitalisasi, termasuk terhadap data lama yang tersimpan campur huruf.
     *
     * @return array<int, mixed>
     */
    private function emailValidationRules(?User $user = null): array
    {
        $ignoreUserId = $user?->getKey();

        return [
            'required',
            'string',
            'email',
            'max:255',
            function (string $attribute, mixed $value, \Closure $fail) use ($ignoreUserId): void {
                if (! is_string($value) || $value === '') {
                    return;
                }

                $exists = User::query()
                    ->whereRaw('LOWER(email) = ?', [Str::lower($value)])
                    ->when(
                        $ignoreUserId !== null,
                        fn ($query) => $query->where('id', '!=', $ignoreUserId)
                    )
                    ->exists();

                if ($exists) {
                    $fail('Email sudah terdaftar pada akun lain.');
                }
            },
        ];
    }

    /** @param array<string, mixed> $details */
    private function syncRoleProfile(User $user, ?string $status = null, array $details = []): void
    {
        match ($user->role) {
            UserRole::Admin => $user->admin()->updateOrCreate([], ['nama' => $user->name]),
            UserRole::InfrastrukturSik => $user->infrastrukturSik()->updateOrCreate([], $this->profileData($user, $status, $details)),
            UserRole::KaLabMutu => $user->kaLabMutu()->updateOrCreate([], $this->profileData($user, $status)),
            UserRole::Santri => null,
        };
    }

    /**
     * @return array<string, string>
     */
    private function profileData(User $user, ?string $status, array $details = []): array
    {
        $data = [
            'nama' => $user->name,
            'email' => $user->email,
        ];

        if ($status !== null) {
            $data['status'] = $status;
        }

        foreach (['nip', 'program_studi'] as $field) {
            if (array_key_exists($field, $details)) {
                $data[$field] = $details[$field];
            }
        }

        return $data;
    }

    /**
     * Membuat kode instruktur berikutnya dari kode berformat INS-#### yang
     * sudah tersimpan. Kode lama yang tidak mengikuti format tersebut tidak
     * diubah dan tidak dihitung sebagai urutan baru.
     */
    private function nextInstructorCode(): string
    {
        $highestSequence = InfrastrukturSik::query()
            ->where('nip', 'like', 'INS-%')
            ->lockForUpdate()
            ->pluck('nip')
            ->reduce(function (int $carry, string $code): int {
                if (preg_match('/^INS-(\d+)$/', $code, $matches) === 1) {
                    return max($carry, (int) $matches[1]);
                }

                return $carry;
            }, 0);

        return 'INS-'.str_pad((string) ($highestSequence + 1), 4, '0', STR_PAD_LEFT);
    }

    private function isDuplicateInstructorCodeViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        // SQLite: "UNIQUE constraint failed: infrastruktur_siks.nip".
        // MySQL/MariaDB menyebut nama index pada pesan duplicate entry.
        return str_contains($message, 'infrastruktur_siks.nip')
            || str_contains($message, 'infrastruktur_siks_nip_unique')
            || str_contains($message, "for key 'nip'");
    }

    private function isDuplicateEmailViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        // Jangan memakai isi nilai (mis. email berisi "nip") untuk menebak
        // kolom; gunakan nama tabel/index agar klasifikasi tetap tepat.
        return str_contains($message, 'users.email')
            || str_contains($message, 'users_email_unique')
            || str_contains($message, "for key 'email'");
    }

    private function isRetryableInstructorCodeException(QueryException $exception): bool
    {
        return $this->isDuplicateInstructorCodeViolation($exception)
            || $this->isDeadlockOrLockTimeoutViolation($exception);
    }

    private function isDeadlockOrLockTimeoutViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = $exception->errorInfo[1] ?? null;

        if (in_array($sqlState, ['40001', '40P01'], true)) {
            return true;
        }

        // MySQL/MariaDB: 1213 = deadlock, 1205 = lock wait timeout.
        return in_array($driverCode, [1205, 1213], true);
    }

    private function sendEmailVerificationIfNeeded(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function hasOperationalData(InfrastrukturSik $instruktur): bool
    {
        $hasAbsensiDosen = Schema::hasTable('absensi_dosen')
            && ($instruktur->absensiDosen()->exists()
                || AbsensiDosen::where('dicatat_oleh', $instruktur->user_id)->exists());

        $hasRiwayatPerubahanAbsensi = Schema::hasTable('riwayat_perubahan_absensi')
            && (RiwayatPerubahanAbsensi::where('instruktur_id', $instruktur->id)->exists()
                || RiwayatPerubahanAbsensi::where('actor_user_id', $instruktur->user_id)->exists());

        return $instruktur->jadwal()->exists()
            || $instruktur->nilai()->exists()
            || $instruktur->kelompok()->exists()
            || $instruktur->pertemuanPengganti()->exists()
            || $hasAbsensiDosen
            || AbsensiSik::where('dicatat_oleh', $instruktur->id)->exists()
            || RiwayatAbsensi::where('instruktur_id', $instruktur->id)->exists()
            || $hasRiwayatPerubahanAbsensi
            || BuktiKetidakhadiran::where('diperiksa_oleh', $instruktur->id)->exists();
    }
}
