<template>
    <div class="fsnip_row_actions">
        <button type="button" class="fsnip_row_action" :title="$t('Download')"
                :aria-label="/* translators: %s: snippet name */ $t('Download %s', snippet.name)"
                @click="exportSnippets([snippet.file_name])">
            <el-icon aria-hidden="true"><Download/></el-icon>
        </button>
        <el-popconfirm v-if="canEdit" width="220" @confirm="$emit('remove')" :title="$t('Delete this snippet?')">
            <template #reference>
                <button type="button" class="fsnip_row_action is_danger" :title="$t('Delete')"
                        :aria-label="/* translators: %s: snippet name */ $t('Delete %s', snippet.name)">
                    <el-icon aria-hidden="true"><Delete/></el-icon>
                </button>
            </template>
        </el-popconfirm>
    </div>
</template>

<script type="text/babel">
import {Delete, Download} from '@element-plus/icons-vue';
import {markRaw} from 'vue';

export default {
    name: 'SnippetRowActions',
    props: ['snippet'],
    emits: ['remove'],
    components: {
        Delete: markRaw(Delete),
        Download: markRaw(Download)
    }
}
</script>
