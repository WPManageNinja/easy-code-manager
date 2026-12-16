<template>
    <el-select class="fsnip_plain_select" allow-create @change="updated()" :multiple="true" filterable clearable
               :aria-label="$t('Snippet tags')" :placeholder="$t('None')" v-model="dynamicTags">
        <el-option v-for="tag in appVars.tags" :key="tag" :label="tag" :value="tag"></el-option>
        <template #footer>
            <create-option :label="$t('Create new tag')" @create="addTag"/>
        </template>
    </el-select>
</template>

<script type="text/babel">
import CreateOption from './_CreateOption.vue';

export default {
    name: 'TagCreator',
    components: {
        CreateOption
    },
    props: ['modelValue'],
    emits: ['update:modelValue'],
    data() {
        return {
            dynamicTags: []
        }
    },
    methods: {
        addTag(tag) {
            if (!this.appVars.tags.includes(tag)) {
                this.appVars.tags.push(tag);
            }

            if (!this.dynamicTags.includes(tag)) {
                this.dynamicTags.push(tag);
                this.updated();
            }
        },
        updated() {
            this.$emit('update:modelValue', this.dynamicTags.join(','));
        }
    },
    mounted() {
        if(this.modelValue) {
            this.dynamicTags = this.modelValue.split(',').map(tag => tag.trim()).filter(tag => tag);
        }
    }
}
</script>
