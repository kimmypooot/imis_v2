<script setup>
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import AnnouncementInline from './AnnouncementInline.vue';

/**
 * One block of a parsed announcement body (Utils/announcementMarkup.js).
 * A callout renders its own blocks through this same component.
 */
defineOptions({ name: 'AnnouncementBlock' });

defineProps({
    block: { type: Object, required: true },
});

const calloutTones = {
    info: 'border-info-border bg-info-bg/60',
    warning: 'border-warning-border bg-warning-bg/60',
    danger: 'border-danger-border bg-danger-bg/60',
    success: 'border-success-border bg-success-bg/60',
};

const calloutIconTones = {
    info: 'bg-info-bg text-info-fg ring-info-border',
    warning: 'bg-warning-bg text-warning-fg ring-warning-border',
    danger: 'bg-danger-bg text-danger-fg ring-danger-border',
    success: 'bg-success-bg text-success-fg ring-success-border',
};

const labelTones = {
    info: 'text-info-fg',
    warning: 'text-warning-fg',
    danger: 'text-danger-fg',
    success: 'text-success-fg',
};
</script>

<template>
    <component
        :is="block.level === 3 ? 'h4' : 'h3'"
        v-if="block.kind === 'heading'"
        :id="block.id"
        class="scroll-mt-24 text-balance font-semibold text-text"
        :class="block.level === 3 ? 'pt-2 text-base' : 'pt-4 text-lg first:pt-0'"
    >
        <AnnouncementInline :tokens="block.tokens" />
    </component>

    <hr v-else-if="block.kind === 'hr'" class="my-2 border-border" />

    <div
        v-else-if="block.kind === 'callout'"
        class="flex gap-3 rounded-lg border px-4 py-3 print:break-inside-avoid"
        :class="calloutTones[block.tone]"
        role="note"
    >
        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full ring-1 ring-inset" :class="calloutIconTones[block.tone]" aria-hidden="true">
            <Icon :name="block.icon" size="sm" />
        </span>
        <div class="min-w-0 flex-1 space-y-2">
            <p class="text-xs font-semibold tracking-wide uppercase" :class="labelTones[block.tone]">{{ block.label }}</p>
            <AnnouncementBlock v-for="(inner, index) in block.blocks" :key="index" :block="inner" />
        </div>
    </div>

    <figure v-else-if="block.kind === 'quote'" class="flex gap-3 rounded-lg border border-border bg-surface-muted/60 px-4 py-3">
        <span class="-mt-1 font-serif text-3xl leading-none text-text-muted select-none" aria-hidden="true">&ldquo;</span>
        <blockquote class="min-w-0 flex-1 whitespace-pre-line break-words italic text-text">
            <AnnouncementInline :tokens="block.tokens" />
        </blockquote>
    </figure>

    <component
        :is="block.kind"
        v-else-if="block.kind === 'ul' || block.kind === 'ol'"
        class="space-y-1.5 pl-5 marker:text-text-muted"
        :class="block.kind === 'ul' ? 'list-disc' : 'list-decimal marker:font-medium'"
    >
        <li v-for="(item, index) in block.items" :key="index" class="break-words pl-1">
            <AnnouncementInline :tokens="item" />
        </li>
    </component>

    <p v-else class="whitespace-pre-line break-words">
        <AnnouncementInline :tokens="block.tokens" />
    </p>
</template>
