<template>
    <div class="fsnip_setting" :class="{is_stacked: stacked}">
        <div class="fsnip_setting_text">
            <strong>{{ title }}</strong>
            <p>{{ description }}</p>
            <slot name="note"></slot>
        </div>
        <div class="fsnip_setting_control">
            <slot></slot>
        </div>
    </div>
</template>

<script type="text/babel">
export default {
    name: 'SettingRow',
    props: {
        title: String,
        description: String,
        stacked: Boolean
    }
}
</script>
