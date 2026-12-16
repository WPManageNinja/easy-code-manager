<template>
    <div class="box_wrapper">
        <div class="box">
            <snippet-heading :is_new="true" :meta="snippet.meta" :errors="errors" :saving="saving">
                <div v-if="canEdit" class="box_actions">
                    <el-button @click="saveCode()" :disabled="saving" v-loading="saving" type="primary">
                        {{ $t('Create Snippet') }}
                    </el-button>
                </div>
            </snippet-heading>
            <snippet-form :errors="errors" :is_new="true" :snippet="snippet">
                <template v-slot:code_editor_before>
                    <el-form-item class="fsnip_type_picker" :label="$t('Snippet Type')">
                        <el-radio-group @change="snippetTypeChanged()" v-model="snippet.meta.type">
                            <el-radio v-for="snippetType in appVars.snippet_types" :key="snippetType.value"
                                      :value="snippetType.value">
                                {{ snippetType.label }}
                                <span :class="'fsn_'+snippetType.value.toLowerCase()" class="fsn_label">
                                    {{ getLangLabelName(snippetType.value) }}
                                </span>
                            </el-radio>
                        </el-radio-group>
                    </el-form-item>
                </template>
            </snippet-form>
        </div>
    </div>
</template>

<script type="text/babel">
import SnippetForm from './_SnippetForm.vue'
import SnippetHeading from './_SnippetHeading.vue'
import Errors from '../Bits/Errors.js'

export default {
    name: 'CreateSnippet',
    components: {
        SnippetForm,
        SnippetHeading
    },
    data() {
        return {
            snippet: {
                code: '',
                meta: {
                    name: '',
                    type: 'PHP',
                    status: 'draft',
                    description: '',
                    run_at: 'all',
                    tags: '',
                    priority: 10
                }
            },
            saving: false,
            errors: new Errors()
        }
    },
    methods: {
        saveCode() {
            // Same reasoning as SnippetEditView.saveCode(): the button is gone, the
            // keyboard shortcut and the confirm dialog are not.
            if (!this.canEdit) {
                return;
            }

            // validate the code
            if (!this.snippet.code) {
                this.$notify.error(this.$t('Please enter some code to save'));
                return;
            }
            // check if snippet starts with <?php
            if (this.snippet.meta.type == 'PHP' && this.snippet.code.trim().startsWith('<?php')) {
                this.$notify.error(this.$t('The code should not start with <?php'));
                return;
            }

            if(!this.snippet.meta.name) {
                this.$prompt(this.$t('Please enter a name for the snippet'), this.$t('Snippet Name'), {
                    confirmButtonText: this.$t('Save'),
                    cancelButtonText: this.$t('Cancel'),
                    inputPattern: /\S/,
                    inputErrorMessage: this.$t('Name cannot be empty')
                }).then(({ value }) => {
                    this.snippet.meta.name = value;
                    this.saveCode();
                }).catch(() => {
                    this.$notify.error(this.$t('Snippet Name is required'));
                });
                return;
            }

            this.$eventBus.emit("server_error", null);
            this.errors.clear();

            this.saving = true;
            this.$ajax('post', 'fluent_snippet_create', {
                meta: JSON.stringify({...this.snippet.meta, code: this.snippet.code})
            })
                .then(response => {
                    this.$notify.success(response.message);
                    this.$router.push({name: 'edit_snippet', params: {snippet_name: response.snippet}});
                })
                .catch((errors) => {
                    if (typeof errors == 'string') {
                        this.$notify.error(this.$t('Something went wrong. Please check the errors.'));
                        this.$eventBus.emit("server_error", errors);
                        return;
                    }

                    if (errors && errors.data) {
                        this.errors.record(errors.data);
                    }

                    if (errors && errors.html) {
                        this.$eventBus.emit("server_error", errors.html);
                    }

                    this.$handleError(errors);
                })
                .finally(() => {
                    this.saving = false;
                });
        },
        snippetTypeChanged() {
            const type = this.snippet.meta.type;
            if (type == 'PHP') {
                this.snippet.meta.run_at = 'all';
            } else if (type == 'php_content') {
                this.snippet.meta.run_at = '';
            } else if (type == 'css') {
                this.snippet.meta.run_at = 'wp_head';
            } else if (type == 'js') {
                this.snippet.meta.run_at = 'wp_footer';
            }
        }
    },
    created() {
        this.snippet.meta.type = Object.keys(this.appVars.snippet_types)[0];
    }
}
</script>
