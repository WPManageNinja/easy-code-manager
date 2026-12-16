<template>
    <section class="fsnip_card">
        <div class="fsnip_card_head">
            <h2>{{ title }}</h2>
            <p v-if="description">{{ description }}</p>
        </div>
        <slot></slot>
    </section>
</template>

<script type="text/babel">
export default {
    name: 'SettingsCard',
    props: ['title', 'description']
}
</script>
