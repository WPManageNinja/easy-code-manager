<template>
    <div class="fsnip_settings fsnip_ghsync">
        <div class="fsnip_page_bar">
            <h1>{{ $t('GitHub Sync') }}</h1>
            <div class="fsnip_ghsync_bar_actions">
                <el-button @click="toggleSettings()">
                    {{ showSettings ? $t('Hide connection settings') : $t('Connection settings') }}
                </el-button>
                <el-button v-if="configured" :loading="refreshing" :disabled="fetching || refreshing"
                           @click="refreshRemote()">
                    {{ $t('Refresh from GitHub') }}
                </el-button>
            </div>
        </div>

        <p class="fsnip_settings_intro">
            {{ $t('Pull shared PHP snippets from a GitHub repository into local storage while keeping your own snippets untouched.') }}
        </p>

        <section v-if="fetching" class="fsnip_card">
            <div class="fsnip_card_head"><el-skeleton :rows="6" animated/></div>
        </section>

        <template v-else>
            <div v-if="!storageOk" class="fsnip_setting_warning fsnip_ghsync_banner" role="alert">
                <!-- translators: %s: filesystem path of the snippets storage directory -->
                {{ $t('Storage directory is missing or not writable: %s', storageDir) }}
            </div>

            <div v-if="configured" class="fsnip_card">
                <div class="fsnip_setting fsnip_ghsync_status">
                    <div class="fsnip_ghsync_status_items">
                        <span class="fsnip_ghsync_repo">
                            <span class="fsnip_ghsync_dot" :class="connected ? 'is_ok' : 'is_err'" aria-hidden="true"></span>
                            <strong>{{ savedRepo }}</strong>
                            <code class="fsnip_setting_code">{{ savedBranch }}</code>
                        </span>
                        <span class="fsnip_ghsync_meta">
                            <template v-if="tokenLocked">{{ $t('Token: wp-config.php') }}</template>
                            <template v-else-if="hasSavedToken">{{ $t('Token: Saved') }}</template>
                            <template v-else>{{ $t('Token: None') }}</template>
                        </span>
                        <span v-if="connected" class="fsnip_ghsync_meta">
                            <span v-if="counts.updates > 0" class="fsnip_tag is_error">
                                <!-- translators: %d: number of snippets with available updates -->
                                {{ $t('%d update(s)', counts.updates) }}
                            </span>
                            <span class="fsnip_tag is_warning">
                                <!-- translators: %d: number of new remote snippets -->
                                {{ $t('%d new', counts.new) }}
                            </span>
                            <span class="fsnip_tag is_success">
                                <!-- translators: %d: number of snippets already up to date -->
                                {{ $t('%d up to date', counts.up_to_date) }}
                            </span>
                        </span>
                    </div>
                </div>
            </div>

            <settings-card v-if="showSettings"
                           :title="$t('Connection and credentials')"
                           :description="$t('Connect to a public or private GitHub repository containing PHP snippet files.')">
                <setting-row :title="$t('GitHub repository')"
                             :description="$t('Enter the repository in owner/repo format.')">
                    <el-input v-model="form.repo" class="fsnip_ghsync_input" :disabled="!canEdit"
                              placeholder="owner/repo" :aria-label="$t('GitHub repository')"/>
                </setting-row>
                <setting-row :title="$t('Branch')"
                             :description="$t('The branch to read snippets from.')">
                    <el-input v-model="form.branch" class="fsnip_ghsync_input" :disabled="!canEdit"
                              placeholder="main" :aria-label="$t('Branch')"/>
                </setting-row>
                <setting-row :title="$t('Root folder')"
                             :description="$t('Subfolders inside this path are discovered automatically. Leave blank to scan the repository root.')">
                    <el-input v-model="form.folders" class="fsnip_ghsync_input" :disabled="!canEdit"
                              placeholder="snippets" :aria-label="$t('Root folder')"/>
                </setting-row>
                <setting-row :stacked="!tokenLocked && hasSavedToken"
                             :title="$t('GitHub token')"
                             :description="$t('Optional for public repositories. For private repositories use a fine-grained token with Contents read-only access.')">
                    <template #note>
                        <div v-if="tokenLocked" class="fsnip_setting_warning" role="note">
                            {{ $t('Using FLUENT_SNIPPETS_GITHUB_TOKEN from wp-config.php.') }}
                        </div>
                    </template>
                    <template v-if="!tokenLocked">
                        <div class="fsnip_ghsync_token_row">
                            <el-input v-model="form.token" class="fsnip_ghsync_input" type="password"
                                      show-password autocomplete="new-password"
                                      :disabled="!canEdit || form.clear_token"
                                      :placeholder="hasSavedToken ? $t('Token saved (leave blank to keep)') : $t('Optional for public repos')"
                                      :aria-label="$t('GitHub token')"/>
                            <el-checkbox v-if="hasSavedToken && canEdit" v-model="form.clear_token">
                                {{ $t('Clear saved token') }}
                            </el-checkbox>
                        </div>
                    </template>
                    <code v-else class="fsnip_setting_code">FLUENT_SNIPPETS_GITHUB_TOKEN</code>
                </setting-row>
                <div v-if="canEdit" class="fsnip_ghsync_card_footer">
                    <el-button type="primary" :loading="savingSettings" :disabled="savingSettings"
                               @click="saveSettings()">
                        {{ $t('Save connection settings') }}
                    </el-button>
                </div>
            </settings-card>

            <settings-card v-if="availableFolders.length > 0"
                           :title="$t('Folders on this site')"
                           :description="$t('Check any folder to hide it from this site sync list.')">
                <div class="fsnip_setting fsnip_ghsync_folders">
                    <el-checkbox v-for="folder in availableFolders" :key="folder.name"
                                 v-model="excludedSelection" :value="folder.name" :disabled="!canEdit">
                        <code class="fsnip_setting_code">{{ folder.name }}</code>
                        <span class="fsnip_ghsync_muted">
                            <template v-if="folder.count !== null">({{ folder.count }})</template>
                            <template v-else>{{ $t('(missing)') }}</template>
                        </span>
                    </el-checkbox>
                </div>
                <div v-if="canEdit" class="fsnip_ghsync_card_footer">
                    <el-button :loading="savingExclusions" :disabled="savingExclusions"
                               @click="saveExclusions()">
                        {{ $t('Apply folder visibility') }}
                    </el-button>
                </div>
            </settings-card>

            <div v-if="error && configured" class="fsnip_setting_warning fsnip_ghsync_banner" role="alert">
                {{ error }}
            </div>

            <section v-if="connected && groups.length === 0" class="fsnip_card">
                <div class="fsnip_card_head">
                    <p>{{ $t('No snippets match the current folder settings.') }}</p>
                </div>
            </section>

            <section v-else-if="connected" class="fsnip_card fsnip_ghsync_list_card">
                <div class="fsnip_ghsync_toolbar">
                    <div class="fsnip_ghsync_chips">
                        <button type="button" class="fsnip_ghsync_chip"
                                :class="{is_active: activeGroup === 'all'}"
                                @click="activeGroup = 'all'">
                            {{ $t('All') }}
                        </button>
                        <button v-for="group in groups" :key="group.name" type="button"
                                class="fsnip_ghsync_chip"
                                :class="{is_active: activeGroup === group.name}"
                                @click="activeGroup = group.name">
                            <!-- translators: 1: folder name, 2: snippet count in folder -->
                            {{ $t('%1$s (%2$d)', group.name, group.items.length) }}
                        </button>
                    </div>
                    <el-input v-model="searchQuery" clearable class="fsnip_ghsync_search"
                              :placeholder="$t('Search snippets...')"
                              :aria-label="$t('Search snippets')"/>
                </div>

                <div v-for="group in filteredGroups" :key="group.name" class="fsnip_ghsync_group">
                    <div class="fsnip_ghsync_group_head">
                        <el-checkbox :model-value="isGroupAllSelected(group)"
                                     :indeterminate="isGroupSomeSelected(group)"
                                     :disabled="!canEdit"
                                     @change="toggleGroup(group, $event)">
                            <strong>{{ group.name }}</strong>
                            <span class="fsnip_ghsync_muted">({{ group.items.length }})</span>
                        </el-checkbox>
                    </div>
                    <div class="fsnip_ghsync_rows">
                        <div v-for="item in group.items" :key="item.path" class="fsnip_ghsync_row">
                            <div class="fsnip_ghsync_cell_check">
                                <el-checkbox v-model="selectedPaths" :value="item.path"
                                             :disabled="!canEdit"
                                             :aria-label="item.display_name"/>
                            </div>
                            <div class="fsnip_ghsync_cell_name">
                                <strong>{{ item.display_name }}</strong>
                                <div class="fsnip_ghsync_sub">
                                    <code>{{ item.file_name }}</code>
                                    <span aria-hidden="true"> -> </span>
                                    <code>{{ item.local_file }}</code>
                                </div>
                            </div>
                            <div class="fsnip_ghsync_cell_status">
                                <span v-if="item.sync_status === 'update'" class="fsnip_tag is_error">
                                    {{ $t('Update available') }}
                                </span>
                                <span v-else-if="item.sync_status === 'new'" class="fsnip_tag is_warning">
                                    {{ $t('New') }}
                                </span>
                                <span v-else class="fsnip_tag is_success">
                                    {{ $t('Up to date') }}
                                </span>
                            </div>
                            <div class="fsnip_ghsync_cell_local">
                                <span v-if="item.local_status === 'published'" class="fsnip_tag is_success">
                                    {{ $t('Published') }}
                                </span>
                                <span v-else-if="item.local_status === 'draft'" class="fsnip_tag is_neutral">
                                    {{ $t('Draft') }}
                                </span>
                                <span v-else class="fsnip_ghsync_muted">
                                    {{ $t('Not installed') }}
                                </span>
                            </div>
                            <div class="fsnip_ghsync_cell_date">
                                {{ item.synced_at || '-' }}
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="filteredGroups.length === 0" class="fsnip_card_head">
                    <p>{{ $t('No snippets match your search filter.') }}</p>
                </div>

                <div class="fsnip_ghsync_footer">
                    <div class="fsnip_ghsync_quick_actions">
                        <el-button size="small" :disabled="!canEdit" @click="selectByStatus('update')">
                            {{ $t('Select updates') }}
                        </el-button>
                        <el-button size="small" :disabled="!canEdit" @click="selectByStatus('new')">
                            {{ $t('Select new') }}
                        </el-button>
                        <el-button size="small" :disabled="!canEdit" @click="selectedPaths = []">
                            {{ $t('Clear') }}
                        </el-button>
                        <span class="fsnip_ghsync_muted">
                            {{ $t('Local snippets stay untouched. Existing published or draft status is preserved.') }}
                        </span>
                    </div>
                    <el-button v-if="canEdit" type="primary" :loading="syncing"
                               :disabled="syncing || selectedPaths.length === 0"
                               @click="pullSelected()">
                        <!-- translators: %d: number of selected snippets to sync -->
                        {{ selectedPaths.length > 0 ? $t('Sync selected (%d)', selectedPaths.length) : $t('Sync selected') }}
                    </el-button>
                </div>
            </section>
        </template>
    </div>
