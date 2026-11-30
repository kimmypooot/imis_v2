<script setup>
import { computed } from 'vue';
import { splitPositionTitle } from '../../Utils/positionTitle';

/**
 * A position title with its parenthetical (the former title) on a line of
 * its own, smaller and muted: "Senior Personnel Specialist" over "(Senior
 * Human Resource Specialist)". The first line takes the surrounding text style.
 */
const props = defineProps({
    title: { type: String, default: null },
});

const parts = computed(() => splitPositionTitle(props.title));
</script>

<template>
    <span>
        {{ parts.main }}
        <span v-if="parts.aside" class="block text-xs text-text-muted">{{ parts.aside }}</span>
    </span>
</template>
