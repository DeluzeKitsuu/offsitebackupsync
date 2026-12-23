<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\BlueprintFramework\Extensions\offsitebackupsync\BackupSyncController;
use Pterodactyl\BlueprintFramework\Extensions\offsitebackupsync\OffsiteSyncService;

require_once __DIR__ . '/../private/services/OffsiteSyncService.php';
require_once __DIR__ . '/../private/controllers/BackupSyncController.php';

// Register Laravel Artisan Command & Scheduled Task automatically (no manual crontab needed)
if (app()->runningInConsole()) {
    Artisan::command('offsitebackupsync:sync {--limit=5 : Maximum number of backups to process per cycle}', function () {
        if (!Schema::hasTable('offsite_backup_sync_logs')) {
            $this->warn('Table offsite_backup_sync_logs has not been migrated yet.');
            return;
        }

        $limit = max(1, (int) $this->option('limit'));
        $stats = OffsiteSyncService::syncPendingBackups($limit);
        $this->info(sprintf(
            'Off-Site Backup Sync completed: %d synced, %d failed, %d skipped.',
            $stats['synced'],
            $stats['failed'],
            $stats['skipped']
        ));
    })->purpose('Automatically upload pending local server backups to AWS S3 / Backblaze B2 / Google Drive');

    $schedule = app(Schedule::class);
    $schedule->command('offsitebackupsync:sync --limit=5')
        ->everyFiveMinutes()
        ->withoutOverlapping();
}

// Client Endpoints (Server Backups Tab)
Route::prefix('/servers/{uuid}')->group(function () {
    Route::get('/status', [BackupSyncController::class, 'serverStatus']);
    Route::patch('/auto-sync', [BackupSyncController::class, 'toggleAutoSync']);
    Route::post('/backups/{backupUuid}/sync', [BackupSyncController::class, 'triggerBackupSync']);
});

// Admin Extension Endpoints
Route::prefix('/admin')->group(function () {
    Route::get('/settings', [BackupSyncController::class, 'getAdminSettings']);
    Route::post('/settings', [BackupSyncController::class, 'saveAdminSettings']);
    Route::post('/test-connection', [BackupSyncController::class, 'testAdminConnection']);
    Route::post('/run-now', [BackupSyncController::class, 'runAdminSyncNow']);
});