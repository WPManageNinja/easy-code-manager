<template>
    <div class="box_wrapper">
        <div class="box">
            <snippet-heading :key="snippet ? snippet.file_name : ''" :meta="snippet ? snippet.meta : null"
                             :error="snippet ? snippet.error : ''" :errors="errors" :saving="saving">
                <div v-if="snippet && canEdit" v-loading="saving" class="box_actions">
                    <el-button v-if="!snippet.error" :disabled="loading || saving" @click="toggleStatus()">
                        {{ snippet.meta.status == 'published' ? $t('Deactivate') : $t('Activate') }}
                    </el-button>
                    <el-button :title="$t('Cmd / Ctrl + S to save')" @click="saveCode()" :disabled="loading || saving" type="primary">
                        {{$t('Update Snippet')}}
                    </el-button>
                </div>
            </snippet-heading>
            <div v-if="loading" class="box_body">
                <el-skeleton :loading="loading" :rows="10"></el-skeleton>
            </div>
            <div v-else-if="!snippet" class="box_body">
                <h2>{{$t('Sorry, this snippet could not be loaded.')}}</h2>
            </div>
            <template v-else>
                <div class="snippet_error_wrap" v-if="snippet.error">
                    <p>{{$t('__SNIPPET_FATAL_ERROR__')}}</p>
                    <p><strong>{{$t('Error Message:')}}</strong> {{snippet.error}}</p>
                    <el-button v-if="canEdit" @click="saveCode(true)" :disabled="loading || saving" type="primary">
                        {{$t('Reactivate')}}
                    </el-button>
                </div>
                <snippet-form :errors="errors" :snippet="snippet"></snippet-form>
            </template>
        </div>
    </div>
</template>

<script type="text/babel">
import SnippetForm from './_SnippetForm.vue'
import SnippetHeading from './_SnippetHeading.vue'
import Errors from '../Bits/Errors.js'

export default {
    name: 'SnippetEditView',
    props: ['snippet_name'],
    components: {
        SnippetForm,
        SnippetHeading
    },
    data() {
        return {
            loading: false,
            snippet: null,
            saving: false,
            errors: new Errors()
        }
    },
    watch: {
        /*
         * Vue Router reuses this screen when only the snippet in the address changes - the
         * address bar, back/forward. It used to keep the snippet it had loaded first while
         * saves went to the new name, writing one snippet's code over another. So a new
         * name is a new screen: drop what was loaded and fetch again.
         */
        snippet_name() {
            this.snippet = null;
            this.errors.clear();
            this.$eventBus.emit("server_error", null);
            this.fetchSnippet();
        }
    },
    methods: {
        fetchSnippet() {
            // The address can change again while this is in flight; an answer for a name
            // that is no longer in the address is dropped rather than shown.
            const requested = this.snippet_name;

            this.loading = true;
            this.$get('snippets/find', {
                snippet_name: requested
            })
                .then(response => {
                    if (requested === this.snippet_name) {
                        this.snippet = response.snippet;
                    }
                })
                .catch((errors) => {
                    if (requested !== this.snippet_name) {
                        return;
                    }

                    if (typeof errors == 'string') {
                        this.$notify.error(this.$t('Something went wrong. Please check the errors.'));
                        this.$eventBus.emit("server_error", errors);
                        return;
                    }

                    this.$handleError(errors);
                })
                .finally(() => {
                    if (requested === this.snippet_name) {
                        this.loading = false;
                    }
                });
        },
        saveCode(reactivate = false, newStatus = null) {
            /*
             * The buttons that call this are not rendered on a read-only screen, but
             * Cmd/Ctrl+S is still bound and toggleStatus() still routes through here. One
             * guard at the single choke point beats remembering every entrance.
             */
            if (!this.canEdit || !this.snippet) {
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

            this.$eventBus.emit("server_error", null);
            // Without this the panel from the previous attempt stayed on screen while the
            // next one was in flight, so a fixed snippet still looked broken.
            this.errors.clear();

            // Applied to the screen only once it is saved, so a failed save does not leave the
            // heading saying Active over a snippet that is not running.
            const status = newStatus || this.snippet.meta.status;

            // Another snippet can be on screen by the time the answer arrives.
            const fileName = this.snippet.file_name;
            const isOnScreen = () => this.snippet && this.snippet.file_name === fileName;

            this.saving = true;
            this.$ajax('post', 'fluent_snippet_update', {
                // The file this code was loaded from, not the name in the address. Whatever
                // the address says, a save can only ever write a snippet back to itself.
                fluent_saving_snippet_name: fileName,
                meta: JSON.stringify({...this.snippet.meta, status: status, code: this.snippet.code}),
                reactivate: reactivate
            })
                .then(response => {
                    this.$notify.success(this.$t('Snippet has been updated successfully'));

                    if (!isOnScreen()) {
                        return;
                    }

                    this.snippet.meta.status = status;
                    if (reactivate) {
                        this.fetchSnippet();
                    }
                })
                .catch((errors) => {

                    if (typeof errors == 'string') {
                        this.$notify.error(this.$t('Something went wrong. Please check the errors.'));
                        this.$eventBus.emit("server_error", errors);
                        return;
                    }

                    if (errors && errors.data && isOnScreen()) {
                        this.errors.record(errors.data);
                    }

                    // An HTML page came back where our JSON should have been — a PHP
                    // fatal, or a firewall's own block page. It goes to the sandboxed
                    // viewer at the top; the panel below the editor says what it means.
                    if (errors && errors.html) {
                        this.$eventBus.emit("server_error", errors.html);
                    }

                    this.$handleError(errors);
                })
                .finally(() => {
                    this.saving = false;
                });
        },
        toggleStatus() {
            this.saveCode(false, this.snippet.meta.status == 'published' ? 'draft' : 'published');
        },
        maybeKeyboardSave(e) {
            if ((window.navigator.platform.match("Mac") ? e.metaKey : e.ctrlKey) && e.keyCode == 83) {
                e.preventDefault();
                this.saveCode();
            }
        }
    },
    mounted() {
        this.fetchSnippet();
        // save the code on ctrl+s or command+s
        document.addEventListener('keydown', this.maybeKeyboardSave);
    },
    beforeUnmount() {
        document.removeEventListener('keydown', this.maybeKeyboardSave);
    }
}
</script>
