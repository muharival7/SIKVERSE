<?php

namespace Database\Factories;

use App\Enums\SantriImportStatus;
use App\Models\SantriImportBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SantriImportBatch>
 */
class SantriImportBatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $user = User::factory();
        $importToken = (string) Str::uuid();

        return [
            'token' => (string) Str::uuid(),
            'import_token' => $importToken,
            'user_id' => $user,
            'file_path' => 'imports/santri/1/'.$importToken.'.xlsx',
            'corrections' => [],
            'periode_sik_id' => null,
            'status' => SantriImportStatus::Menunggu,
            'total_rows' => 0,
            'valid_rows' => 0,
            'invalid_rows' => 0,
            'duplicate_rows' => 0,
            'created_count' => null,
            'failed_count' => null,
            'created_user_ids' => null,
            'credentials_token' => null,
            'error_message' => null,
            'started_at' => null,
            'finished_at' => null,
            'verification_emails_dispatched_at' => null,
        ];
    }
}
