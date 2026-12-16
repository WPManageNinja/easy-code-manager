<template>
    <div class="fss_about_page">
        <div class="fss_columns">
            <div class="box fss_about">
                <div class="box_header">
                    <div class="box_head">
                        <h1>{{ $t('About') }}</h1>
                    </div>
                </div>
                <div class="box_body">
                    <!-- translators: %s: version number of the plugin -->
                    <p>{{ $t('FluentSnippets is a code snippets plugin that writes to files instead of your database. You are using version %s.', appVars.version) }}</p>
                    <p>{{ $t('It is free, and open source under the GPL. There is no pro version, no paid add-on and no upgrade prompt.') }}</p>
                    <ul class="fss_facts">
                        <li v-for="fact in facts" :key="fact.title"><strong>{{ fact.title }}</strong> {{ fact.body }}</li>
                    </ul>
                    <!-- translators: %s: names of the open source libraries the plugin uses -->
                    <p>{{ $t('Built with %s.', libraries) }}</p>
                    <p><a :href="links.github" target="_blank" rel="noopener">{{ $t('View source on GitHub') }}</a></p>
                </div>
            </div>

            <div>
                <team-plugins/>

                <div class="box">
                    <div class="box_header">
                        <div class="box_head">
                            <h2>{{ $t('Getting help') }}</h2>
                        </div>
                    </div>
                    <div class="box_body">
                        <ul class="fss_links">
                            <li v-for="link in help" :key="link.href">
                                <a :href="link.href" target="_blank" rel="noopener">{{ link.label }}</a>
                                <span>{{ link.note }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="box">
            <div class="box_header">
                <div class="box_head">
                    <h2>{{ $t('Contributors') }}</h2>
                </div>
            </div>
            <div class="box_body">
                <p>
                    {{ $t('FluentSnippets is built in the open by the people below.') }}
                    <a :href="links.github" target="_blank" rel="noopener">{{ $t('Pull requests are welcome.') }}</a>
                </p>
                <ul v-if="contributors.length" class="fss_contributors">
                    <li v-for="contributor in contributors" :key="contributor.id">
                        <a :href="contributor.html_url" target="_blank" rel="noopener">
                            <img :src="contributor.avatar_url" alt="" loading="lazy"/>
                            <span>{{ contributor.login }}</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>

<script type="text/babel">
import TeamPlugins from './_TeamPlugins.vue';

const REPO = 'https://github.com/WPManageNinja/easy-code-manager';

export default {
    name: 'AboutFluentSnippets',
    components: {
        TeamPlugins
    },
    data() {
        return {
            links: {
                github: REPO,
                issues: REPO + '/issues',
                docs: 'https://fluentsnippets.com/docs',
                review: 'https://wordpress.org/support/plugin/easy-code-manager/reviews/#new-post',
                support: 'https://wordpress.org/support/plugin/easy-code-manager/'
            },
            contributors: [],
            libraries: 'Vue 3, Vue Router, Element Plus, CodeMirror, Fuse.js, Day.js, Lodash'
        }
    },
    computed: {
        /*
         * Written as computed rather than as data so the strings go through $t on the
         * locale that is actually loaded, the same as every other string on this screen.
         */
        facts() {
            return [
                {
                    title: this.$t('Snippets are files.'),
                    body: this.$t('Each one is saved in wp-content/fluent-snippet-storage and loaded from there.')
                },
                {
                    title: this.$t('You can recover from a fatal error.'),
                    body: this.$t('The failing snippet is switched off, unless you turned that off in Settings. Safe Mode switches every snippet off at once.')
                },
                {
                    title: this.$t('It keeps running without the plugin.'),
                    body: this.$t('Standalone Mode loads your snippets from a must-use plugin.')
                }
            ];
        },
        help() {
            return [
                {
                    href: this.links.docs,
                    label: this.$t('Documentation'),
                    note: this.$t('how each feature works, with examples')
                },
                {
                    href: this.links.support,
                    label: this.$t('Support forum'),
                    note: this.$t('free support, answered in public')
                },
                {
                    href: this.links.issues,
                    label: this.$t('Report a bug'),
                    note: this.$t('on GitHub, where the fix will land')
                },
                {
                    href: this.links.review,
                    label: this.$t('Leave a review'),
                    note: this.$t('it is what keeps the plugin findable')
                }
            ];
        }
    },
    methods: {
        /*
         * GitHub's public API, called from the browser rather than proxied: it needs no
         * credentials, and a failure here should cost the page a row of avatars, nothing
         * more - so the catch is deliberately silent.
         */
        fetchContributors() {
            fetch('https://api.github.com/repos/WPManageNinja/easy-code-manager/contributors?per_page=100')
                .then(response => response.ok ? response.json() : [])
                .then(data => {
                    this.contributors = Array.isArray(data) ? data : [];
                })
                .catch(() => {
                });
        }
    },
    mounted() {
        this.fetchContributors();
    }
}
</script>
