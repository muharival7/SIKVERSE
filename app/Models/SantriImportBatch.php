<?php

namespace App\Models;

use App\Enums\SantriImportStatus;
use Database\Factories\SantriImportBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SantriImportBatch extends Model
{
    /** @use HasFactory<SantriImportBatchFactory> */
    use HasFactory;

    /**
     * Batch berstatus Diproses dianggap macet setelah melewati batas waktu job.
     * Nilai ini harus lebih besar dari timeout job agar proses yang masih
     * berjalan tidak dijalankan ulang secara bersamaan.
     */
    public const STALE_AFTER_MINUTES = 35;

    protected $fillable = [
        'token',
        'import_token',
        'user_id',
        'file_path',
        'corrections',
        'periode_sik_id',
        'status',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'duplicate_rows',
        'created_count',
        'failed_count',
        'created_user_ids',
        'credentials_token',
        'error_message',
        'started_at',
        'finished_at',
        'verification_emails_dispatched_at',
    ];

    protected function casts(): array
    {
        return [
            'corrections' => 'array',
            'status' => SantriImportStatus::class,
            'created_user_ids' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'verification_emails_dispatched_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodeSik::class, 'periode_sik_id');
    }

    public function isStale(): bool
    {
        return $this->status === SantriImportStatus::Diproses
            && $this->started_at !== null
            && $this->started_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }
}
