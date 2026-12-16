<template>
    <div class="fc_rich_filter">
        <template v-if="!working">
            <filter-item v-for="(item,itemKey) in items" :view_only="view_only" @removeItem="removeItem(itemKey)" :key="itemKey"
                         :filterLabels="filterLabels" :item="item"/>
        </template>

        <div v-if="!view_only" class="fc_filter_intro">
            <!-- v-model:visible, not :visible, so an outside click or a second press closes it. -->
            <el-popover v-model:visible="addVisible" trigger="click" placement="bottom-start" width="auto"
                        popper-class="fsnip_rule_picker">
                <el-cascader-panel @change="maybeSelected" :options="filterOptions" v-model="new_item"/>
                <template #reference>
                    <button type="button" class="fsnip_text_button">
                        <span aria-hidden="true">+</span> {{ $t('Add rule') }}
                    </button>
                </template>
            </el-popover>
            <button v-if="!items.length && removable" type="button" class="fsnip_remove" @click="$emit('maybeRemove')"
                    :aria-label="$t('Remove this condition group')" :title="$t('Remove this condition group')">
                <el-icon aria-hidden="true"><close-icon /></el-icon>
            </button>
        </div>
    </div>
</template>
<script type="text/babel">
import FilterItem from './FilterItem.vue';
import each from 'lodash/each';
import {Close} from '@element-plus/icons-vue'
import {markRaw} from "vue";

export default {
    name: 'RichFilters',
    components: {
        'close-icon': markRaw(Close),
        'filter-item': FilterItem
    },
    props: {
        items: {
            type: Array,
            default: () => []
        },
        removable: {
            type: Boolean,
            default: false
        },
        filterOptions: {
            type: Array,
            default() {
                return this.appVars.advanced_filter_options;
            }
        },
        view_only: {
            type: Boolean,
            default() {
                return false;
            }
        }
    },
    data() {
        return {
            addVisible: false,
            new_item: [],
            working: false
        }
    },
    computed: {
        filterLabels() {
            const options = {};
            each(this.filterOptions, (option) => {
                each(option.children, (item) => {
                    options[option.value + '-' + item.value] = {
                        provider: option.value,
                        ...item
                    }
                });
            });
            return options
        }
    },
    methods: {
        maybeSelected() {
            if (this.new_item.length == 2) {
                let operator = '';

                if (this.new_item[0] == 'subscriber' && this.new_item[1] != 'country') {
                    operator = 'contains';
                }

                this.items.push({
                    source: [...this.new_item],
                    operator: operator,
                    value: ''
                });
                this.addVisible = false;
                this.new_item = [];
            }
        },
        removeItem(index) {
            this.working = true;
            this.$nextTick(() => {
                this.items.splice(index, 1);
                if (!this.items.length) {
                    this.$emit('maybeRemove');
                }
                this.working = false;
            });
        }
    }
}
</script>
