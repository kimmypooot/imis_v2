<script setup>
/**
 * Inline tokens from Utils/announcementMarkup.js: text, bold/italic, links.
 * Text is interpolated, never `v-html`; hrefs are only http(s) or mailto.
 */
defineProps({
    tokens: { type: Array, required: true },
});

const tag = (token) => (token.bold ? 'strong' : token.italic ? 'em' : null);
const external = (token) => !token.href.startsWith('mailto:');
</script>

<template>
    <span>
        <template v-for="(token, index) in tokens" :key="index">
            <a
                v-if="token.href"
                :href="token.href"
                :target="external(token) ? '_blank' : undefined"
                :rel="external(token) ? 'noopener noreferrer' : undefined"
                class="break-words font-medium text-link underline decoration-link/30 underline-offset-2 hover:decoration-link"
                :class="{ 'font-semibold': token.bold, italic: token.italic }"
            >{{ token.text }}<span v-if="external(token)" class="sr-only"> (opens in a new tab)</span></a>
            <component :is="tag(token)" v-else-if="tag(token)" :class="{ 'font-semibold text-text': token.bold, italic: token.italic }">{{ token.text }}</component>
            <template v-else>{{ token.text }}</template>
        </template>
    </span>
</template>
