<template>
    <div class="fsnip_settings">
        <div class="fsnip_page_bar">
            <h1>{{ $t('Settings') }}</h1>
            <el-button v-if="canEdit" @click="saveSettings()" v-loading="saving" :disabled="fetching || saving"
                       type="primary">
                {{ $t('Save Settings') }}
            </el-button>
        </div>

        <p class="fsnip_settings_intro">{{ $t('How snippets are saved, and how to recover if one breaks the site.') }}</p>

        <section v-if="fetching" class="fsnip_card">
            <div class="fsnip_card_head"><el-skeleton :rows="8" animated/></div>
        </section>

        <!--
            Each switch repeats its row's title as its name. The title is text beside the
            switch, not a label tied to it, so without that the switch has no name at all.
        -->
        <template v-else>
            <settings-card :title="$t('New snippets and errors')"
                           :description="$t('What happens when you save a snippet, and when one fails.')">
                <setting-row :title="$t('Publish new snippets straight away')"
                             :description="$t('When off, a new snippet is saved as a draft and does not run until you activate it.')">
                    <el-switch :disabled="!canEdit" v-model="settings.auto_publish" active-value="yes" inactive-value="no"
                               :aria-label="$t('Publish new snippets straight away')"/>
                </setting-row>
                <setting-row :title="$t('Deactivate a snippet that causes a fatal error')"
                             :description="$t('The snippet is switched off on the spot, and the list tells you which one and why.')">
                    <template #note>
                        <div v-if="settings.auto_disable != 'yes'" class="fsnip_setting_warning" role="alert">
                            {{ $t('__SNIPPET_AUTO_DISABLE_INS__') }}
                        </div>
                    </template>
                    <el-switch :disabled="!canEdit" v-model="settings.auto_disable" active-value="yes" inactive-value="no"
                               :aria-label="$t('Deactivate a snippet that causes a fatal error')"/>
                </setting-row>
            </settings-card>

            <settings-card :title="$t('Editor and access')"
                           :description="$t('How the code editor behaves, and who can manage snippets from outside.')">
                <setting-row :title="$t('Wrap long lines in the editor')"
                             :description="$t('A line too long for the editor folds onto the next one instead of scrolling sideways.')">
                    <el-switch :disabled="!canEdit" v-model="settings.enable_line_wrap" active-value="yes" inactive-value="no"
                               :aria-label="$t('Wrap long lines in the editor')"/>
                </setting-row>
                <!--
                    The only setting here that changes what someone outside wp-admin can do,
                    so turning it on asks first (toggleRestAuthoring). The details - endpoints,
                    request format, the wp-config constant - live in the doc, not on this screen.
                -->
                <setting-row :title="$t('Enable REST API to manage snippets')"
                             :description="$t('Lets other apps add and edit snippets on this site. Only turn this on if an outside tool needs it.')">
                    <template #note>
                        <div v-if="rest_authoring_locked !== null" class="fsnip_setting_warning" role="note">
                            {{ $t('This is set in wp-config.php, so you can only change it there.') }}
                        </div>
                    </template>
                    <a href="https://fluentsnippets.com/docs/rest-api" target="_blank" rel="noopener">{{ $t('Learn more') }}<span class="fsnip_sr_only">{{ $t('(opens in a new tab)') }}</span></a>
                    <el-switch :disabled="!canEdit || rest_authoring_locked !== null"
                               :model-value="settings.rest_authoring"
                               @update:model-value="toggleRestAuthoring"
                               active-value="yes" inactive-value="no"
                               :aria-label="$t('Enable REST API to manage snippets')"/>
                </setting-row>
            </settings-card>

            <settings-card :title="$t('Safe Mode')"
                           :description="$t('Turns every snippet off at once, without the admin. Use it if a snippet locks you out of your site.')">
                <setting-row stacked :title="$t('Your Safe Mode URL')"
                             :description="$t('Save it somewhere you can reach when WordPress will not load. Treat it like a password: anyone who opens it can switch your snippets off.')">
                    <el-input :model-value="secret_url" readonly :aria-label="$t('Your Safe Mode URL')"/>
                    <el-button @click="copyItem(secret_url)">{{ $t('Copy') }}</el-button>
                </setting-row>
                <setting-row v-if="canEdit" :title="$t('Replace the URL')"
                             :description="$t('Makes a new URL, and the old one stops working. Do this if someone else may have seen it.')">
                    <el-button :loading="regenerating" :disabled="regenerating" @click="regenerateSecretUrl()">
                        {{ $t('Regenerate') }}
                    </el-button>
                </setting-row>
                <setting-row :title="$t('Turn it on from wp-config.php')"
                             :description="$t('Does the same thing, and only someone with file access can use it.')">
                    <code class="fsnip_setting_code">define('FLUENT_SNIPPETS_SAFE_MODE', true);</code>
                </setting-row>
            </settings-card>

            <settings-card :title="$t('Standalone Mode')" :description="$t('Keeps your snippets running without this plugin.')">
                <setting-row :title="$t('Run snippets from a must-use plugin')"
                             :description="is_standalone ? $t('Your snippets load from mu-plugins. They keep running if you delete FluentSnippets, so turn this off first if you want them to stop.') : $t('Your snippets keep running even if you deactivate or delete FluentSnippets.')">
                    <span class="fsnip_tag" :class="is_standalone ? 'is_success' : 'is_neutral'">
                        {{ is_standalone ? $t('On') : $t('Off') }}
                    </span>
                    <el-button v-if="canEdit" v-loading="saving" :disabled="saving"
                               :aria-label="is_standalone ? $t('Turn off Standalone Mode') : $t('Turn on Standalone Mode')"
                               @click="updateStandAloneMode(is_standalone ? 'no' : 'yes')">
                        {{ is_standalone ? $t('Turn off') : $t('Turn on') }}
                    </el-button>
                </setting-row>
            </settings-card>
        </template>
    </div>
