<template>
    <div class="fc_rich_container">
        <template v-for="(rich_filter, filterIndex) in advanced_filters" :key="filterIndex">
            <div v-if="filterIndex > 0" class="fc_cond_or">{{ $t('or') }}</div>
            <rich-filters :filterOptions="filterOptions" :items="rich_filter"
                          :removable="advanced_filters.length > 1" @maybeRemove="maybeRemoveGroup(filterIndex)"/>
        </template>
        <button type="button" class="fsnip_text_button fc_cond_add" @click="addConditionGroup()">
            <span aria-hidden="true">+</span> {{ $t('Add another group') }}
        </button>
    </div>
</template>

<script type="text/babel">
import RichFilters from './RichFilters.vue';
import isArray from 'lodash/isArray';

export default {
    name: 'ConditionFilters',
    components: {
        RichFilters
    },
    props: {
        advanced_filters: {
            type: Array,
            default: function () {
                return [[]];
            }
        },
        filterOptions: {
            type: Array,
            default: function () {
                return [];
            }
        }
    },
    methods: {
        maybeRemoveGroup(index) {
            if (this.advanced_filters.length > 1) {
                this.advanced_filters.splice(index, 1);
            }
        },
        addConditionGroup() {
            this.advanced_filters.push([]);
        }
    },
    mounted() {
        if (!this.advanced_filters || !isArray(this.advanced_filters) || this.advanced_filters.length === 0) {
            this.advanced_filters = [[]];
        }
    }
}
</script>
