<template>
    <form class="fsnip_create_option" @submit.prevent="create()">
        <el-input size="small" v-model="name" :aria-label="label" :placeholder="label"/>
        <el-button size="small" native-type="submit" :disabled="!name.trim()">{{ $t('Add') }}</el-button>
    </form>
</template>

<script type="text/babel">
/* The "make a new one" row at the foot of the group and tag menus. */
export default {
    name: 'CreateOption',
    props: ['label'],
    emits: ['create'],
    data() {
        return {
            name: ''
        }
    },
    methods: {
        create() {
            const name = this.name.trim();

            if (name) {
                this.$emit('create', name);
                this.name = '';
            }
        }
    }
}
</script>
