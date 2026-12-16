<template>
    <!--
        Where the snippet runs.

        This was a <div> that opened a panel of <div>s, with click handlers on both. Nothing
        in it could be reached with a keyboard, nothing announced itself as a control, and
        nothing said which option was chosen except a coloured border - so choosing where a
        snippet runs, which is the second most important decision on this screen, could not
        be done at all without a mouse.

        It is now a disclosure button over a group of real radio inputs. The inputs are
        visually hidden rather than replaced, which is what buys arrow-key navigation,
        grouping, the checked state and the label association for free instead of
        reimplementing four ARIA patterns by hand.
    -->
    <section v-if="runTypeOptions" class="fsnin_run_wrap" aria-labelledby="fsnip_run_at_heading">
        <h2 id="fsnip_run_at_heading" class="fsnip_section_title">
            <svg viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M9.2 1 3 9h4.2L6.6 15 13 6.8H8.7z"/></svg>
            {{$t('Where to Run?')}}
        </h2>
        <button type="button" @click="showSelector = !showSelector"
                class="run_selected" :class="{run_box_error: !selectedOption}"
                :aria-expanded="showSelector ? 'true' : 'false'"
                aria-controls="fsnip_run_at_options"
                :aria-describedby="selectedOption ? 'fsnip_run_at_desc' : null">
            <span class="fsnip_sr_only">{{ $t('Where to Run?') }}: </span>
            <span>{{ selectedOption ? selectedOption.label : $t('Select Snippet Run Location') }}</span>
        </button>
        <p v-if="selectedOption && !showSelector" id="fsnip_run_at_desc" class="fsnip_run_desc">
            {{ selectedOption.description }}
        </p>

        <div v-show="showSelector" id="fsnip_run_at_options" class="run_selector_options"
             role="radiogroup" aria-labelledby="fsnip_run_at_heading">
            <label v-for="(runType, runLabel) in runTypeOptions" :key="runLabel"
                   :class="{selector_option_selected: runLabel == snippet.meta.run_at}" class="selector_option">
                <input type="radio" class="fsnip_sr_only" name="fsnip_run_at" :value="runLabel"
                       :checked="runLabel == snippet.meta.run_at"
                       @change="selectRunAt(runLabel)"/>
                <span class="option_label">
                    {{ runType.label }}
                </span>
                <span class="option_desc">{{ runType.description }}</span>
            </label>
        </div>

        <template v-if="snippet.meta.run_at == 'shortcode'">
            <p v-if="is_new" class="fsnip_run_desc">{{$t('You can view the shortcode after you save this snippet')}}</p>
            <div v-else class="snip_shortcode">
                <p class="fsnip_run_desc">{{$t('Use this shortcode to show whatever the snippet returns or prints:')}}</p>
                <div class="snip_code">
                    <span>[fluent_snippet id="{{ getFileName(snippet.file_name) }}"]</span>
                    <!-- A button. As a bare <el-icon> there was no way to copy this without a mouse. -->
                    <button type="button" class="snip_copy" :aria-label="$t('Copy shortcode')" :title="$t('Copy shortcode')"
                            @click="copyShortcode(snippet.file_name)"><el-icon aria-hidden="true"><CopyDocument/></el-icon></button>
                </div>
            </div>
        </template>
    </section>
</template>

<script type="text/babel">
import {CopyDocument} from '@element-plus/icons-vue';
import {markRaw} from "vue";

export default {
    name: 'WhereRun',
    props: ['snippet', 'is_new'],
    components: {
        CopyDocument: markRaw(CopyDocument)
    },
    data() {
        return {
            showSelector: false
        }
    },
    computed: {
        runTypeOptions() {
            const type = this.snippet.meta.type;
            if(this.appVars.snippet_types[type]) {
                return this.appVars.snippet_types[type].running_locations;
            }
            return null;
        },
        selectedOption() {
            if (this.runTypeOptions) {
                return this.runTypeOptions[this.snippet.meta.run_at];
            }
            return null;
        }
    },
    methods: {
        /*
         * Picking an option no longer shuts the panel.
         *
         * A radio group is navigated with the arrow keys, and every arrow press fires a
         * change - so closing on change would collapse the panel on the first keystroke and
         * leave the user with whichever option they arrived at rather than the one they
         * were moving towards. The trigger closes it, which is what the trigger is for.
         */
        selectRunAt(runLabel) {
            this.snippet.meta.run_at = runLabel;
        },
        getFileName(file) {
            return file.replace('.php', '');
        }
    }
}
</script>