</template>

<script type="text/babel">
import SettingsCard from './_SettingsCard.vue';
import SettingRow from './_SettingRow.vue';

export default {
    name: 'GitHubSync',
    components: {
        SettingsCard,
        SettingRow
    },
    data() {
        return {
            fetching: true,
            refreshing: false,
            savingSettings: false,
            savingExclusions: false,
            syncing: false,
            showSettings: false,
            configured: false,
            connected: false,
            error: '',
            storageOk: true,
            storageDir: '',
            savedRepo: '',
            savedBranch: 'main',
            hasSavedToken: false,
            tokenLocked: false,
            counts: {
                updates: 0,
                new: 0,
                up_to_date: 0
            },
            form: {
                repo: '',
                branch: 'main',
                folders: 'snippets',
                token: '',
                clear_token: false
            },
            availableFolders: [],
            excludedSelection: [],
            groups: [],
            activeGroup: 'all',
            searchQuery: '',
            selectedPaths: []
        };
    },
    computed: {
        filteredGroups() {
            const q = (this.searchQuery || '').trim().toLowerCase();
            return this.groups
                .filter(group => this.activeGroup === 'all' || this.activeGroup === group.name)
                .map(group => {
                    const items = q
                        ? group.items.filter(item => {
                            const hay = [item.display_name, item.path, item.local_file, group.name].join(' ').toLowerCase();
                            return hay.indexOf(q) !== -1;
                        })
                        : group.items;
                    return {
                        name: group.name,
                        items
                    };
                })
                .filter(group => group.items.length > 0);
        }
    },
    methods: {
        applyPayload(data, autoSelectUpdates = false) {
            const s = data.settings || {};
            this.configured = !!data.configured;
            this.connected = !!data.connected;
            this.error = data.error || '';
            this.storageOk = data.storage_ok !== false;
            this.storageDir = data.storage_dir || '';
            this.savedRepo = s.repo || '';
            this.savedBranch = s.branch || 'main';
            this.hasSavedToken = !!s.has_saved_token;
            this.tokenLocked = !!s.token_locked;
            this.counts = data.counts || {updates: 0, new: 0, up_to_date: 0};
            this.form.repo = s.repo || '';
            this.form.branch = s.branch || 'main';
            this.form.folders = typeof s.folders === 'string' ? s.folders : 'snippets';
            this.form.token = '';
            this.form.clear_token = false;
            this.availableFolders = Array.isArray(data.available_folders) ? data.available_folders : [];
            this.excludedSelection = this.availableFolders.filter(f => f.excluded).map(f => f.name);
            this.groups = Array.isArray(data.groups) ? data.groups : [];

            const visiblePaths = new Set();
            this.groups.forEach(group => {
                group.items.forEach(item => {
                    visiblePaths.add(item.path);
                });
            });
            this.selectedPaths = this.selectedPaths.filter(path => visiblePaths.has(path));

            if (!this.connected) {
                this.showSettings = true;
            }

            if (autoSelectUpdates) {
                this.selectByStatus('update');
            }
        },
        fetchStatus() {
            this.fetching = true;
            this.$get('github-sync')
                .then(response => {
                    this.applyPayload(response, true);
                })
                .catch(errors => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.fetching = false;
                });
        },
        refreshRemote() {
            this.refreshing = true;
            this.$post('github-sync/refresh')
                .then(response => {
                    this.applyPayload(response, false);
                    this.$notify.success(this.$t('Refreshed snippet list from GitHub.'));
                })
                .catch(errors => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.refreshing = false;
                });
        },
        saveSettings() {
            this.savingSettings = true;
            this.$post('github-sync/settings', {
                settings: {
                    repo: this.form.repo,
                    branch: this.form.branch,
                    folders: this.form.folders,
                    token: this.form.token,
                    clear_token: this.form.clear_token
                }
            })
                .then(response => {
                    this.$notify.success(response.message);
                    this.applyPayload(response, true);
                })
                .catch(errors => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.savingSettings = false;
                });
        },
        saveExclusions() {
            this.savingExclusions = true;
            this.$post('github-sync/exclusions', {
                exclude_folders: this.excludedSelection
            })
                .then(response => {
                    this.$notify.success(response.message);
                    this.applyPayload(response, false);
                })
                .catch(errors => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.savingExclusions = false;
                });
        },
        pullSelected() {
            if (this.selectedPaths.length === 0) {
                return;
            }
            this.syncing = true;
            this.$post('github-sync/pull', {
                paths: this.selectedPaths
            })
                .then(response => {
                    if (Array.isArray(response.errors) && response.errors.length > 0) {
                        this.$notify.warning(response.message + ' ' + response.errors.join(' | '));
                    } else {
                        this.$notify.success(response.message);
                    }
                    this.applyPayload(response, false);
                    this.selectedPaths = [];
                })
                .catch(errors => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.syncing = false;
                });
        },
        toggleSettings() {
            this.showSettings = !this.showSettings;
        },
        selectByStatus(status) {
            const paths = [];
            this.groups.forEach(group => {
                group.items.forEach(item => {
                    if (item.sync_status === status) {
                        paths.push(item.path);
                    }
                });
            });
            this.selectedPaths = paths;
        },
        isGroupAllSelected(group) {
            return group.items.length > 0 && group.items.every(item => this.selectedPaths.includes(item.path));
        },
        isGroupSomeSelected(group) {
            const count = group.items.filter(item => this.selectedPaths.includes(item.path)).length;
            return count > 0 && count < group.items.length;
        },
        toggleGroup(group, checked) {
            const groupPaths = group.items.map(item => item.path);
            if (checked) {
                const merged = new Set([...this.selectedPaths, ...groupPaths]);
                this.selectedPaths = Array.from(merged);
            } else {
                this.selectedPaths = this.selectedPaths.filter(path => !groupPaths.includes(path));
            }
        }
    },
    mounted() {
        this.fetchStatus();
    }
};
</script>

