<script setup>
import { computed } from 'vue';
import AnnouncementBlock from './AnnouncementBlock.vue';
import { parseAnnouncement } from '../../Utils/announcementMarkup';

/**
 * The one place announcement bodies are rendered (portal detail page, admin
 * preview and the editor's Preview tab). Bodies are plain text with a small
 * formatting language — headings, bold/italic, links, lists, quotes,
 * callouts and dividers — parsed in Utils/announcementMarkup.js. Everything
 * is rendered with `{{ }}` interpolation so Vue escapes it. Never switch
 * this to `v-html` — that would turn any stored markup into stored XSS for
 * every portal user.
 */
const props = defineProps({
    body: {
        type: String,
        required: true,
    },
});

const blocks = computed(() => parseAnnouncement(props.body).blocks);
</script>

<template>
    <div class="space-y-4 text-[0.95rem] leading-7 text-text">
        <AnnouncementBlock v-for="(block, index) in blocks" :key="index" :block="block" />
    </div>
</template>
