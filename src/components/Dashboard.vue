<template>
    <div class="box_wrapper">
        <div class="box">
            <div class="box_header">
                <div class="box_head">
                    <!--
                        The screen's <h1>. Every wp-admin page has one, and this app had
                        none at all - so a screen reader's heading list, which is how most
                        users move around a page they cannot see, started at h3 in the
                        middle of the screen with nothing above it saying where they were.
                    -->
                    <h1>{{ $t('Code Snippets') }}</h1>
                </div>
                <div class="box_actions">
                    <!--
                        The field filters as you type, so it needs a name of its own: a
                        placeholder is gone the moment there is a character in the box.

                        autocomplete and a name of its own, because browsers were filling a
                        saved username into an unnamed text field beside a list.
                    -->
                    <el-input clearable class="fsnip_search" :aria-label="$t('Search snippets')"
                              name="fsnip_search" autocomplete="off" :prefix-icon="SearchIcon"
                              type="text" v-model="search" :placeholder="$t('Search snippets')"/>
                    <el-button @click="showImportExport = true;">{{$t('Export/Import')}}</el-button>
                    <el-button v-if="canEdit" @click="createSnippet()" type="primary">
                        {{ $t('New Snippet') }}
                    </el-button>
                </div>
            </div>
            <div v-if="loadingFirst" class="box_body">
                <el-skeleton :rows="10" animated animation="wave"/>
            </div>
            <div v-else-if="is_empty && !loading" class="box_body">
                <div class="fsnip_empty">
                    <h1>{{$t('Thanks for installing FluentSnippets')}}</h1>
                    <p>{{$t('The High-Performance Code Snippets Plugin for WordPress')}}</p>
                    <el-button v-if="canEdit" @click="createSnippet()" size="large" type="primary">
                        {{ $t('Create Your First Snippet') }}
                    </el-button>
                    <!--
                        Nothing here yet and no way to add one from this screen. The banner
                        at the top of the page says why; this says what to do instead.
                    -->
                    <p v-else>
                        {{ $t('Dashboard_Empty_Read_Only') }}
                    </p>
                </div>
            </div>
            <div v-else class="box_body">
                <div class="fsnip_secondary_menu">
                    <!--
                        Buttons, not links. These filter the list where it stands - they
                        navigate nowhere, and as `href="#"` they were announced as links to
                        a destination that does not exist, put an entry in the browser
                        history on every press, and left the back button undoing filter
                        changes one at a time.

                        aria-current marks the one in force, which is the only thing the
                        underline was saying.
                    -->
                    <ul class="fsnip_menu" :aria-label="$t('Filter by snippet type')" role="list">
                        <li v-for="type in typeTabs" :key="type.value"
                            :class="{active_item : type.value == selectedLang}">
                            <button type="button" @click="changeLang(type.value)"
                                    :aria-current="type.value == selectedLang ? 'true' : null">
                                {{ type.label }}
                                <span v-if="type.tag" class="fsn_label" :class="'fsn_' + type.value.toLowerCase()">{{ type.tag }}</span>
                                <span v-if="type.count !== null" class="fsnip_count">{{ type.count }}</span>
                            </button>
                        </li>
                    </ul>
                    <div class="snip_right_items">
                        <!-- The tabs again, for a screen too narrow to hold them. CSS shows one or the other. -->
                        <el-select class="snip_ac_item fsnip_type_select" :aria-label="$t('Filter by snippet type')"
                                   :model-value="selectedLang" @change="changeLang">
                            <el-option v-for="type in typeTabs" :key="type.value" :value="type.value"
                                       :label="type.value == 'all' ? $t('All types') : type.label"/>
                        </el-select>
                        <el-select class="snip_ac_item fsnip_status_select" :aria-label="$t('Filter by status')"
                                   :empty-values="[null, undefined]" :model-value="selectedStatus" @change="changeStatus">
                            <el-option v-for="status in statusOptions" :key="status.value" :label="status.label"
                                       :value="status.value"/>
                        </el-select>
                        <el-select class="snip_ac_item" :aria-label="$t('Filter by tag')"
                                   clearable :placeholder="$t('All tags')"
                                   filterable v-model="selectedTag" @change="changeTag">
                            <el-option v-for="tag in tags" :key="tag" :label="tag" :value="tag"></el-option>
                        </el-select>
                        <el-select class="snip_ac_item fsnip_sort_select" :aria-label="$t('Sort By')"
                                   :model-value="sortValue" @change="changeSorting">
                            <el-option v-for="option in sortOptions" :key="option.value" :label="option.label"
                                       :value="option.value"/>
                        </el-select>
                        <el-radio-group class="fsnip_view_switch" @change="$storeLocalData('view_type', viewType)"
                                        v-model="viewType" :aria-label="$t('List layout')">
                            <el-radio-button value="grouped">{{ $t('Grouped') }}</el-radio-button>
                            <el-radio-button value="table">{{ $t('Table') }}</el-radio-button>
                        </el-radio-group>
                    </div>
                </div>

                <div v-if="!loading">
                    <!--
                        A paused snippet is one that broke, so a filter that leaves it out
                        says so instead of hiding it quietly.
                    -->
                    <p v-if="hiddenPausedCount" class="fsnip_hidden_note" role="status">
                        <!-- translators: %s: number of snippets -->
                        {{ $_n('%s paused snippet is hidden by the status filter.', '%s paused snippets are hidden by the status filter.', hiddenPausedCount) }}
                        <button type="button" class="fsnip_text_button" @click="changeStatus('paused')">{{ $t('Show paused') }}</button>
                    </p>

                    <div v-if="viewType == 'table' && snippets.length" class="fsnip_table_wrap">
                    <el-table :data="snippets" :row-class-name="tableRowClassName" class="fsnip_table">
                        <!--
                            The first column carries the card's 20px inset, so it needs the
                            room for that and the switch. Narrower than this and the cell
                            draws an ellipsis beside every switch.
                        -->
                        <el-table-column width="80" class-name="fsnip_col_status" :label="$_x('Active', 'Snippet status')">
                            <template #default="scope">
                                <!--
                                    The switch names its snippet. Otherwise this is a column
                                    of controls all called "switch".
                                -->
                                <el-switch v-if="!scope.row.error" v-model="scope.row.status" active-value="published"
                                           inactive-value="draft" :disabled="!canEdit"
                                           :aria-label="/* translators: %s: snippet name */ $t('Activate %s', scope.row.name)"
                                           @change="updateSnippetStatus(scope.row)"></el-switch>
                            </template>
                        </el-table-column>

                        <el-table-column min-width="280" :label="$t('Snippet')">
                            <template #default="scope">
                                <div class="fsnip_row_head">
                                    <!-- The title attribute is what a truncated name is read with. -->
                                    <router-link class="fsnip_row_title" :title="scope.row.name"
                                                 :to="{ name: 'edit_snippet', params: { snippet_name: scope.row.file_name } }">
                                        {{ scope.row.name }}
                                    </router-link>
                                    <span v-if="scope.row.error" class="fsnip_tag is_error">{{ $_x('Paused', 'Snippet status') }}</span>
                                </div>
                                <span v-if="scope.row.error" class="fsnip_row_sub fsnip_error_text" :title="scope.row.error">{{ scope.row.error }}</span>
                                <span v-else class="fsnip_row_sub" :title="scope.row.description">{{ scope.row.description }}</span>
                            </template>
                        </el-table-column>

                        <el-table-column :label="$t('Type')" width="120">
                            <template #default="scope">
                                <span v-if="scope.row.type" class="fsn_label" :class="'fsn_'+scope.row.type.toLowerCase()">
                                    {{ getLangLabelName(scope.row.type) }}
                                </span>
                            </template>
                        </el-table-column>

                        <el-table-column :label="$t('Runs at')" width="210">
                            <template #default="scope">
                                <span class="fsnip_row_main">{{ getRunAtName(scope.row) }}</span>
                                <div class="fsnip_row_notes">
                                    <button v-if="scope.row.run_at == 'shortcode'" type="button" class="fsnip_text_button"
                                            :aria-label="/* translators: %s: snippet name */ $t('Copy the shortcode for %s', scope.row.name)"
                                            @click="copyShortcode(scope.row.file_name)">{{ $t('Copy shortcode') }}</button>
                                    <!-- translators: %s: number of condition rules -->
                                    <span v-if="conditionCount(scope.row)">{{ $_n('With %s condition', 'With %s conditions', conditionCount(scope.row)) }}</span>
                                    <!-- Ten is what every snippet starts with, so only a changed one is worth a word. -->
                                    <span v-if="scope.row.priority != 10"><!-- translators: %s: the snippet's priority number -->{{ $t('Priority %s', scope.row.priority) }}</span>
                                </div>
                            </template>
                        </el-table-column>

                        <el-table-column :label="$t('Group and tags')" width="180">
                            <template #default="scope">
                                <span class="fsnip_row_main" :title="scope.row.group">{{ scope.row.group || $t('No group') }}</span>
                                <span class="fsnip_row_sub" :title="tagList(scope.row).join(', ')">{{ tagList(scope.row).join(', ') }}</span>
                            </template>
                        </el-table-column>

                        <el-table-column :label="$t('Updated')" width="120">
                            <template #default="scope">
                                <span class="fsnip_row_when">{{ relativeTimeFromUtc(scope.row.updated_at) }}</span>
                            </template>
                        </el-table-column>

                        <el-table-column width="92" class-name="fsnip_col_actions">
                            <template #header><span class="fsnip_sr_only">{{ $t('Actions') }}</span></template>
                            <template #default="scope">
                                <snippet-row-actions :snippet="scope.row" @remove="confirmDeleteSnippet(scope.row)"/>
                            </template>
                        </el-table-column>
                    </el-table>
                    </div>
                    <div v-else-if="snippets.length" class="groups_snippets">
                        <div v-for="(group, groupIndex) in groupedSnippets" :key="group.key" class="fsnip_group">
                            <!--
                                A button inside the heading, so a collapsed group can be
                                opened from the keyboard. aria-expanded says which it is.
                            -->
                            <h2 class="group_name">
                                <button type="button" @click="toggleGroupView(group.key)"
                                        :aria-expanded="groupCollapsed[group.key] ? 'false' : 'true'"
                                        :aria-controls="'fsnip_group_' + groupIndex">
                                    <el-icon aria-hidden="true">
                                        <FolderOpened v-if="!groupCollapsed[group.key]"/>
                                        <FolderClosed v-else/>
                                    </el-icon>
                                    <span>{{ group.label }}</span>
                                    <span class="fsnip_count">{{ group.snippets.length }}</span>
                                </button>
                            </h2>
                            <ul v-show="!groupCollapsed[group.key]" class="group_files" :id="'fsnip_group_' + groupIndex">
                                <li v-for="snippet in group.snippets" :class="tableRowClassName({row: snippet})"
                                    :key="snippet.file_name" class="group_file">
                                    <!-- A link, so it can be tabbed to and opened in a new tab. -->
                                    <router-link
                                        :to="{ name: 'edit_snippet', params: { snippet_name: snippet.file_name } }"
                                        class="group_file_name">
                                        <span class="fsnip_file_title">
                                            <el-icon aria-hidden="true"><Document/></el-icon>
                                            <span>{{ snippet.name }}</span>
                                        </span>
                                        <span class="fsnip_file_facts">
                                            <span class="fsn_label" :class="'fsn_'+snippet.type.toLowerCase()">{{ getLangLabelName(snippet.type) }}</span>
                                            <template v-if="snippet.error">
                                                <span class="fsnip_tag is_error">{{ $_x('Paused', 'Snippet status') }}</span>
                                                <span class="fsnip_file_error fsnip_error_text" :title="snippet.error">{{ snippet.error }}</span>
                                            </template>
                                            <template v-else>
                                                <span class="fsn_label">{{ getRunAtName(snippet) }}</span>
                                                <!-- translators: %s: number of condition rules -->
                                                <span v-if="conditionCount(snippet)">{{ $_n('%s condition', '%s conditions', conditionCount(snippet)) }}</span>
                                                <span v-if="snippet.status != 'published'" class="fsnip_file_state">{{ $_x('Inactive', 'Snippet status') }}</span>
                                            </template>
                                        </span>
                                    </router-link>
                                    <div class="group_file_meta">
                                        <span class="fsnip_row_when" :title="$t('Updated')">{{ relativeTimeFromUtc(snippet.updated_at) }}</span>
                                        <snippet-row-actions :snippet="snippet" @remove="confirmDeleteSnippet(snippet)"/>
                                        <el-switch v-if="!snippet.error" :disabled="!canEdit" v-model="snippet.status"
                                                   active-value="published" inactive-value="draft"
                                                   :aria-label="/* translators: %s: snippet name */ $t('Activate %s', snippet.name)"
                                                   @change="updateSnippetStatus(snippet)"></el-switch>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div v-else class="fsnip_empty">
                        <p>{{$t('Sorry, no snippets found based on your filter.')}}</p>
                        <div class="fsnip_empty_actions">
                            <el-button @click="resetFilters()">{{ $t('Reset Filters') }}</el-button>
                        </div>
                    </div>
                    <div class="fql_pagi">
                        <el-pagination @current-change="changePage"
                                       :hide-on-single-page="true"
                                       :current-page="paginate.page"
                                       :page-size="paginate.per_page"
                                       background layout="total, prev, pager, next"
                                       :total="paginate.total"
                        />
                    </div>
                </div>
                <div v-else class="box_body">
                    <el-skeleton :rows="10" animated animation="wave"/>
                </div>
            </div>
        </div>

        <el-drawer
            v-model="showImportExport"
            :title="$t('Import / Export Snippets')"
            direction="rtl"
            size="70%"
            :append-to-body="true"
            @closed="getSnippets"
        >
            <import-export-choice v-if="showImportExport" :snippets="snippets" />
        </el-drawer>

    </div>