<style lang="scss">
.fsnip_ghsync_bar_actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}

.fsnip_ghsync_banner {
    max-width: 936px;
    margin: 0 auto 20px;
}

.fsnip_ghsync_status {
    border-top: none;
}

.fsnip_ghsync_input {
    width: 280px;
    max-width: 100%;
}

.fsnip_ghsync_token_row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 14px;
}

.fsnip_ghsync_status_items {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 18px;
    font-size: 13.5px;
    color: var(--fsnip-text);
}

.fsnip_ghsync_repo {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.fsnip_ghsync_dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;

    &.is_ok {
        background: var(--fsnip-success-fg, #16a34a);
    }

    &.is_err {
        background: var(--fsnip-danger-fg, #dc2626);
    }
}

.fsnip_ghsync_meta {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--fsnip-text-mid);
}

.fsnip_ghsync_muted {
    color: var(--fsnip-text-light);
    font-size: 12.5px;
}

.fsnip_ghsync_card_footer {
    display: flex;
    justify-content: flex-end;
    padding: 14px 24px;
    border-top: 1px solid var(--fsnip-border);
    background: var(--fsnip-surface-sunk);
}

.fsnip_ghsync_folders {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-start;
    gap: 10px 20px;
    padding: 16px 24px;
}

.fsnip_ghsync_list_card {
    overflow: hidden;
}

.fsnip_ghsync_toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 24px;
    border-bottom: 1px solid var(--fsnip-border);
    background: var(--fsnip-surface-sunk);
}

