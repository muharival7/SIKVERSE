<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('santri_import_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->uuid('import_token')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');
            $table->json('corrections')->nullable();
            $table->foreignId('periode_sik_id')->nullable()->constrained('periode_sik')->nullOnDelete();
            $table->string('status', 20)->default('menunggu')->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('created_count')->nullable();
            $table->unsignedInteger('failed_count')->nullable();
            $table->json('created_user_ids')->nullable();
            $table->uuid('credentials_token')->nullable()->unique();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('verification_emails_dispatched_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('santri_import_batches');
    }
};
