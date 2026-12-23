<?php

namespace Pterodactyl\BlueprintFramework\Extensions\offsitebackupsync;

use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OffsiteSyncService
{
    public static function getSetting(string $key, ?string $default = null): ?string
    {
        $row = DB::table('offsite_backup_settings')->where('key', $key)->first();
        return ($row && $row->value !== null && $row->value !== '') ? $row->value : $default;
    }

    public static function setSetting(string $key, ?string $value): void
    {
        DB::table('offsite_backup_settings')->updateOrInsert(
            ['key' => $key],
            [
                'value' => $value,
                'updated_at' => Carbon::now(),
                'created_at' => Carbon::now(),
            ]
        );
    }

    public static function getActiveProvider(): string
    {
        return self::getSetting('provider', 'none') ?? 'none';
    }

    public static function isConfigured(): bool
    {
        $provider = self::getActiveProvider();

        if ($provider === 's3' || $provider === 'b2') {
            return !empty(self::getSetting('s3_access_key'))
                && !empty(self::getSetting('s3_secret_key'))
                && !empty(self::getSetting('s3_bucket'))
                && !empty(self::getSetting('s3_region'));
        }

        if ($provider === 'gdrive') {
            return !empty(self::getSetting('gdrive_client_id'))
                && !empty(self::getSetting('gdrive_client_secret'))
                && !empty(self::getSetting('gdrive_refresh_token'));
        }

        return false;
    }

    /**
     * Process all pending local backups (invoked by the Laravel Scheduled Command).
     *
     * @return array{synced: int, failed: int, skipped: int}
     */
    public static function syncPendingBackups(int $batchLimit = 5): array
    {
        $stats = ['synced' => 0, 'failed' => 0, 'skipped' => 0];

        if (!self::isConfigured()) {
            return $stats;
        }

        $syncMode = self::getSetting('sync_mode', 'all'); // 'all' or 'opt_in'

        $query = DB::table('backups')
            ->join('servers', 'backups.server_id', '=', 'servers.id')
            ->leftJoin('offsite_backup_sync_logs', 'backups.id', '=', 'offsite_backup_sync_logs.backup_id')
            ->leftJoin('offsite_server_configs', 'servers.id', '=', 'offsite_server_configs.server_id')
            ->whereNull('backups.deleted_at')
            ->where('backups.is_successful', true)
            ->whereNotNull('backups.completed_at')
            ->where('backups.disk', 'wings')
            ->where(function ($q) {
                $q->whereNull('offsite_backup_sync_logs.id')
                    ->orWhere('offsite_backup_sync_logs.status', 'pending')
                    ->orWhere(function ($retry) {
                        $retry->where('offsite_backup_sync_logs.status', 'failed')
                            ->where('offsite_backup_sync_logs.attempts', '<', 3);
                    });
            });

        if ($syncMode === 'opt_in') {
            $query->where('offsite_server_configs.auto_sync', true);
        } else {
            $query->where(function ($q) {
                $q->whereNull('offsite_server_configs.auto_sync')
                    ->orWhere('offsite_server_configs.auto_sync', true);
            });
        }

        $candidates = $query
            ->select(
                'backups.id as backup_id',
                'backups.uuid as backup_uuid',
                'backups.name as backup_name',
                'backups.bytes as backup_bytes',
                'servers.id as server_id',
                'servers.uuid as server_uuid',
                'servers.name as server_name',
                'servers.node_id as node_id'
            )
            ->orderBy('backups.completed_at', 'desc')
            ->limit($batchLimit)
            ->get();

        foreach ($candidates as $item) {
            $result = self::syncSingleBackup((int) $item->backup_id);
            if ($result === 'synced') {
                $stats['synced']++;
            } elseif ($result === 'skipped') {
                $stats['skipped']++;
            } else {
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Upload a single backup by its `backups` table ID.
     *
     * @return string 'synced' | 'failed' | 'skipped'
     */
    public static function syncSingleBackup(int $backupId): string
    {
        $provider = self::getActiveProvider();
        if (!self::isConfigured()) {
            return 'skipped';
        }

        $backup = DB::table('backups')
            ->join('servers', 'backups.server_id', '=', 'servers.id')
            ->where('backups.id', $backupId)
            ->whereNull('backups.deleted_at')
            ->select(
                'backups.*',
                'servers.uuid as server_uuid',
                'servers.name as server_name',
                'servers.node_id as node_id'
            )
            ->first();

        if (!$backup || !$backup->is_successful || !$backup->completed_at) {
            return 'skipped';
        }

        $existingLog = DB::table('offsite_backup_sync_logs')->where('backup_id', $backupId)->first();
        $attempts = ($existingLog ? (int) $existingLog->attempts : 0) + 1;

        // Enforce maximum file size limit (MB) if configured by administrator
        $maxSizeMb = (int) (self::getSetting('max_size_mb', '0') ?? 0);
        if ($maxSizeMb > 0 && (int) $backup->bytes > ($maxSizeMb * 1024 * 1024)) {
            DB::table('offsite_backup_sync_logs')->updateOrInsert(
                ['backup_id' => $backupId],
                [
                    'server_id' => $backup->server_id,
                    'backup_uuid' => $backup->uuid,
                    'provider' => $provider,
                    'status' => 'skipped',
                    'file_size' => (int) $backup->bytes,
                    'attempts' => $attempts,
                    'error_message' => "File size exceeds the maximum allowed limit ({$maxSizeMb} MB).",
                    'updated_at' => Carbon::now(),
                    'created_at' => $existingLog ? $existingLog->created_at : Carbon::now(),
                ]
            );
            return 'skipped';
        }

        // Mark status as uploading
        DB::table('offsite_backup_sync_logs')->updateOrInsert(
            ['backup_id' => $backupId],
            [
                'server_id' => $backup->server_id,
                'backup_uuid' => $backup->uuid,
                'provider' => $provider,
                'status' => 'uploading',
                'file_size' => (int) $backup->bytes,
                'attempts' => $attempts,
                'error_message' => null,
                'updated_at' => Carbon::now(),
                'created_at' => $existingLog ? $existingLog->created_at : Carbon::now(),
            ]
        );

        $tempFileToCleanup = null;

        try {
            [$localFilePath, $isTemp] = self::resolveBackupFile($backup);
            if ($isTemp) {
                $tempFileToCleanup = $localFilePath;
            }

            $fileSize = filesize($localFilePath) ?: (int) $backup->bytes;
            $safeServerSlug = Str::slug($backup->server_name ?: 'server') . '-' . substr($backup->server_uuid, 0, 8);
            $timestamp = Carbon::parse($backup->completed_at)->format('Y-m-d_H-i-s');
            $safeBackupName = Str::slug($backup->name ?: 'backup');
            $remoteFilename = "{$timestamp}_{$safeBackupName}_{$backup->uuid}.tar.gz";

            $prefix = trim((string) self::getSetting('path_prefix', 'pterodactyl-backups'), '/');
            $objectKey = ($prefix !== '' ? "{$prefix}/" : '') . "{$safeServerSlug}/{$remoteFilename}";

            if ($provider === 's3' || $provider === 'b2') {
                $result = self::uploadToS3Compatible($localFilePath, $objectKey, $fileSize);
            } elseif ($provider === 'gdrive') {
                $result = self::uploadToGoogleDrive($localFilePath, $safeServerSlug, $remoteFilename, $fileSize);
            } else {
                throw new \RuntimeException('Invalid external storage provider.');
            }

            DB::table('offsite_backup_sync_logs')
                ->where('backup_id', $backupId)
                ->update([
                    'status' => 'synced',
                    'remote_path' => $result['remote_path'] ?? $objectKey,
                    'remote_file_id' => $result['remote_file_id'] ?? null,
                    'file_size' => $fileSize,
                    'error_message' => null,
                    'synced_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);

            return 'synced';
        } catch (\Throwable $e) {
            Log::error("[OffsiteBackupSync] Failed to upload backup {$backup->uuid}: " . $e->getMessage());

            DB::table('offsite_backup_sync_logs')
                ->where('backup_id', $backupId)
                ->update([
                    'status' => 'failed',
                    'error_message' => Str::limit($e->getMessage(), 1000),
                    'updated_at' => Carbon::now(),
                ]);

            return 'failed';
        } finally {
            if ($tempFileToCleanup && is_file($tempFileToCleanup)) {
                @unlink($tempFileToCleanup);
            }
        }
    }

    /**
     * Locate the local .tar.gz backup file in /var/lib/pterodactyl/backups,
     * or temporarily download it from the Wings Node via a signed JWT for multi-node setups.
     *
     * @return array{0: string, 1: bool} [filePath, isTemporary]
     */
    private static function resolveBackupFile(object $backup): array
    {
        $wingsLocalDir = rtrim((string) self::getSetting('wings_backup_dir', '/var/lib/pterodactyl/backups'), '/');
        $directPath = "{$wingsLocalDir}/{$backup->uuid}.tar.gz";

        if (is_file($directPath) && is_readable($directPath)) {
            return [$directPath, false];
        }

        // Fallback: download via Wings Daemon API if Wings runs on a remote node
        $node = DB::table('nodes')->where('id', $backup->node_id)->first();
        if (!$node) {
            throw new \RuntimeException('Server node not found and local backup file is unreadable.');
        }

        $tokenSecret = Crypt::decrypt($node->daemon_token);
        $jwt = self::generateWingsDownloadJwt($tokenSecret, [
            'server_uuid' => $backup->server_uuid,
            'backup_uuid' => $backup->uuid,
            'unique_id' => Str::uuid()->toString(),
        ]);

        $downloadUrl = sprintf(
            '%s://%s:%d/download/backup?token=%s',
            $node->scheme,
            $node->fqdn,
            $node->daemonListen,
            urlencode($jwt)
        );

        $tmpDir = storage_path('app/offsite-backup-tmp');
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0750, true);
        }

        $tmpFile = "{$tmpDir}/{$backup->uuid}.tar.gz";
        $fp = fopen($tmpFile, 'wb');
        if (!$fp) {
            throw new \RuntimeException('Failed to create temporary file in storage/app/offsite-backup-tmp.');
        }

        $ch = curl_init($downloadUrl);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 1800,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $success = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if (!$success || $httpCode >= 400) {
            @unlink($tmpFile);
            throw new \RuntimeException("Failed to fetch backup from Wings (HTTP {$httpCode}): {$curlErr}");
        }

        return [$tmpFile, true];
    }

    private static function generateWingsDownloadJwt(string $secret, array $claims): string
    {
        $now = time();
        $header = self::base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64UrlEncode(json_encode(array_merge([
            'iss' => config('app.url'),
            'iat' => $now,
            'nbf' => $now - 5,
            'exp' => $now + 900,
        ], $claims)));

        $signature = self::base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $secret, true));
        return "{$header}.{$payload}.{$signature}";
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Streaming PUT upload with AWS Signature V4 (supports AWS S3 & Backblaze B2).
     */
    private static function uploadToS3Compatible(string $filePath, string $objectKey, int $fileSize): array
    {
        $provider = self::getActiveProvider();
        $accessKey = (string) self::getSetting('s3_access_key');
        $secretKey = (string) self::getSetting('s3_secret_key');
        $bucket = (string) self::getSetting('s3_bucket');
        $region = (string) self::getSetting('s3_region', 'us-east-1');
        $customEndpoint = trim((string) self::getSetting('s3_endpoint', ''));

        if ($provider === 'b2' && $customEndpoint === '') {
            $customEndpoint = "https://s3.{$region}.backblazeb2.com";
        } elseif ($customEndpoint === '') {
            $customEndpoint = "https://s3.{$region}.amazonaws.com";
        }

        if (!str_starts_with($customEndpoint, 'http://') && !str_starts_with($customEndpoint, 'https://')) {
            $customEndpoint = 'https://' . $customEndpoint;
        }

        $parsed = parse_url(rtrim($customEndpoint, '/'));
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

        $encodedKey = implode('/', array_map('rawurlencode', explode('/', ltrim($objectKey, '/'))));
        $canonicalUri = '/' . rawurlencode($bucket) . '/' . $encodedKey;
        $requestUrl = "{$scheme}://{$host}{$port}{$canonicalUri}";

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = hash_file('sha256', $filePath);

        $canonicalHeaders = "host:{$host}{$port}\n"
            . "x-amz-content-sha256:{$payloadHash}\n"
            . "x-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';

        $canonicalRequest = "PUT\n{$canonicalUri}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $credentialScope = "{$dateStamp}/{$region}/s3/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $secretKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authorization = "AWS4-HMAC-SHA256 Credential={$accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $fp = fopen($filePath, 'rb');
        if (!$fp) {
            throw new \RuntimeException('Unable to open backup archive file for reading.');
        }

        $ch = curl_init($requestUrl);
        curl_setopt_array($ch, [
            CURLOPT_UPLOAD => true,
            CURLOPT_PUT => true,
            CURLOPT_INFILE => $fp,
            CURLOPT_INFILESIZE => $fileSize,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 3600,
            CURLOPT_HTTPHEADER => [
                "Authorization: {$authorization}",
                "x-amz-date: {$amzDate}",
                "x-amz-content-sha256: {$payloadHash}",
                'Content-Type: application/gzip',
                "Content-Length: {$fileSize}",
            ],
        ]);

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new \RuntimeException("S3/B2 upload failed (HTTP {$httpCode}): {$curlErr} {$responseBody}");
        }

        return [
            'remote_path' => "s3://{$bucket}/" . ltrim($objectKey, '/'),
            'remote_file_id' => ltrim($objectKey, '/'),
        ];
    }

    /**
     * Retrieve a Google Drive Access Token using the OAuth2 Refresh Token.
     */
    private static function getGoogleDriveAccessToken(): string
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => self::getSetting('gdrive_client_id'),
            'client_secret' => self::getSetting('gdrive_client_secret'),
            'refresh_token' => self::getSetting('gdrive_refresh_token'),
            'grant_type' => 'refresh_token',
        ]);

        if (!$response->successful() || !$response->json('access_token')) {
            $err = $response->json('error_description') ?? $response->body();
            throw new \RuntimeException("Failed to refresh Google Drive access token: {$err}");
        }

        return (string) $response->json('access_token');
    }

    /**
     * Find or create a server subfolder inside the target Google Drive folder.
     */
    private static function getOrCreateGoogleDriveFolder(string $accessToken, string $folderName, ?string $parentId): string
    {
        $q = sprintf(
            "mimeType='application/vnd.google-apps.folder' and name='%s' and trashed=false",
            addslashes($folderName)
        );
        if (!empty($parentId)) {
            $q .= sprintf(" and '%s' in parents", addslashes($parentId));
        }

        $search = Http::withToken($accessToken)->get('https://www.googleapis.com/drive/v3/files', [
            'q' => $q,
            'fields' => 'files(id, name)',
            'pageSize' => 1,
        ]);

        if ($search->successful() && !empty($search->json('files.0.id'))) {
            return (string) $search->json('files.0.id');
        }

        $meta = [
            'name' => $folderName,
            'mimeType' => 'application/vnd.google-apps.folder',
        ];
        if (!empty($parentId)) {
            $meta['parents'] = [$parentId];
        }

        $create = Http::withToken($accessToken)->post('https://www.googleapis.com/drive/v3/files', $meta);
        if (!$create->successful() || !$create->json('id')) {
            throw new \RuntimeException('Failed to create server subfolder on Google Drive: ' . $create->body());
        }

        return (string) $create->json('id');
    }

    /**
     * Chunked Resumable Upload (8 MB/chunk) to Google Drive API v3.
     */
    private static function uploadToGoogleDrive(string $filePath, string $serverFolderName, string $remoteFilename, int $fileSize): array
    {
        $accessToken = self::getGoogleDriveAccessToken();
        $rootFolderId = self::getSetting('gdrive_folder_id');
        $targetFolderId = self::getOrCreateGoogleDriveFolder($accessToken, $serverFolderName, $rootFolderId);

        // 1. Initiate Resumable Upload session
        $initResponse = Http::withToken($accessToken)
            ->withHeaders([
                'X-Upload-Content-Type' => 'application/gzip',
                'X-Upload-Content-Length' => (string) $fileSize,
            ])
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', [
                'name' => $remoteFilename,
                'parents' => [$targetFolderId],
            ]);

        $uploadUri = $initResponse->header('Location');
        if (!$initResponse->successful() || empty($uploadUri)) {
            throw new \RuntimeException('Failed to initiate Google Drive upload session: ' . $initResponse->body());
        }

        // 2. Upload file in 8 MB chunks (required 256 KB multiple by Google Drive API)
        $chunkSize = 8 * 1024 * 1024;
        $fp = fopen($filePath, 'rb');
        if (!$fp) {
            throw new \RuntimeException('Failed to open backup file for Google Drive upload.');
        }

        $offset = 0;
        $uploadedFileId = null;

        while ($offset < $fileSize) {
            $data = fread($fp, $chunkSize);
            $len = strlen($data);
            $end = $offset + $len - 1;

            $ch = curl_init($uploadUri);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => 'PUT',
                CURLOPT_POSTFIELDS => $data,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 600,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/gzip',
                    "Content-Length: {$len}",
                    "Content-Range: bytes {$offset}-{$end}/{$fileSize}",
                ],
            ]);

            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($code === 308) {
                $offset += $len;
                continue;
            }

            if ($code === 200 || $code === 201) {
                $decoded = json_decode((string) $body, true);
                $uploadedFileId = $decoded['id'] ?? null;
                break;
            }

            fclose($fp);
            throw new \RuntimeException("Google Drive chunk upload failed (HTTP {$code}): {$err} {$body}");
        }

        fclose($fp);

        return [
            'remote_path' => "gdrive://{$serverFolderName}/{$remoteFilename}",
            'remote_file_id' => $uploadedFileId,
        ];
    }

    /**
     * Test external storage credentials from the Admin Area.
     */
    public static function testConnection(): array
    {
        $provider = self::getActiveProvider();
        if ($provider === 'none') {
            return ['ok' => false, 'message' => 'Please select an external storage provider (AWS S3, Backblaze B2, or Google Drive) first.'];
        }

        if (!self::isConfigured()) {
            return ['ok' => false, 'message' => 'Storage credentials are incomplete.'];
        }

        $tmpTestFile = tempnam(sys_get_temp_dir(), 'ptero_sync_test_');
        file_put_contents($tmpTestFile, 'Pterodactyl Off-Site Backup Sync connection test @ ' . Carbon::now()->toIso8601String());

        try {
            $size = filesize($tmpTestFile);
            if ($provider === 's3' || $provider === 'b2') {
                $prefix = trim((string) self::getSetting('path_prefix', 'pterodactyl-backups'), '/');
                $key = ($prefix !== '' ? "{$prefix}/" : '') . '.connection-test.txt';
                $res = self::uploadToS3Compatible($tmpTestFile, $key, $size);
                return ['ok' => true, 'message' => "Connection successful! Test file uploaded to {$res['remote_path']}."];
            }

            $token = self::getGoogleDriveAccessToken();
            $folderId = self::getSetting('gdrive_folder_id');
            if (!empty($folderId)) {
                $check = Http::withToken($token)->get("https://www.googleapis.com/drive/v3/files/{$folderId}", [
                    'fields' => 'id,name,trashed',
                ]);
                if (!$check->successful() || $check->json('trashed')) {
                    return ['ok' => false, 'message' => 'Token is valid, but the specified Google Drive Folder ID was not found or is in the Trash.'];
                }
                return ['ok' => true, 'message' => 'Google Drive connection successful! Target folder: ' . $check->json('name')];
            }

            return ['ok' => true, 'message' => 'Google Drive authentication successful!'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } finally {
            @unlink($tmpTestFile);
        }
    }
}