</template>

<script type="text/babel">
import {Search, FolderOpened, Folder, Document} from '@element-plus/icons-vue';
import {markRaw} from 'vue';
import each from 'lodash/each';
import Fuse from 'fuse.js'
import ImportExportChoice from "./ExportImport/ImportExportChoice.vue";
import SnippetRowActions from './_SnippetRowActions.vue';

export default {
    name: 'Dashboard',
    data() {
        return {
            rawSnippets: [],
            pausedSnippets: [],
            SearchIcon: markRaw(Search),
            paginate: {
                page: 1,
                per_page: 200,
                total: 0
            },
            sorting: {
                sortType: 'DESC',
                sortBy: 'created_at'
            },
            search: '',
            loading: false,
            selectedLang: 'all',
            loadingFirst: true,
            tags: [],
            selectedTag: '',
            viewType: 'grouped',
            selectedStatus: '',
            typeCounts: null,
            groupCollapsed: {},
            showImportExport: false,
            loadedDone: false
        }
    },
    components: {
        FolderOpened: markRaw(FolderOpened),
        Document: markRaw(Document),
        FolderClosed: markRaw(Folder),
        ImportExportChoice,
        SnippetRowActions
    },
    methods: {
        changePage(page) {
            this.paginate.page = page;
            this.getSnippets();
        },
        toggleGroupView(groupName) {
            if (this.groupCollapsed[groupName]) {
                delete this.groupCollapsed[groupName];
            } else {
                this.groupCollapsed[groupName] = true;
            }
            this.$storeLocalData('group_collapsed', this.groupCollapsed);
        },
        changeSorting(value) {
            const [sortBy, sortType] = value.split(':');
            this.sorting = {sortBy, sortType};
            this.$storeLocalData('snippet_sorting', this.sorting);
            this.getSnippets();
        },
        changeStatus(status) {
            this.selectedStatus = status;
            this.$storeLocalData('snippet_status', status);
            this.Storage.remove('hide_inactive');
            this.paginate.page = 1;
            this.getSnippets();
        },
        changeTag() {
            this.paginate.page = 1;
            this.getSnippets();
        },
        resetFilters() {
            this.search = '';
            this.selectedTag = '';
            this.changeStatus('');
            this.changeLang('all');
        },
        changeLang(lang) {
            if (this.selectedLang == lang) {
                return;
            }
            this.selectedLang = lang;
            this.paginate.page = 1;
            this.getSnippets();
        },
        syncIndex(initialLoad) {
            // Heals an index that has drifted from the files on disk — an FTP edit, a
            // deploy, a migration, a deleted index.php. Fired once per app boot and
            // deliberately not awaited, so the list still renders from the existing
            // index straight away.
            this.$post('snippets/sync-index')
                .then(response => {
                    if (!response.changed) {
                        return;
                    }

                    // Wait for the first load to settle before re-fetching, otherwise its
                    // pre-rebuild response could land last and put the stale list back.
                    return Promise.resolve(initialLoad).then(() => this.getSnippets());
                })
                .catch(() => {
                    // A failed self-heal is not worth an error in the UI: the list rendered
                    // from the existing index is still perfectly usable.
                });
        },
        getSnippets() {
            // The filters can change again while this is in flight; only the last request counts.
            const request = this.lastRequest = Symbol('snippets');

            this.loading = true;
            return this.$get('snippets', {
                per_page: this.paginate.per_page,
                page: this.paginate.page,
                type: this.selectedLang,
                status: this.selectedStatus,
                tag: this.selectedTag || '',
                sort_by: this.sorting.sortBy,
                sort_order: this.sorting.sortType
            })
                .then(response => {
                    if (request !== this.lastRequest) {
                        return;
                    }

                    const lastPage = response.snippets.last_page || 1;
                    if (this.paginate.page > lastPage) {
                        this.paginate.page = lastPage;
                        return this.getSnippets();
                    }

                    this.pausedSnippets = response.paused || [];

                    // The paused ones arrive whole, so that list needs no pages.
                    const showsPaused = this.selectedStatus == 'paused';
                    this.rawSnippets = showsPaused ? this.pausedSnippets : response.snippets.data || [];
                    this.paginate.total = showsPaused ? 0 : response.snippets.total || 0;

                    this.typeCounts = response.type_counts || null;

                    if (response.tags) {
                        this.tags = response.tags;
                        this.appVars.tags = response.tags;
                    }

                    if (response.groups) {
                        this.appVars.groups = response.groups;
                    }
                })
                .catch((errors) => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    if (request !== this.lastRequest) {
                        return;
                    }

                    this.loading = false;
                    this.loadingFirst = false;
                });
        },
        tableRowClassName({row}) {
            if (row.error) {
                return 'fsnip_status_error';
            }
            return 'fsnip_status_' + row.status;
        },
        tagList(snippet) {
            return (snippet.tags || '').split(',')
                .map(tag => tag.trim())
                .filter(tag => tag);
        },
        conditionCount(snippet) {
            const condition = snippet.condition;

            if (!condition || condition.status != 'yes' || !Array.isArray(condition.items)) {
                return 0;
            }

            return condition.items.reduce((total, group) => total + (Array.isArray(group) ? group.length : 0), 0);
        },
        filterByTagAndSearch(snippets) {
            if (this.selectedTag) {
                snippets = snippets.filter(snippet => this.tagList(snippet).includes(this.selectedTag));
            }

            if (!this.search) {
                return snippets;
            }

            const found = new Set(new Fuse(snippets, {
                keys: ['name', 'description', 'tags']
            }).search(this.search).map(match => match.item));

            // Fuse ranks by how well a snippet matches; the list stays in the order chosen in Sort By.
            return snippets.filter(snippet => found.has(snippet));
        },
        hasStatus(snippet, status) {
            if (snippet.error) {
                return status == 'paused';
            }

            return status == (snippet.status == 'published' ? 'active' : 'inactive');
        },
        createSnippet() {
            this.$router.push({name: 'create_snippet'});
        },
        updateSnippetStatus(snippet) {
            this.$post('snippets/update_status', {
                fluent_saving_snippet_name: snippet.file_name,
                status: snippet.status
            })
                .then(response => {
                    this.$notify.success(response.message);

                    // The snippet has left the filter, so one from the next page moves up.
                    if (this.selectedStatus && this.paginate.total > this.paginate.per_page) {
                        this.getSnippets();
                    }
                })
                .catch((errors) => {
                    this.$handleError(errors);
                    this.getSnippets();
                });
        },
        confirmDeleteSnippet(snippet) {
            this.$post('snippets/delete_snippet', {
                fluent_saving_snippet_name: snippet.file_name
            })
                .then(response => {
                    this.$notify.success(response.message);
                })
                .catch((errors) => {
                    this.$handleError(errors);
                })
                .finally(() => {
                    this.loading = true;
                    setTimeout(() => {
                        this.getSnippets();
                    }, 2000);
                });
        },
        getRunAtName(snippet) {
            const type = this.appVars.snippet_types[snippet.type];
            const location = type && type.running_locations[snippet.run_at];

            return location ? location.label : snippet.run_at;
        }
    },
    computed: {
        typeTabs() {
            const counts = this.typeCounts;
            const tabs = Object.keys(this.appVars.snippet_types).map(type => ({
                value: type,
                label: this.appVars.snippet_types[type].label,
                tag: this.appVars.snippet_types[type].inline_tag,
                count: counts ? (counts[type] || 0) : null
            }));

            return [{
                value: 'all',
                label: this.$t('All'),
                count: counts ? Object.values(counts).reduce((total, count) => total + count, 0) : null
            }, ...tabs];
        },
        statusOptions() {
            return [
                {value: '', label: this.$t('Any status')},
                {value: 'active', label: this.$_x('Active', 'Snippet status')},
                {value: 'inactive', label: this.$_x('Inactive', 'Snippet status')},
                {value: 'paused', label: this.$_x('Paused', 'Snippet status')}
            ];
        },
        sortOptions() {
            return [
                {value: 'created_at:DESC', label: this.$t('Newest first')},
                {value: 'created_at:ASC', label: this.$t('Oldest first')},
                {value: 'updated_at:DESC', label: this.$t('Recently updated')},
                {value: 'updated_at:ASC', label: this.$t('Least recently updated')},
                {value: 'name:ASC', label: this.$t('Name, A to Z')},
                {value: 'name:DESC', label: this.$t('Name, Z to A')},
                {value: 'priority:ASC', label: this.$t('Priority, low to high')},
                {value: 'priority:DESC', label: this.$t('Priority, high to low')}
            ];
        },
        sortValue() {
            return this.sorting.sortBy + ':' + this.sorting.sortType;
        },
        // Groups run A to Z. Inside a group the snippets keep the order the list is sorted in.
        groupedSnippets() {
            const groups = {};

            each(this.snippets, (snippet) => {
                const label = snippet.group || '';

                if (!groups[label]) {
                    groups[label] = {key: 'group:' + label, label: label, snippets: []};
                }

                groups[label].snippets.push(snippet);
            });

            const ungrouped = groups[''];
            delete groups[''];

            const sorted = Object.values(groups).sort((a, b) => a.label.localeCompare(b.label));

            if (ungrouped) {
                sorted.push({...ungrouped, label: this.$t('No group')});
            }

            return sorted;
        },
        hiddenPausedCount() {
            if (!this.selectedStatus || this.selectedStatus == 'paused') {
                return 0;
            }

            return this.filterByTagAndSearch(this.pausedSnippets).length;
        },
        is_empty() {
            // type_counts covers every snippet whatever the filters are, so a filter that
            // matches nothing is not mistaken for a fresh install.
            return !Object.values(this.typeCounts || {}).some(count => count);
        },
        snippets() {
            // The server has already applied the status and the tag. The status is checked
            // again here, so a snippet switched on or off from the list leaves a filter it
            // no longer matches.
            return this.filterByTagAndSearch(this.selectedStatus
                ? this.rawSnippets.filter(snippet => this.hasStatus(snippet, this.selectedStatus))
                : this.rawSnippets);
        }
    },
    created() {
        this.viewType = this.$getLocalData('view_type', 'grouped');

        const sorting = this.$getLocalData('snippet_sorting', this.sorting);
        if (this.sortOptions.some(option => option.value == sorting.sortBy + ':' + sorting.sortType)) {
            this.sorting = sorting;
        }

        // The status filter took over from a Hide Inactives switch, which is still what a
        // returning browser has stored.
        this.selectedStatus = this.$getLocalData(
            'snippet_status',
            this.$getLocalData('hide_inactive', 'no') == 'yes' ? 'active' : ''
        );
        this.groupCollapsed = this.$getLocalData('group_collapsed', {});

        this.loadedDone = true;

        this.syncIndex(this.getSnippets());
        this.tags = this.appVars.tags;
    }
}
</script>
