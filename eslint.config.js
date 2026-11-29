import js from '@eslint/js';
import pluginVue from 'eslint-plugin-vue';
import globals from 'globals';

/**
 * Lint for the front end (`npm run lint`, also in CI): mistakes, not
 * formatting. Layout is left to .editorconfig and the existing style, so
 * the Vue plugin's "essential" rules are used (errors that break or
 * mislead), not its formatting presets.
 */
export default [
    {
        ignores: ['public/**', 'vendor/**', 'node_modules/**', 'storage/**', 'bootstrap/ssr/**'],
    },
    js.configs.recommended,
    ...pluginVue.configs['flat/essential'],
    {
        files: ['resources/js/**/*.{js,vue}'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.browser,
            },
        },
        rules: {
            // Page components are named by their file (Inertia), often one word: "Dashboard", "Show".
            'vue/multi-word-component-names': 'off',
            // `_unused` arguments and catch bindings are intentional.
            // Leaving a key out with a rest pattern (`({ skip, ...rest }) =>`) is intentional too.
            'no-unused-vars': ['error', { argsIgnorePattern: '^_', caughtErrors: 'none', ignoreRestSiblings: true }],
            // Field components fill in the Inertia form they are given (`form.name = …`), the
            // usual Inertia pattern; replacing the prop itself is still an error.
            'vue/no-mutating-props': ['error', { shallowOnly: true }],
        },
    },
    {
        files: ['*.config.js', 'resources/js/**/*.test.js'],
        languageOptions: {
            globals: {
                ...globals.node,
            },
        },
    },
];
