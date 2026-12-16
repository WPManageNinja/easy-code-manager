<template>
    <el-select ref="select" class="fsnip_plain_select" @change="$emit('update:modelValue', selected)" v-model="selected"
               clearable allow-create filterable :aria-label="label" :placeholder="$t('None')">
        <el-option
            v-for="item in options"
            :key="item"
            :label="item"
            :value="item">
        </el-option>
        <template #footer>
            <create-option :label="create_label" @create="addItem"/>
        </template>
    </el-select>
</template>

<script type="text/babel">
import CreateOption from './_CreateOption.vue';

export default {
    name: 'SelectPlus',
    components: {
        CreateOption
    },
    props: ['options', 'modelValue', 'label', 'create_label'],
    emits: ['update:modelValue'],
    data() {
        return {
            selected: this.modelValue
        }
    },
    methods: {
        addItem(name) {
            if (!this.options.includes(name)) {
                this.options.push(name);
            }

            this.selected = name;
            this.$emit('update:modelValue', name);
            this.$refs.select.blur();
        }
    }
}
</script>
