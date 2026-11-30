<script setup>
import { computed, ref } from 'vue';
import { Link, useHttp } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';

/**
 * The dashboard's Tip card (DashboardTips on the server): one pointer at a
 * time to something in IMIS this person may not know about. "Next tip"
 * moves through the list; closing a tip hides it for good. The card is
 * gone once no tips are left.
 */
const props = defineProps({
    tips: { type: Array, required: true /** [{ key, title, body, href, action }] */ },
});

const http = useHttp({});
const closed = ref([]);
const index = ref(0);

const remaining = computed(() => props.tips.filter((tip) => !closed.value.includes(tip.key)));
const tip = computed(() => remaining.value[index.value % Math.max(remaining.value.length, 1)] ?? null);

const next = () => {
    index.value = (index.value + 1) % remaining.value.length;
};

const close = () => {
    const key = tip.value.key;
    closed.value.push(key);
    if (index.value >= remaining.value.length) index.value = 0;
    http.post(`/dashboard/tips/${key}/dismiss`);
};
</script>

<template>
    <section v-if="tip" aria-labelledby="tip-heading" class="rounded-lg border border-border bg-surface p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 id="tip-heading" class="flex items-center gap-2 text-base font-semibold text-text">
                <Icon name="lightBulb" size="sm" class="text-warning-fg" />Tip
                <span v-if="remaining.length > 1" class="text-xs font-normal text-text-muted">{{ index + 1 }} of {{ remaining.length }}</span>
            </h2>
            <button
                type="button"
                class="-m-1.5 rounded-md p-1.5 text-text-muted transition-colors hover:bg-surface-muted hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                :aria-label="`Don't show this tip again: ${tip.title}`"
                title="Don't show this tip again"
                @click="close"
            >
                <Icon name="close" size="sm" />
            </button>
        </div>

        <div aria-live="polite">
            <p class="mt-3 text-sm font-semibold text-text">{{ tip.title }}</p>
            <p class="mt-1 text-sm leading-snug text-text-muted">{{ tip.body }}</p>
        </div>

        <div class="mt-3 flex items-center justify-between gap-3">
            <Link
                v-if="tip.href"
                :href="tip.href"
                class="group inline-flex items-center gap-1 text-sm font-semibold text-link hover:text-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
            >
                {{ tip.action ?? 'Open' }}
                <Icon name="arrowRight" size="xs" class="transition-transform group-hover:translate-x-0.5" />
            </Link>
            <span v-else />
            <button
                v-if="remaining.length > 1"
                type="button"
                class="text-sm font-medium text-text-muted hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                @click="next"
            >
                Next tip
            </button>
        </div>
    </section>
</template>
