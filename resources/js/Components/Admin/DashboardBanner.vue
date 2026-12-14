<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import OrbitCircles from '@cscro8/ui/Components/UI/OrbitCircles.vue';
import BannerWallpaper from '../BannerWallpaper.vue';
import { formatDateTime } from '../../Utils/datetime';

/**
 * The welcome banner atop the management dashboards (system administration
 * and Human Resources), with the portal banner's wallpaper and orbiting
 * circles (BannerWallpaper, OrbitCircles):an area badge, greeting, date and clock, and quick
 * actions — `actions` is already filtered to what the viewer may open.
 * With `generatedAt`, it also shows when the figures below were computed
 * and a Refresh button (emits `refresh`; pass `refreshing` meanwhile).
 */
defineEmits(['refresh']);

defineProps({
    badge: { type: String, required: true },
    badgeIcon: { type: String, default: 'shield' },
    /** [{ label, href, icon }] */
    actions: { type: Array, default: () => [] },
    generatedAt: { type: String, default: null },
    refreshing: { type: Boolean, default: false },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const now = ref(new Date());
let clock;
onMounted(() => (clock = window.setInterval(() => (now.value = new Date()), 30000)));
onBeforeUnmount(() => window.clearInterval(clock));
</script>

<template>
    <section class="relative mb-3 overflow-hidden rounded-lg bg-brand px-6 py-6 text-white">
        <BannerWallpaper />
        <OrbitCircles />

        <div class="relative z-10 flex flex-col gap-5 lg:flex-row lg:items-end lg:gap-6">
            <div class="min-w-0 flex-1">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold">
                    <Icon :name="badgeIcon" size="sm" />
                    {{ badge }}
                </span>
                <h1 class="mt-2 text-xl font-semibold sm:text-2xl">Welcome back, {{ user?.greeting || user?.name }}!</h1>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-white/80">
                    <Icon name="calendar" size="sm" />
                    {{ now.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }) }}
                    <span aria-hidden="true">·</span>
                    <Icon name="clock" size="sm" />
                    {{ now.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) }}
                </p>
                <p v-if="generatedAt" class="mt-2 flex flex-wrap items-center gap-2 text-xs text-white/80">
                    Data as of {{ formatDateTime(generatedAt) }}
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md border border-white/30 px-2 py-0.5 font-medium text-white transition-colors hover:bg-white/15 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring-on-dark disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="refreshing"
                        @click="$emit('refresh')"
                    >
                        <Icon name="refresh" size="sm" :class="{ 'motion-safe:animate-spin': refreshing }" />
                        Refresh
                    </button>
                </p>
            </div>
            <nav v-if="actions.length" aria-label="Quick actions" class="shrink-0">
                <ul class="grid grid-cols-3 gap-2 sm:grid-cols-6 lg:flex">
                    <li v-for="action in actions" :key="action.href" class="min-w-0">
                        <Link
                            :href="action.href"
                            class="group flex w-full flex-col items-center gap-1.5 rounded-md text-center text-xs leading-tight focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring-on-dark lg:w-[4.75rem]"
                        >
                            <span class="flex h-11 w-11 items-center justify-center rounded-full border border-white/25 bg-white/15 transition-colors group-hover:bg-white/25">
                                <Icon :name="action.icon" />
                            </span>
                            {{ action.label }}
                        </Link>
                    </li>
                </ul>
            </nav>
        </div>
    </section>
</template>
