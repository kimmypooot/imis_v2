<script setup>
import { computed } from 'vue';

/**
 * The one place announcement bodies are rendered (portal detail page and
 * admin preview). Bodies are plain text: each blank-line-separated block
 * becomes a paragraph, or a list when every line starts with "-", "*", "•"
 * or "1." / "1)". Web addresses become links. Everything is rendered with
 * `{{ }}` interpolation so Vue escapes it. Never switch this to `v-html` —
 * that would turn any stored markup into stored XSS for every portal user.
 */
const props = defineProps({
    body: {
        type: String,
        required: true,
    },
});

const bullet = /^\s*[-*•]\s+/;
const numbered = /^\s*\d+[.)]\s+/;
const url = /(https?:\/\/[^\s<>"]+[^\s<>".,;:!?)\]])/g;

// Splits text into plain and link segments; only http(s) addresses link.
const segments = (text) =>
    text
        .split(url)
        .filter(Boolean)
        .map((part) => (/^https?:\/\//.test(part) ? { text: part, href: part } : { text: part }));

const blocks = computed(() =>
    props.body
        .split(/\n\s*\n/)
        .map((block) => block.trim())
        .filter(Boolean)
        .map((block) => {
            const lines = block.split('\n').filter((line) => line.trim());
            for (const [kind, marker] of [['ul', bullet], ['ol', numbered]]) {
                if (lines.length > 1 && lines.every((line) => marker.test(line))) {
                    return { kind, items: lines.map((line) => segments(line.replace(marker, ''))) };
                }
            }
            return { kind: 'p', segments: segments(block) };
        }),
);
</script>

<template>
    <div class="space-y-4 text-[0.95rem] leading-7 text-text">
        <template v-for="(block, index) in blocks" :key="index">
            <component
                :is="block.kind"
                v-if="block.kind !== 'p'"
                class="space-y-1.5 pl-5 marker:text-text-muted"
                :class="block.kind === 'ul' ? 'list-disc' : 'list-decimal'"
            >
                <li v-for="(item, itemIndex) in block.items" :key="itemIndex" class="break-words pl-1">
                    <template v-for="(segment, segmentIndex) in item" :key="segmentIndex">
                        <a v-if="segment.href" :href="segment.href" target="_blank" rel="noopener noreferrer" class="break-all font-medium text-link underline-offset-2 hover:underline">{{ segment.text }}</a>
                        <template v-else>{{ segment.text }}</template>
                    </template>
                </li>
            </component>
            <p v-else class="whitespace-pre-line break-words">
                <template v-for="(segment, segmentIndex) in block.segments" :key="segmentIndex">
                    <a v-if="segment.href" :href="segment.href" target="_blank" rel="noopener noreferrer" class="break-all font-medium text-link underline-offset-2 hover:underline">{{ segment.text }}</a>
                    <template v-else>{{ segment.text }}</template>
                </template>
            </p>
        </template>
    </div>
</template>
