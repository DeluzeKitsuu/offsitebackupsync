<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Global external storage provider settings (AWS S3 / Backblaze B2 / Google Drive)
        Schema::create('offsite_backup_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // 2. Per-server auto-sync configuration
        Schema::create('offsite_server_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id')->unique();
            $table->boolean('auto_sync')->default(true);
            $table->timestamps();

            $table->foreign('server_id')
                ->references('id')
                ->on('servers')
                ->onDelete('cascade');
        });

        // 3. Upload status and history per backup
        Schema::create('offsite_backup_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedBigInteger('backup_id')->unique();
            $table->string('backup_uuid', 64);
            $table->string('provider', 32); // s3, b2, gdrive
            $table->enum('status', ['pending', 'uploading', 'synced', 'failed', 'skipped'])->default('pending');
            $table->string('remote_path', 512)->nullable();
            $table->string('remote_file_id', 255)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('server_id')
                ->references('id')
                ->on('servers')
                ->onDelete('cascade');

            $table->foreign('backup_id')
                ->references('id')
                ->on('backups')
                ->onDelete('cascade');

            $table->index(['server_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offsite_backup_sync_logs');
        Schema::dropIfExists('offsite_server_configs');
        Schema::dropIfExists('offsite_backup_settings');
    }
};