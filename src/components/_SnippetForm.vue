<template>
    <el-form label-position="top" :model="snippet.meta" class="fsnip_editor" @submit.prevent>
        <div class="fsnip_editor_main">
            <div class="fsnip_editor_code">
                <slot name="code_editor_before"></slot>

                <div class="fsnip_code_head">
                    <span>{{ $t('Code') }}</span>
                    <span v-if="!is_new" class="fsn_label" :class="'fsn_'+snippet.meta.type">{{ getLangLabelName(snippet.meta.type) }}</span>
                </div>

                <save-error-panel v-if="errorDetails" :details="errorDetails" />
                <div v-else-if="errors.has('code')" class="code_error_block" role="alert">
                    <p>{{ errors.get('code') }}</p>
                    <pre>{{ errors.get('code_explanation') }}</pre>
                </div>

                <code-editor
                    :langType="snippet.meta.type"
                    v-model="snippet.code"
                    :conditions="snippet.meta.condition"
                    :autofocus="!is_new"
                    :errorLine="errorLine"
                />
            </div>

            <advanced-conditions :snippet="snippet" />
        </div>

        <div class="fsnip_editor_side">
            <where-run :snippet="snippet" :is_new="is_new" />

            <section class="fsnip_details" aria-labelledby="fsnip_details_heading">
                <h2 id="fsnip_details_heading" class="fsnip_section_title">{{ $t('Details') }}</h2>

                <div class="fsnip_detail">
                    <span class="fsnip_detail_label" aria-hidden="true">{{ $t('Group') }}</span>
                    <select-plus :label="$t('Snippet Group')" :create_label="$t('Create new group')"
                                 :options="appVars.groups" v-model="snippet.meta.group" />
                </div>

                <div class="fsnip_detail">
                    <span class="fsnip_detail_label" aria-hidden="true">{{ $t('Tags') }}</span>
                    <tag-creator v-model="snippet.meta.tags" />
                </div>

                <div class="fsnip_detail">
                    <span class="fsnip_detail_label" aria-hidden="true">{{ $t('Priority') }}</span>
                    <div>
                        <el-input-number class="fsnip_priority" v-model="snippet.meta.priority" :min="1"
                                         :controls="false" :aria-label="$t('Priority')"
                                         aria-describedby="fsnip_priority_help" />
                        <p id="fsnip_priority_help" class="fsnip_detail_help">{{ $t('Lower numbers run first.') }}</p>
                    </div>
                </div>

                <div v-if="snippet.meta.type == 'css' || snippet.meta.type == 'js'" class="fsnip_detail_options">
                    <el-checkbox true-value="yes" false-value="no" v-model="snippet.meta.load_as_file"
                                 aria-describedby="fsnip_load_as_file_help">
                        {{ $t('Load as a separate file') }}
                    </el-checkbox>
                    <p id="fsnip_load_as_file_help" class="fsnip_detail_help">
                        {{ $t('The browser loads this code from its own file instead of from the page.') }}
                    </p>

                    <template v-if="snippet.meta.type == 'css'">
                        <el-checkbox true-value="yes" false-value="no" v-model="snippet.meta.load_in_block_editor"
                                     aria-describedby="fsnip_block_editor_help">
                            {{ $t('Load in the block editor') }}
                        </el-checkbox>
                        <p id="fsnip_block_editor_help" class="fsnip_detail_help">
                            {{ $t('These styles also apply while you edit a post or page.') }}
                        </p>
                    </template>
                </div>
            </section>
        </div>
    </el-form>
</template>

<script type="text/babel">
import TagCreator from './_TagCreator.vue'
import CodeEditor from './_CodeEditor.vue'
import SelectPlus from './_SelectPlus.vue';
import AdvancedConditions from './AdvancedConditions.vue';
import WhereRun from './_WhereRun.vue';
import SaveErrorPanel from './_SaveErrorPanel.vue';

export default {
    name: 'SnippetForm',
    components: {
        TagCreator,
        CodeEditor,
        SelectPlus,
        AdvancedConditions,
        WhereRun,
        SaveErrorPanel
    },
    computed: {
        // Every failure carries `error_details`, whatever it was about: bad code, a full
        // disk, an expired token.
        errorDetails() {
            const details = this.errors.get('error_details');
            return (details && details.title) ? details : null;
        },
        errorLine() {
            return this.errorDetails ? parseInt(this.errorDetails.line, 10) || 0 : 0;
        }
    },
    props: ['snippet', 'is_new', 'errors']
}
</script>
