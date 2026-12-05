<?php

namespace App\Jobs;

use App\Enums\SantriImportStatus;
use App\Models\SantriImportBatch;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendSantriImportVerificationEmails implements ShouldQueue
{
    use Queueable;

    /**
     * Verifikasi hanya dikirim sekali per batch. Penanda pada batch mencegah
     * pengiriman ulang bila job dijalankan kembali atau di-retry.
     */
    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $batchId) {}

    public function handle(): void
    {
        $batch = SantriImportBatch::query()->find($this->batchId);

        if ($batch === null || $batch->status !== SantriImportStatus::Berhasil) {
            return;
        }

        $claimed = SantriImportBatch::query()
            ->whereKey($batch->getKey())
            ->whereNull('verification_emails_dispatched_at')
            ->update(['verification_emails_dispatched_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $userIds = array_values(array_filter(
            array_map('intval', (array) ($batch->created_user_ids ?? [])),
            fn (int $userId): bool => $userId > 0
        ));

        if ($userIds === []) {
            return;
        }

        $users = User::query()
            ->whereIn('id', $userIds)
            ->whereNull('email_verified_at')
            ->cursor();

        foreach ($users as $user) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