.fsnip_ghsync_chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.fsnip_ghsync_chip {
    border: 1px solid var(--fsnip-border-strong);
    background: var(--fsnip-surface);
    color: var(--fsnip-text);
    border-radius: 999px;
    padding: 4px 12px;
    font-size: 12.5px;
    cursor: pointer;
    line-height: 1.5;

    &.is_active {
        background: var(--fsnip-accent);
        border-color: var(--fsnip-accent);
        color: var(--fsnip-accent-contrast);
    }
}

.fsnip_ghsync_search {
    width: 220px;
}

.fsnip_ghsync_group_head {
    padding: 10px 24px;
    background: var(--fsnip-surface-sunk);
    border-top: 1px solid var(--fsnip-border);
    border-bottom: 1px solid var(--fsnip-border);
}

.fsnip_ghsync_group:first-child .fsnip_ghsync_group_head {
    border-top: none;
}

.fsnip_ghsync_row {
    display: grid;
    grid-template-columns: 32px minmax(0, 1fr) 150px 120px 150px;
    align-items: center;
    gap: 12px;
    padding: 12px 24px;
    border-bottom: 1px solid var(--fsnip-border);
    font-size: 13.5px;

    &:hover {
        background: var(--fsnip-surface-sunk);
    }
}

.fsnip_ghsync_cell_name strong {
    color: var(--fsnip-heading);
    display: block;
}

.fsnip_ghsync_sub {
    color: var(--fsnip-text-light);
    font-size: 12px;
    margin-top: 2px;
    word-break: break-word;
}

.fsnip_ghsync_cell_date {
    color: var(--fsnip-text-light);
    font-size: 12.5px;
    text-align: right;
}

.fsnip_ghsync_footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 24px;
    background: var(--fsnip-surface-sunk);
    border-top: 1px solid var(--fsnip-border);
}

.fsnip_ghsync_quick_actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

@media (max-width: 782px) {
    .fsnip_ghsync_card_footer,
    .fsnip_ghsync_folders,
    .fsnip_ghsync_toolbar,
    .fsnip_ghsync_group_head,
    .fsnip_ghsync_row,
    .fsnip_ghsync_footer {
        padding-left: 16px;
        padding-right: 16px;
    }

    .fsnip_ghsync_input {
        width: 100%;
    }

    .fsnip_ghsync_row {
        grid-template-columns: 28px minmax(0, 1fr);
    }

    .fsnip_ghsync_cell_status,
    .fsnip_ghsync_cell_local,
    .fsnip_ghsync_cell_date {
        grid-column: 2;
        text-align: left;
    }

    .fsnip_ghsync_search {
        width: 100%;
    }
}
</style>