</template>

<script type="text/babel">
import SettingsCard from './_SettingsCard.vue';
import SettingRow from './_SettingRow.vue';

export default {
    name: 'ConfigSettings',
    components: {
        SettingsCard,
        SettingRow
    },
    data() {
        return {
            settings: {
                auto_disable: 'yes',
                auto_publish: 'yes',
                enable_line_wrap: 'no',
                remove_on_uninstall: 'no',
                rest_authoring: 'no',
            },
            rest_authoring_locked: null,
            secret_url: '',
            fetching: true,
            saving: false,
            is_standalone: false,
            regenerating: false
        }
    },
    methods: {
        getSettings() {
            this.fetching = true;
            this.$get('settings')
                .then(response => {
                    this.settings = response.settings;
                    this.secret_url = response.secret_url;
                    this.is_standalone = response.is_standalone;
                    this.rest_authoring_locked = response.rest_authoring_locked;
                    this.appVars.is_standalone = response.is_standalone;
                    if (!this.settings.enable_line_wrap) {
                        this.settings.enable_line_wrap = 'no';
                    }
                    this.appVars.enable_line_wrap = this.settings.enable_line_wrap;
                })
                .catch((errors) => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.fetching = false;
                });
        },
        saveSettings() {
            this.saving = true;
            this.$post('settings', {
                settings: this.settings
            })
                .then(response => {
                    this.$notify.success(response.message);
                    this.appVars.enable_line_wrap = this.settings.enable_line_wrap;
                })
                .catch((errors) => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.saving = false;
                });
        },
        /**
         * Issue a new Safe Mode URL, after making sure the user knows what it costs.
         *
         * The confirm is not ceremony. This URL is meant to be saved somewhere reachable
         * when WordPress will not load — a password manager, a phone note, a runbook —
         * and every one of those copies stops working the moment this is pressed. Someone
         * who regenerates it and then closes the tab without saving the new one has
         * thrown away their way back into a locked-out site.
         */
        regenerateSecretUrl() {
            this.$confirm(
                this.$t('Settings_Safe_Mode_Rotate_Confirm'),
                this.$t('Generate a new Safe Mode URL?'),
                {
                    confirmButtonText: this.$t('Regenerate'),
                    cancelButtonText: this.$t('Cancel'),
                    type: 'warning'
                }
            ).then(() => {
                this.regenerating = true;

                this.$post('settings/regenerate-secret')
                    .then(response => {
                        this.secret_url = response.secret_url;
                        this.$notify.success(response.message);
                    })
                    .catch((errors) => {
                        this.$handleError(errors);
                    })
                    .finally(() => {
                        this.regenerating = false;
                    });
            }).catch(() => {
                // Dismissed the dialog. $confirm rejects on cancel; nothing to report.
            });
        },
        /**
         * Turning it on asks first, because it widens what a stolen credential can do.
         * Turning it off does not - that only ever narrows it. Either way it is saved with
         * the Save Settings button, like every other toggle in this card.
         */
        toggleRestAuthoring(value) {
            if (value !== 'yes') {
                this.settings.rest_authoring = value;
                return;
            }

            this.$confirm(
                this.$t('Settings_Rest_Authoring_Warning'),
                this.$t('Turn on the REST API?'),
                {
                    confirmButtonText: this.$t('Turn on'),
                    cancelButtonText: this.$t('Cancel'),
                    type: 'warning'
                }
            ).then(() => {
                this.settings.rest_authoring = 'yes';
            }).catch(() => {
                // Dismissed. The switch never moved, because it only follows the setting.
            });
        },
        copyItem(copyText) {
            navigator.clipboard.writeText(copyText).then(() => {
                this.$notify.success({
                    message: this.$t('The secure Safe Mode URL has been copied to your clipboard.'),
                    type: 'success'
                });
            }, () => {
                this.$notify.error({
                    message: this.$t('Failed to copy the URL.'),
                    type: 'error'
                });
            });
        },
        updateStandAloneMode(enabled) {
            this.saving = true;
            this.$post('settings/standalone', {
                enable: enabled
            })
                .then(response => {
                    this.$notify.success(response.message);
                    this.getSettings();
                })
                .catch((errors) => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.saving = false;
                });
        }
    },
    mounted() {
        this.getSettings();
    }
}
</script>
