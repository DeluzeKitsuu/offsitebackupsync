import React, { useCallback, useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import http from '@/api/http';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faCloudUploadAlt,
    faCheckCircle,
    faExclamationTriangle,
    faClock,
    faSync,
    faSpinner,
    faBan,
} from '@fortawesome/free-solid-svg-icons';

interface BackupSyncItem {
    id: number;
    uuid: string;
    name: string;
    bytes: number;
    is_successful: boolean | number;
    completed_at: string | null;
    created_at: string;
    sync_status: 'synced' | 'uploading' | 'pending' | 'failed' | 'skipped' | 'waiting_local' | 'manual_only' | 'unconfigured';
    sync_provider: string | null;
    remote_path: string | null;
    error_message: string | null;
    synced_at: string | null;
    attempts: number | null;
}

interface SyncOverview {
    configured: boolean;
    provider: string;
    sync_mode: 'all' | 'opt_in';
    auto_sync: boolean;
    backups: BackupSyncItem[];
}

const PROVIDER_LABEL: Record<string, string> = {
    s3: 'AWS S3',
    b2: 'Backblaze B2',
    gdrive: 'Google Drive',
    none: 'Not Configured',
};

function formatBytes(bytes: number): string {
    if (!bytes || bytes <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(1024));
    return `${(bytes / Math.pow(1024, i)).toFixed(2)} ${units[i]}`;
}

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data?.uuid);

    const [data, setData] = useState<SyncOverview | null>(null);
    const [loading, setLoading] = useState<boolean>(true);
    const [toggling, setToggling] = useState<boolean>(false);
    const [syncingUuids, setSyncingUuids] = useState<Record<string, boolean>>({});

    const fetchStatus = useCallback(async () => {
        if (!uuid) return;
        try {
            const res = await http.get(`/api/client/extensions/offsitebackupsync/servers/${uuid}/status`);
            setData(res.data?.data || null);
        } catch (err) {
            console.error('[OffsiteBackupSync] Failed to load sync status:', err);
        } finally {
            setLoading(false);
        }
    }, [uuid]);

    useEffect(() => {
        fetchStatus();
        // Auto-refresh every 15 seconds
        const timer = setInterval(fetchStatus, 15000);
        return () => clearInterval(timer);
    }, [fetchStatus]);

    const handleToggleAutoSync = async () => {
        if (!uuid || !data || toggling) return;
        setToggling(true);
        try {
            const nextVal = !data.auto_sync;
            await http.patch(`/api/client/extensions/offsitebackupsync/servers/${uuid}/auto-sync`, {
                auto_sync: nextVal,
            });
            setData((prev) => (prev ? { ...prev, auto_sync: nextVal } : prev));
            await fetchStatus();
        } finally {
            setToggling(false);
        }
    };

    const handleManualSync = async (backupUuid: string) => {
        if (!uuid || syncingUuids[backupUuid]) return;
        setSyncingUuids((prev) => ({ ...prev, [backupUuid]: true }));
        try {
            await http.post(`/api/client/extensions/offsitebackupsync/servers/${uuid}/backups/${backupUuid}/sync`);
            await fetchStatus();
        } catch (err) {
            console.error('[OffsiteBackupSync] Failed to trigger manual sync:', err);
            await fetchStatus();
        } finally {
            setSyncingUuids((prev) => ({ ...prev, [backupUuid]: false }));
        }
    };

    if (loading || !data) {
        return null;
    }

    const renderStatusBadge = (item: BackupSyncItem) => {
        if (syncingUuids[item.uuid] || item.sync_status === 'uploading') {
            return (
                <span className="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-cyan-500 bg-opacity-15 text-cyan-300 border border-cyan-500 border-opacity-40">
                    <FontAwesomeIcon icon={faSpinner} spin />
                    <span>Uploading...</span>
                </span>
            );
        }

        switch (item.sync_status) {
            case 'synced':
                return (
                    <span
                        title={item.remote_path || 'Stored in cloud'}
                        className="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-emerald-500 bg-opacity-15 text-emerald-300 border border-emerald-500 border-opacity-40"
                    >
                        <FontAwesomeIcon icon={faCheckCircle} />
                        <span>Synced</span>
                    </span>
                );
            case 'failed':
                return (
                    <span
                        title={item.error_message || 'Upload failed'}
                        className="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-red-500 bg-opacity-15 text-red-300 border border-red-500 border-opacity-40"
                    >
                        <FontAwesomeIcon icon={faExclamationTriangle} />
                        <span>Failed</span>
                    </span>
                );
            case 'pending':
                return (
                    <span className="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-amber-500 bg-opacity-15 text-amber-300 border border-amber-500 border-opacity-40">
                        <FontAwesomeIcon icon={faClock} />
                        <span>Queued (Auto-Sync)</span>
                    </span>
                );
            case 'skipped':
                return (
                    <span
                        title={item.error_message || 'Skipped'}
                        className="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-neutral-700 text-neutral-300 border border-neutral-600"
                    >
                        <FontAwesomeIcon icon={faBan} />
                        <span>Skipped</span>
                    </span>
                );
            case 'waiting_local':
                return (
                    <span className="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-neutral-700 text-neutral-400 border border-neutral-600">
                        <FontAwesomeIcon icon={faClock} />
                        <span>Waiting Local Backup</span>
                    </span>
                );
            default:
                return (
                    <span className="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-neutral-700 text-neutral-300 border border-neutral-600">
                        <span>Not Synced</span>
                    </span>
                );
        }
    };

    return (
        <div className="w-full mb-5 rounded bg-neutral-800 border border-neutral-700 shadow-sm overflow-hidden">
            {/* Header Bar */}
            <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-neutral-900 bg-opacity-60 border-b border-neutral-700">
                <div className="flex items-center space-x-2.5">
                    <FontAwesomeIcon icon={faCloudUploadAlt} className="text-cyan-400" />
                    <span className="text-xs font-semibold text-neutral-100 tracking-wide">
                        Off-Site Backup Sync
                    </span>
                    <span
                        className={`px-2 py-0.5 rounded-full text-[10px] font-semibold border ${
                            data.configured
                                ? 'bg-cyan-500 bg-opacity-15 text-cyan-300 border-cyan-500 border-opacity-40'
                                : 'bg-neutral-700 text-neutral-400 border-neutral-600'
                        }`}
                    >
                        {PROVIDER_LABEL[data.provider] || data.provider.toUpperCase()}
                    </span>
                </div>

                <div className="flex items-center space-x-3">
                    {data.configured && (
                        <button
                            type="button"
                            disabled={toggling}
                            onClick={handleToggleAutoSync}
                            className={`px-2.5 py-1 rounded text-xs font-medium border transition ${
                                data.auto_sync
                                    ? 'bg-emerald-600 bg-opacity-20 text-emerald-300 border-emerald-500 border-opacity-40 hover:bg-opacity-30'
                                    : 'bg-neutral-700 text-neutral-300 border-neutral-600 hover:bg-neutral-600'
                            }`}
                        >
                            {data.auto_sync ? 'Auto-Sync: ON' : 'Auto-Sync: OFF'}
                        </button>
                    )}

                    <button
                        type="button"
                        onClick={fetchStatus}
                        title="Refresh Sync Status"
                        className="px-2.5 py-1 rounded bg-neutral-700 hover:bg-neutral-600 text-neutral-200 text-xs transition"
                    >
                        <FontAwesomeIcon icon={faSync} />
                    </button>
                </div>
            </div>

            {/* Body: Per-Backup Upload Status Indicators */}
            {!data.configured ? (
                <div className="px-4 py-3 text-xs text-neutral-400">
                    External storage (AWS S3, Backblaze B2, or Google Drive) has not been configured by the panel Administrator.
                </div>
            ) : data.backups.length === 0 ? (
                <div className="px-4 py-3 text-xs text-neutral-400">
                    No local backups found on this server yet. Newly completed backups will automatically sync every 5 minutes.
                </div>
            ) : (
                <div className="divide-y divide-neutral-700">
                    {data.backups.map((item) => {
                        const canTrigger =
                            Boolean(item.completed_at) &&
                            Boolean(item.is_successful) &&
                            item.sync_status !== 'uploading' &&
                            !syncingUuids[item.uuid];

                        return (
                            <div
                                key={item.uuid}
                                className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-xs hover:bg-neutral-750 transition"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center space-x-2">
                                        <span className="font-semibold text-neutral-100 truncate">
                                            {item.name}
                                        </span>
                                        <span className="text-[11px] text-neutral-400">
                                            ({formatBytes(item.bytes)})
                                        </span>
                                    </div>
                                    {item.sync_status === 'synced' && item.remote_path && (
                                        <p className="text-[11px] text-neutral-400 font-mono truncate mt-0.5">
                                            {item.remote_path}
                                        </p>
                                    )}
                                    {item.sync_status === 'failed' && item.error_message && (
                                        <p className="text-[11px] text-red-400 truncate mt-0.5">
                                            Error: {item.error_message}
                                        </p>
                                    )}
                                </div>

                                <div className="flex items-center space-x-2.5 shrink-0">
                                    {renderStatusBadge(item)}

                                    {canTrigger && (
                                        <button
                                            type="button"
                                            onClick={() => handleManualSync(item.uuid)}
                                            className="px-2.5 py-1 rounded bg-neutral-700 hover:bg-cyan-600 text-neutral-200 hover:text-white text-[11px] font-medium transition"
                                        >
                                            {item.sync_status === 'synced'
                                                ? 'Re-Sync'
                                                : item.sync_status === 'failed'
                                                ? 'Retry'
                                                : 'Sync Now'}
                                        </button>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
};