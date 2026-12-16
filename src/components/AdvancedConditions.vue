<template>
    <section v-if="condition" class="fsnip_conditions" aria-labelledby="fsnip_conditions_heading">
        <div class="fsnip_conditions_head">
            <div>
                <h2 id="fsnip_conditions_heading" class="fsnip_section_title">{{ $t('Conditional Logic') }}</h2>
                <p id="fsnip_conditions_help">
                    {{ isOn ? $t('The snippet runs when every rule in at least one group matches.') : $t('Turn this on to run the snippet only when your rules match.') }}
                </p>
            </div>
            <el-switch v-model="condition.status"
                       :aria-label="$t('Enable Conditional Logic')"
                       aria-describedby="fsnip_conditions_help"
                       active-value="yes" inactive-value="no"></el-switch>
        </div>

        <filter-container v-if="isOn" :filter-options="options" :advanced_filters="condition.items"/>
    </section>
</template>

<script type="text/babel">
import FilterContainer from '@/components/richFilters/FilterContainer.vue';

export default {
    name: 'AdvancedConditions',
    props: ['snippet'],
    components: {
        FilterContainer
    },
    data() {
        return {
            options: [],
            condition: null
        }
    },
    computed: {
        isOn() {
            return this.condition.status == 'yes';
        }
    },
    created() {
        let condition = this.snippet.meta.condition;
        if (!condition || !condition.status || !condition.items || condition.items.length == 0) {
            condition = {
                status: 'no',
                run_if: 'assertive',
                items: [[]]
            }
            this.snippet.meta.condition = condition;
        }
        this.condition = this.snippet.meta.condition;
        this.options = this.appVars.advanced_condition_options;
    }
}
</script>
