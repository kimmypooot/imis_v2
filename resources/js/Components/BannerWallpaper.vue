<script setup>
import { ref } from 'vue';
import { useBranding } from '../Composables/useBranding';

/**
 * The dashboard banners' backdrop: the office wallpaper (the sign-in
 * background from Admin → Branding) under a navy tint, so the text keeps its
 * contrast. A tiny blurred preview shows until the full photo has loaded.
 */
const brand = useBranding();
const loaded = ref(false);
</script>

<template>
    <div class="absolute inset-0 overflow-hidden" aria-hidden="true">
        <!-- Scaled up so the blur's faded edges fall outside the banner. -->
        <div
            v-if="brand.login_background_preview"
            class="absolute inset-0 scale-110 bg-cover bg-center blur-lg"
            :style="{ backgroundImage: `url('${brand.login_background_preview}')` }"
        />
        <img
            :src="brand.login_background"
            alt=""
            class="absolute inset-0 h-full w-full object-cover transition-opacity duration-700"
            :class="loaded ? 'opacity-100' : 'opacity-0'"
            @load="loaded = true"
        />
        <div class="absolute inset-0 bg-csc-blue/90" />
    </div>
</template>
