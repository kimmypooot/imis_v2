import { defineConfig } from 'vitest/config';

// Dates are shown in the office's time zone: test in it, on any machine (CI runs on UTC).
process.env.TZ = 'Asia/Manila';

/**
 * Front-end tests (`npm test`, also in CI): utilities and the UI
 * conventions in CLAUDE.md / docs/ui-design-system.md. Plain Node, no
 * browser and no Laravel Vite plugin.
 */
export default defineConfig({
    test: {
        include: ['tests/js/**/*.test.js'],
        environment: 'node',
    },
});
