<?php

namespace App\Jobs;

use App\Enums\SantriImportStatus;
use App\Enums\UserRole;
use App\Exceptions\SantriImportException;
use App\Models\AnggotaPeriodeSik;
use App\Models\Kelompok;
use App\Models\Santri;
use App\Models\SantriImportBatch;
use App\Models\User;
use App\Services\SantriImportService;
use App\Services\SantriSpreadsheet;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProcessSantriImport implements ShouldQueue
{
    use Queueable;

    /**
     * Satu batch diproses sekali. Pengulangan ditangani oleh klaim status batch,
     * bukan oleh retry otomatis.
     */
    public int $tries = 1;

    /**
     * Proses membuat ratusan akun dengan bcrypt cost produksi bisa memakan
     * beberapa menit. Batas ini hanya berlaku pada worker queue, bukan PHP web.
     */
    public int $timeout = 1800;

    public function __construct(public readonly int $batchId) {}

    public function handle(SantriSpreadsheet $spreadsheet, SantriImportService $importService): void
    {
        $batch = SantriImportBatch::query()->find($this->batchId);

        if ($batch === null || ! $this->claimBatch($batch)) {
            return;
        }

        try {
            $this->processBatch($batch, $spreadsheet, $importService);
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailed($batch, $exception);

            throw $exception;
        } finally {
            Storage::disk('local')->delete($batch->file_path);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $batch = SantriImportBatch::query()->find($this->batchId);

        if ($batch === null) {
            return;
        }

        $this->markFailed($batch, $exception);
        Storage::disk('local')->delete($batch->file_path);
    }

    /**
     * Klaim atomik: hanya batch yang masih menunggu (atau macet melewati
     * SantriImportBatch::STALE_AFTER_MINUTES) yang boleh diproses. Batch yang
     * sudah berhasil tidak dijalankan ulang.
     */
    private function claimBatch(SantriImportBatch $batch): bool
    {
        $claimed = SantriImportBatch::query()
            ->whereKey($batch->getKey())
            ->where(function ($query): void {
                $query->where('status', SantriImportStatus::Menunggu->value)
                    ->orWhere(function ($query): void {
                        $query->where('status', SantriImportStatus::Diproses->value)
                            ->where('started_at', '<', now()->subMinutes(SantriImportBatch::STALE_AFTER_MINUTES));
                    });
            })
            ->update([
                'status' => SantriImportStatus::Diproses->value,
                'started_at' => now(),
                'finished_at' => null,
                'error_message' => null,
            ]);

        return $claimed === 1;
    }

    private function processBatch(
        SantriImportBatch $batch,
        SantriSpreadsheet $spreadsheet,
        SantriImportService $importService
    ): void {
        $disk = Storage::disk('local');

        if (! $disk->exists($batch->file_path)) {
            throw new SantriImportException('File Excel sementara tidak ditemukan. Unggah ulang file lalu ulangi import.');
        }

        try {
            $rows = $spreadsheet->read($disk->path($batch->file_path));
        } catch (RuntimeException $exception) {
            throw new SantriImportException('File Excel tidak dapat dibaca. Unggah ulang file lalu ulangi import.', previous: $exception);
        }

        $corrections = $importService->normalizeCorrections((array) ($batch->corrections ?? []), $rows);
        $rows = $importService->applyCorrections($rows, $corrections);
        $preview = $importService->analyze($rows, $batch->periode_sik_id);
        $validRows = array_values(array_filter(
            $preview['rows'],
            fn (array $row): bool => $row['category'] === 'valid'
        ));

        if ($validRows === []) {
            throw new SantriImportException('Tidak ada baris valid yang dapat disimpan. Periksa kembali data pada file.');
        }

        $groupIds = array_values(array_unique(array_filter(array_map(
            fn (array $row): ?int => $row['data']['existing_group_id'],
            $validRows
        ))));
        $groupsById = Kelompok::query()
            ->whereIn('id', $groupIds)
            ->where('status', 'Aktif')
            ->get()
            ->keyBy('id');

        $credentials = [];
        $createdUserIds = [];
        $credentialToken = (string) Str::uuid();
        $credentialPath = $importService->credentialsStoragePath((int) $batch->user_id, $credentialToken);

        try {
            DB::transaction(function () use (
                $batch,
                $validRows,
                $groupsById,
                $importService,
                &$credentials,
                &$createdUserIds,
                $credentialToken,
                $credentialPath,
                $preview
            ): void {
                foreach ($validRows as $row) {
                    $data = $row['data'];
                    $group = $groupsById->get($data['existing_group_id']);

                    if ($group === null || (int) $group->periode_sik_id !== (int) $data['periode_sik_id']) {
                        throw new SantriImportException('Kelompok atau periode berubah setelah pratinjau. Periksa ulang file sebelum import.');
                    }

                    $temporaryPassword = Str::random(16);
                    $email = $data['email'] !== ''
                        ? mb_strtolower($data['email'])
                        : mb_strtolower($data['nomor_induk']).'@sik.test';

                    $user = new User;
                    $user->name = $data['nama'];
                    $user->email = $email;
                    $user->email_verified_at = config('sik.auth.require_email_verification') ? null : now();
                    $user->password = $temporaryPassword;
                    $user->role = UserRole::Santri;
                    $user->must_change_password = true;
                    $user->save();

                    $santri = Santri::create([
                        'user_id' => $user->id,
                        'nomor_induk' => $data['nomor_induk'],
                        'nama' => $data['nama'],
                        'program_studi' => $data['program_studi'] !== '' ? $data['program_studi'] : null,
                        'status' => $data['status'],
                    ]);

                    AnggotaPeriodeSik::create([
                        'santri_id' => $santri->id,
                        'periode_sik_id' => $data['periode_sik_id'],
                        'kelompok_id' => $group->id,
                        'tanggal_masuk' => now()->toDateString(),
                        'status' => $data['status'],
                    ]);

                    $credentials[] = [
                        'nomor_induk' => $data['nomor_induk'],
                        'email' => $email,
                        'password' => $temporaryPassword,
                    ];
                    $createdUserIds[] = (int) $user->id;
                }

                if (! Storage::disk('local')->put($credentialPath, $importService->credentialsCsv($credentials))) {
                    throw new RuntimeException('File kredensial sementara tidak dapat disimpan.');
                }

                $batch->forceFill([
                    'status' => SantriImportStatus::Berhasil,
                    'total_rows' => $preview['total'],
                    'valid_rows' => $preview['valid'],
                    'invalid_rows' => $preview['invalid'],
                    'duplicate_rows' => $preview['duplicate'],
                    'created_count' => count($credentials),
                    'failed_count' => $preview['invalid'] + $preview['duplicate'],
                    'created_user_ids' => $createdUserIds,
                    'credentials_token' => $credentialToken,
                    'finished_at' => now(),
                ])->save();
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($credentialPath);

            throw $exception;
        }

        if ($createdUserIds !== [] && config('sik.auth.require_email_verification')) {
            SendSantriImportVerificationEmails::dispatch($batch->id);
        }
    }

    private function markFailed(SantriImportBatch $batch, ?Throwable $exception): void
    {
        $message = $exception instanceof SantriImportException
            ? $exception->getMessage()
            : 'Import gagal diproses karena kendala sistem. Periksa log aplikasi lalu coba unggah ulang file.';

        SantriImportBatch::query()
            ->whereKey($batch->getKey())
            ->where('status', SantriImportStatus::Diproses->value)
            ->update([
                'status' => SantriImportStatus::Gagal->value,
                'error_message' => Str::limit($message, 480),
                'finished_at' => now(),
            ]);
    }
}
