<script setup>
import Card from '@cscro8/ui/Components/UI/Card.vue';
import { formatDateTime, timeAgo } from '../../Utils/datetime';

/**
 * "Recent changes" beside a settings form (System Settings, HR Settings):
 * the latest saves from the audit log, old value struck through, then the
 * new one, by whom and when.
 */
defineProps({
    // [{ id, setting, group, from, to, by, at }], newest first.
    history: { type: Array, default: () => [] },
    // Name each change's group (System Settings, where there are several).
    showGroup: { type: Boolean, default: false },
});

// Booleans and empty values read as words, long text is shortened.
const shown = (value) => {
    if (value === null || value === '' || value === undefined) return 'Not set';
    if (value === true || value === '1') return 'On';
    if (value === false || value === '0') return 'Off';
    const text = String(value);
    return text.length > 40 ? `${text.slice(0, 40)}…` : text;
};
</script>

<template>
    <Card title="Recent changes" icon="clock">
        <ol v-if="history.length" class="divide-y divide-border text-sm">
            <li v-for="change in history" :key="change.id" class="py-2.5 first:pt-0 last:pb-0">
                <p class="font-medium text-text">
                    {{ change.setting }}
                    <span v-if="showGroup && change.group" class="font-normal text-text-muted"> · {{ change.group }}</span>
                </p>
                <p class="break-words text-xs text-text-muted">
                    <span class="line-through">{{ shown(change.from) }}</span>
                    <span aria-hidden="true"> → </span><span class="sr-only"> changed to </span>
                    <span class="font-medium text-text">{{ shown(change.to) }}</span>
                </p>
                <p class="text-xs text-text-muted">
                    {{ change.by ?? 'System' }} ·
                    <time :datetime="change.at" :title="formatDateTime(change.at)">{{ timeAgo(change.at) }}</time>
                </p>
            </li>
        </ol>
        <p v-else class="text-sm text-text-muted">No changes yet. Each save is listed here with who made it.</p>
    </Card>
</template>
