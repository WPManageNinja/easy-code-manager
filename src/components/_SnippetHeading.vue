<template>
    <div class="fsnip_heading">
        <div class="fsnip_heading_text">
            <nav class="fsnip_crumbs" :aria-label="$t('Breadcrumb')">
                <router-link :to="{ name: 'dashboard' }">{{ $t('Code Snippets') }}</router-link>
                <span aria-hidden="true">/</span>
                <span v-if="is_new" aria-current="page">{{ $t('Create New') }}</span>
            </nav>

            <template v-if="!meta">
                <h1 class="fsnip_heading_title">{{ $t('Snippet details') }}</h1>
            </template>
            <template v-else>
                <div v-if="showNameField" class="fsnip_heading_fields" @keydown.esc="cancelEditing()">
                    <!-- The fields replace the visible heading, so the page keeps its h1 for the heading list. -->
                    <h1 class="fsnip_sr_only">{{ is_new ? $t('Create new snippet') : meta.name }}</h1>
                    <el-input ref="name" class="fsnip_heading_name" size="large" v-model="meta.name"
                              :aria-label="$t('Snippet Name')" :placeholder="$t('Your Snippet Name')"
                              :aria-invalid="errors.has('name') ? 'true' : null"
                              @keydown.enter.prevent="finishEditing()"/>
                    <!--
                        v-if, because a role="alert" region that is always in the page is not
                        announced by some screen readers when text arrives in it.
                    -->
                    <div v-if="errors.has('name')" class="fsnip_field_error" role="alert">{{ errors.get('name') }}</div>
                    <el-input v-if="showDescriptionField" ref="description" type="textarea"
                              :autosize="{minRows: 2, maxRows: 6}" v-model="meta.description"
                              :aria-label="$t('Description')"
                              :placeholder="$t('Internal Description for this snippet')"/>
                    <el-button v-if="!is_new" size="small" :disabled="!hasName" @click="finishEditing()">
                        {{ $t('Done') }}
                    </el-button>
                </div>
                <template v-else>
                    <div class="fsnip_heading_line">
                        <h1 class="fsnip_heading_title">{{ meta.name }}</h1>
                        <button v-if="canEdit" ref="edit" type="button" class="fsnip_heading_edit"
                                :aria-label="$t('Edit name and description')" :title="$t('Edit name and description')"
                                @click="startEditing('name')">
                            <el-icon aria-hidden="true"><EditPen/></el-icon>
                        </button>
                        <span v-if="status" class="fsnip_tag" :class="status.className">{{ status.label }}</span>
                    </div>
                    <p v-if="meta.description" class="fsnip_heading_desc">{{ meta.description }}</p>
                </template>

                <button v-if="canEdit && !showDescriptionField && !meta.description" type="button"
                        class="fsnip_heading_add" @click="startEditing('description')">
                    <el-icon aria-hidden="true"><EditPen/></el-icon>
                    {{ $t('Add a description') }}
                </button>
            </template>
        </div>
        <div class="fsnip_heading_actions">
            <slot></slot>
        </div>
    </div>
</template>

<script type="text/babel">
import {EditPen} from '@element-plus/icons-vue';
import {markRaw} from 'vue';

export default {
    name: 'SnippetHeading',
    components: {
        EditPen: markRaw(EditPen)
    },
    props: {
        meta: {
            type: Object,
            default: null
        },
        errors: {
            type: Object,
            required: true
        },
        error: {
            type: String,
            default: ''
        },
        is_new: {
            type: Boolean,
            default: false
        },
        saving: {
            type: Boolean,
            default: false
        }
    },
    data() {
        return {
            editing: false,
            before: null
        }
    },
    computed: {
        hasName() {
            return !!(this.meta.name && this.meta.name.trim());
        },
        showNameField() {
            return this.canEdit && (this.is_new || this.editing || this.errors.has('name'));
        },
        showDescriptionField() {
            return this.showNameField && (this.editing || !this.is_new);
        },
        status() {
            if (this.error) {
                return {label: this.$_x('Paused', 'Snippet status'), className: 'is_error'};
            }

            if (this.meta.status == 'published') {
                return {label: this.$_x('Active', 'Snippet status'), className: 'is_success'};
            }

            return {label: this.$_x('Inactive', 'Snippet status'), className: 'is_neutral'};
        }
    },
    watch: {
        saving(isSaving) {
            if (!isSaving && !this.is_new && this.hasName && !this.errors.has('error_details')) {
                this.editing = false;
            }
        }
    },
    methods: {
        startEditing(field) {
            if (!this.editing) {
                this.before = {name: this.meta.name, description: this.meta.description};
            }

            this.editing = true;
            this.$nextTick(() => this.$refs[field] && this.$refs[field].focus());
        },
        finishEditing() {
            if (this.is_new || !this.hasName) {
                return;
            }

            this.editing = false;
            this.returnFocus();
        },
        cancelEditing() {
            if (this.is_new || !this.editing) {
                return;
            }

            Object.assign(this.meta, this.before);
            this.finishEditing();
        },
        // The field that had the focus is gone, and the browser would drop it at the top of the page.
        returnFocus() {
            this.$nextTick(() => this.$refs.edit && this.$refs.edit.focus());
        }
    },
    mounted() {
        if (this.is_new && this.canEdit) {
            this.$refs.name.focus();
        }
    }
}
</script>
