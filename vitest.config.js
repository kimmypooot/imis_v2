import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

// Dates are shown in the office's time zone: test in it, on any machine (CI runs on UTC).
process.env.TZ = 'Asia/Manila';

/**
 * Front-end tests (`npm test`, also in CI): utilities, the UI conventions
 * in CLAUDE.md / docs/ui-design-system.md, and components (rendered with
 * @vue/test-utils; a component test opts into a DOM with
 * `// @vitest-environment jsdom`). No Laravel Vite plugin.
 */
export default defineConfig({
    plugins: [vue()],
    resolve: {
        // As in vite.config.js: the linked UI kit uses this app's Vue.
        dedupe: ['vue', '@inertiajs/vue3'],
    },
    test: {
        include: ['tests/js/**/*.test.js'],
        environment: 'node',
        // The UI kit's own dependencies (its date picker) are processed by Vite too, so it gets this app's Vue (not a copy).
        server: { deps: { inline: [/csc-ui[\/]node_modules/] } },
    },
});
