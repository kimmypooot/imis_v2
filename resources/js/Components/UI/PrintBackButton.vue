<script setup>
import Icon from '@cscro8/ui/Components/UI/Icon.vue';

/**
 * The way out of a print page, which has no navigation of its own (on a
 * phone, or the installed app, there may be no browser Back). Goes back, or
 * closes the tab the page was opened in, or lands on the dashboard.
 */
const goBack = () => {
    if (window.history.length > 1) {
        window.history.back();
        return;
    }

    window.close();
    // Still here: the browser would not let the page close itself.
    window.setTimeout(() => window.location.assign('/dashboard'), 300);
};
</script>

<template>
    <button
        type="button"
        class="fixed bottom-4 left-4 z-50 inline-flex min-h-12 items-center gap-2 rounded-full bg-brand px-5 text-base font-semibold text-white shadow-modal focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring print:hidden"
        @click="goBack"
    >
        <Icon name="arrowLeft" size="sm" />
        Back
    </button>
</template>
