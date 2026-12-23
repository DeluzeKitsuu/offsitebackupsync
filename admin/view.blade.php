<div class="row">
    <div class="col-md-7">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">Off-Site Backup Sync Configuration</h3>
            </div>
            <form id="offsite-sync-form">
                <div class="box-body">
                    <div id="sync-alert" class="alert" style="display: none;"></div>

                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="provider">External Storage Provider</label>
                                <select id="provider" class="form-control">
                                    <option value="none">Disabled (None)</option>
                                    <option value="s3">AWS S3</option>
                                    <option value="b2">Backblaze B2 (S3 Compatible)</option>
                                    <option value="gdrive">Google Drive</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="sync_mode">Server Auto-Sync Policy</label>
                                <select id="sync_mode" class="form-control">
                                    <option value="all">Sync All Servers Automatically (Default On)</option>
                                    <option value="opt_in">Opt-In Only (Server Owner Enables Manually)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label for="max_size_mb">Max Backup Size (MB)</label>
                                <input type="number" id="max_size_mb" class="form-control" min="0" placeholder="0 = Unlimited">
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label for="path_prefix">Remote Folder Prefix</label>
                                <input type="text" id="path_prefix" class="form-control" placeholder="pterodactyl-backups">
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label for="wings_backup_dir">Local Wings Backup Path</label>
                                <input type="text" id="wings_backup_dir" class="form-control" placeholder="/var/lib/pterodactyl/backups">
                            </div>
                        </div>
                    </div>

                    <hr>

                    <!-- AWS S3 & Backblaze B2 Configuration -->
                    <div id="s3-fields" style="display: none;">
                        <h4 style="margin-top: 0;">AWS S3 / Backblaze B2 Credentials</h4>
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="s3_endpoint">Custom Endpoint URL (Required for Backblaze B2)</label>
                                    <input type="text" id="s3_endpoint" class="form-control" placeholder="https://s3.us-west-004.backblazeb2.com">
                                    <p class="help-block">Leave blank if using standard AWS S3.</p>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="s3_region">Region</label>
                                    <input type="text" id="s3_region" class="form-control" placeholder="e.g. ap-southeast-1 or us-west-004">
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="s3_bucket">Bucket Name</label>
                            <input type="text" id="s3_bucket" class="form-control" placeholder="my-pterodactyl-offsite-backups">
                        </div>
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="s3_access_key">Access Key ID / Key ID</label>
                                    <input type="text" id="s3_access_key" class="form-control">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="s3_secret_key">Secret Access Key / Application Key</label>
                                    <input type="password" id="s3_secret_key" class="form-control" placeholder="Leave blank to keep unchanged">
                                    <p class="help-block" id="s3_secret_hint"></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Google Drive Configuration -->
                    <div id="gdrive-fields" style="display: none;">
                        <h4 style="margin-top: 0;">Google Drive OAuth2 Credentials</h4>
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="gdrive_client_id">Google OAuth2 Client ID</label>
                                    <input type="text" id="gdrive_client_id" class="form-control">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="gdrive_client_secret">Google OAuth2 Client Secret</label>
                                    <input type="password" id="gdrive_client_secret" class="form-control" placeholder="Leave blank to keep unchanged">
                                    <p class="help-block" id="gdrive_secret_hint"></p>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="gdrive_refresh_token">OAuth2 Refresh Token</label>
                                    <input type="password" id="gdrive_refresh_token" class="form-control" placeholder="Leave blank to keep unchanged">
                                    <p class="help-block" id="gdrive_refresh_hint"></p>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="gdrive_folder_id">Parent Google Drive Folder ID (Optional)</label>
                                    <input type="text" id="gdrive_folder_id" class="form-control" placeholder="1A2B3C4D5E6F7G8H9I0J">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="box-footer">
                    <button type="submit" class="btn btn-primary">Save Settings</button>
                    <button type="button" id="test-conn-btn" class="btn btn-info">Test Connection</button>
                    <button type="button" id="run-sync-btn" class="btn btn-default pull-right">Run Scheduled Sync Now</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-md-5">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title">Recent Off-Site Sync Activity</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Server</th>
                            <th>Backup</th>
                            <th>Provider</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="recent-logs-body">
                        <tr>
                            <td colspan="4" class="text-center text-muted">Loading sync activity...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="box-footer">
                <small class="text-muted">
                    The command <code>php artisan offsitebackupsync:sync</code> runs automatically every 5 minutes via Pterodactyl's built-in Laravel Scheduler.
                </small>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="_token"]')?.getAttribute('content') || '';
    const alertBox = document.getElementById('sync-alert');
    const providerSelect = document.getElementById('provider');

    function toggleProviderFields() {
        const val = providerSelect.value;
        document.getElementById('s3-fields').style.display = (val === 's3' || val === 'b2') ? 'block' : 'none';
        document.getElementById('gdrive-fields').style.display = (val === 'gdrive') ? 'block' : 'none';
    }

    providerSelect.addEventListener('change', toggleProviderFields);

    function showAlert(type, msg) {
        alertBox.className = 'alert alert-' + type;
        alertBox.textContent = msg;
        alertBox.style.display = 'block';
    }

    function loadSettings() {
        fetch('/api/client/extensions/offsitebackupsync/admin/settings', {
            headers: { 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(res => {
            const d = res.data || {};
            providerSelect.value = d.provider || 'none';
            document.getElementById('sync_mode').value = d.sync_mode || 'all';
            document.getElementById('max_size_mb').value = d.max_size_mb || '0';
            document.getElementById('path_prefix').value = d.path_prefix || 'pterodactyl-backups';
            document.getElementById('wings_backup_dir').value = d.wings_backup_dir || '/var/lib/pterodactyl/backups';
            document.getElementById('s3_endpoint').value = d.s3_endpoint || '';
            document.getElementById('s3_region').value = d.s3_region || 'us-east-1';
            document.getElementById('s3_bucket').value = d.s3_bucket || '';
            document.getElementById('s3_access_key').value = d.s3_access_key || '';
            document.getElementById('s3_secret_hint').textContent = d.has_s3_secret ? 'Secret key saved.' : 'Not configured.';
            document.getElementById('gdrive_client_id').value = d.gdrive_client_id || '';
            document.getElementById('gdrive_folder_id').value = d.gdrive_folder_id || '';
            document.getElementById('gdrive_secret_hint').textContent = d.has_gdrive_secret ? 'Client secret saved.' : 'Not configured.';
            document.getElementById('gdrive_refresh_hint').textContent = d.has_gdrive_refresh ? 'Refresh token saved.' : 'Not configured.';

            toggleProviderFields();

            const tbody = document.getElementById('recent-logs-body');
            const logs = d.recent_logs || [];
            if (!logs.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">No sync activity recorded yet.</td></tr>';
                return;
            }
            tbody.innerHTML = logs.map(l => {
                const badge = l.status === 'synced' ? 'label-success'
                    : l.status === 'failed' ? 'label-danger'
                    : l.status === 'uploading' ? 'label-info'
                    : 'label-warning';
                return `<tr>
                    <td>${l.server_name}</td>
                    <td>${l.backup_name}</td>
                    <td><code>${(l.provider || '').toUpperCase()}</code></td>
                    <td><span class="label ${badge}">${l.status}</span></td>
                </tr>`;
            }).join('');
        });
    }

    loadSettings();

    document.getElementById('offsite-sync-form').addEventListener('submit', function (e) {
        e.preventDefault();
        fetch('/api/client/extensions/offsitebackupsync/admin/settings', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({
                provider: providerSelect.value,
                sync_mode: document.getElementById('sync_mode').value,
                max_size_mb: parseInt(document.getElementById('max_size_mb').value || '0', 10),
                path_prefix: document.getElementById('path_prefix').value,
                wings_backup_dir: document.getElementById('wings_backup_dir').value,
                s3_endpoint: document.getElementById('s3_endpoint').value,
                s3_region: document.getElementById('s3_region').value,
                s3_bucket: document.getElementById('s3_bucket').value,
                s3_access_key: document.getElementById('s3_access_key').value,
                s3_secret_key: document.getElementById('s3_secret_key').value,
                gdrive_client_id: document.getElementById('gdrive_client_id').value,
                gdrive_client_secret: document.getElementById('gdrive_client_secret').value,
                gdrive_refresh_token: document.getElementById('gdrive_refresh_token').value,
                gdrive_folder_id: document.getElementById('gdrive_folder_id').value
            })
        })
        .then(async r => {
            const data = await r.json();
            if (!r.ok) throw new Error(data.message || 'Failed to save settings.');
            document.getElementById('s3_secret_key').value = '';
            document.getElementById('gdrive_client_secret').value = '';
            document.getElementById('gdrive_refresh_token').value = '';
            showAlert('success', 'Off-Site Backup Sync settings saved successfully.');
            loadSettings();
        })
        .catch(err => showAlert('danger', err.message));
    });

    document.getElementById('test-conn-btn').addEventListener('click', function () {
        showAlert('info', 'Testing connection to external storage...');
        fetch('/api/client/extensions/offsitebackupsync/admin/test-connection', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
        })
        .then(async r => {
            const data = await r.json();
            showAlert(r.ok ? 'success' : 'danger', data.message || 'Done.');
        });
    });

    document.getElementById('run-sync-btn').addEventListener('click', function () {
        showAlert('info', 'Running sync for pending backups...');
        fetch('/api/client/extensions/offsitebackupsync/admin/run-now', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
        })
        .then(r => r.json())
        .then(res => {
            const s = res.data || { synced: 0, failed: 0, skipped: 0 };
            showAlert('success', `Sync completed: ${s.synced} synced, ${s.failed} failed, ${s.skipped} skipped.`);
            loadSettings();
        });
    });
});
</script>