<script setup>
import { defineAsyncComponent, nextTick, ref } from 'vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Tabs from '@cscro8/ui/Components/UI/Tabs.vue';
import Tooltip from '@cscro8/ui/Components/UI/Tooltip.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import LoadingState from '@cscro8/ui/Components/UI/LoadingState.vue';
import AnnouncementBody from './AnnouncementBody.vue';

/**
 * The announcement body field: a formatting toolbar over a plain textarea
 * (Write), a visual editor (Visual) and a Preview tab that renders exactly
 * what the portal will show. Both ways of writing only produce the formatting
 * marks of Utils/announcementMarkup.js, so the stored body stays plain text.
 * The visual editor is downloaded only when its tab is first opened.
 */
const VisualEditor = defineAsyncComponent({
    loader: () => import('./AnnouncementVisualEditor.vue'),
    loadingComponent: LoadingState,
    delay: 150,
});

const model = defineModel({ type: String, default: '' });

defineProps({
    id: { type: String, required: true },
    invalid: { type: Boolean, default: false },
    describedBy: { type: String, default: null },
});

const tab = ref('write');
const textarea = ref(null);
const showHelp = ref(false);

/** Puts new text in place of lines start..end and selects selStart..selEnd within it. */
const replaceRange = async (start, end, text, selStart, selEnd) => {
    const value = model.value ?? '';
    model.value = value.slice(0, start) + text + value.slice(end);
    await nextTick();
    textarea.value?.focus();
    textarea.value?.setSelectionRange(start + selStart, start + selEnd);
};

/** Wraps the selection (or a placeholder) in before/after marks. */
const wrap = (before, after, placeholder) => {
    const el = textarea.value;
    const { selectionStart: start, selectionEnd: end } = el;
    const selected = (model.value ?? '').slice(start, end) || placeholder;
    replaceRange(start, end, `${before}${selected}${after}`, before.length, before.length + selected.length);
};

/** Prefixes every selected line (or the current line) with a mark; `numbered` counts 1., 2., … */
const prefixLines = (prefix, { numbered = false, block = false } = {}) => {
    const el = textarea.value;
    const value = model.value ?? '';
    const start = value.lastIndexOf('\n', el.selectionStart - 1) + 1;
    const lineEnd = value.indexOf('\n', el.selectionEnd);
    const end = lineEnd === -1 ? value.length : lineEnd;
    const lines = value.slice(start, end).split('\n');
    let text = lines.map((line, index) => `${numbered ? `${index + 1}. ` : prefix}${line}`).join('\n');

    // Lists, quotes and callouts are blocks: keep them apart from the text around them.
    if (block) {
        if (start > 0 && !value.slice(0, start).endsWith('\n\n')) {
            text = `\n${text}`;
        }
        if (end < value.length && !value.slice(end).startsWith('\n\n')) {
            text = `${text}\n`;
        }
    }

    // The cursor ends up after the last prefixed line, ready to keep typing.
    const caret = text.trimEnd().length;
    replaceRange(start, end, text, caret, caret);
};

const insertBlock = (snippet) => {
    const el = textarea.value;
    const value = model.value ?? '';
    const start = el.selectionStart;
    const before = start === 0 || value.slice(0, start).endsWith('\n\n') ? '' : value.slice(0, start).endsWith('\n') ? '\n' : '\n\n';
    const after = value.slice(el.selectionEnd).startsWith('\n') ? '\n' : '\n\n';
    const text = `${before}${snippet}${after}`;
    replaceRange(start, el.selectionEnd, text, text.length, text.length);
};

const addLink = () => {
    const el = textarea.value;
    const selected = (model.value ?? '').slice(el.selectionStart, el.selectionEnd) || 'link text';
    const text = `[${selected}](https://)`;
    // Leaves the cursor where the address goes.
    replaceRange(el.selectionStart, el.selectionEnd, text, text.length - 1, text.length - 1);
};

const tools = [
    { label: 'Heading', glyph: 'H', run: () => prefixLines('## ', { block: true }) },
    { label: 'Bold', glyph: 'B', glyphClass: 'font-bold', run: () => wrap('**', '**', 'bold text'), key: 'b' },
    { label: 'Italic', glyph: 'I', glyphClass: 'italic font-serif', run: () => wrap('_', '_', 'italic text'), key: 'i' },
    { label: 'Link', icon: 'globe', run: addLink, key: 'k' },
    { divider: true },
    { label: 'Bulleted list', glyph: '•', glyphClass: 'text-lg leading-none', run: () => prefixLines('- ', { block: true }) },
    { label: 'Numbered list', glyph: '1.', run: () => prefixLines('', { numbered: true, block: true }) },
    { label: 'Quote', glyph: '“', glyphClass: 'font-serif text-lg leading-none', run: () => prefixLines('> ', { block: true }) },
    { divider: true },
    { label: 'Note box', icon: 'info', run: () => prefixLines('Note: ', { block: true }) },
    { label: 'Important box', icon: 'exclamation', run: () => prefixLines('Important: ', { block: true }) },
    { label: 'Deadline box', icon: 'clock', run: () => prefixLines('Deadline: ', { block: true }) },
    { label: 'Divider', glyph: '—', run: () => insertBlock('---') },
];

const onKeydown = (event) => {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) {
        return;
    }
    const tool = tools.find((candidate) => candidate.key === event.key.toLowerCase());
    if (tool) {
        event.preventDefault();
        tool.run();
    }
};

const help = [
    ['## Heading', 'A section heading (### for a smaller one). Two or more make an "On this page" list.'],
    ['**bold**  _italic_', 'Emphasis inside a sentence. Ctrl+B, Ctrl+I.'],
    ['[Register here](https://…)', 'A link with its own label (Ctrl+K). Plain web and email addresses link by themselves.'],
    ['- item   1. item', 'A bulleted or numbered list, one item per line.'],
    ['> quoted text', 'A quotation, e.g. from a memorandum.'],
    ['Note: · Important: · Deadline: · Reminder: · Tip:','Starting a paragraph with one of these puts it in a colored box.'],
    ['---', 'A divider between parts.'],
];
</script>

<template>
    <div>
        <Tabs
            v-model="tab"
            :tabs="[
                { key: 'write', label: 'Write', icon: 'pencil' },
                { key: 'visual', label: 'Visual', icon: 'documentText' },
                { key: 'preview', label: 'Preview', icon: 'eye' },
            ]"
        >
            <template #write>
                <div class="overflow-hidden rounded-lg border bg-surface focus-within:border-primary focus-within:ring-2 focus-within:ring-focus-ring" :class="invalid ? 'border-danger' : 'border-border'">
                    <div role="toolbar" aria-label="Formatting" :aria-controls="id" class="flex flex-wrap items-center gap-0.5 border-b border-border bg-surface-muted/60 px-1.5 py-1">
                        <template v-for="(tool, index) in tools" :key="index">
                            <span v-if="tool.divider" class="mx-1 h-5 w-px bg-border" aria-hidden="true" />
                            <Tooltip v-else :label="tool.key ? `${tool.label} (Ctrl+${tool.key.toUpperCase()})` : tool.label">
                                <button
                                    type="button"
                                    :aria-label="tool.label"
                                    class="flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-sm text-text-muted hover:bg-surface hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                                    @mousedown.prevent
                                    @click="tool.run"
                                >
                                    <Icon v-if="tool.icon" :name="tool.icon" size="sm" />
                                    <span v-else :class="tool.glyphClass" aria-hidden="true">{{ tool.glyph }}</span>
                                </button>
                            </Tooltip>
                        </template>
                        <button
                            type="button"
                            class="ml-auto inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-link hover:bg-surface focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                            :aria-expanded="showHelp"
                            @click="showHelp = !showHelp"
                        >
                            <Icon name="help" size="sm" />Formatting help
                        </button>
                    </div>

                    <dl v-if="showHelp" class="space-y-2.5 border-b border-border bg-surface-muted/30 px-4 py-3 text-xs">
                        <div v-for="[syntax, meaning] in help" :key="syntax">
                            <dt><code class="rounded bg-surface px-1.5 py-0.5 font-mono break-words text-text ring-1 ring-border">{{ syntax }}</code></dt>
                            <dd class="mt-1 text-text-muted">{{ meaning }}</dd>
                        </div>
                    </dl>

                    <textarea
                        :id="id"
                        ref="textarea"
                        v-model="model"
                        rows="14"
                        required
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                        class="block w-full resize-y border-0 bg-transparent px-3 py-2.5 font-mono text-sm leading-6 text-text focus:outline-none focus:ring-0"
                        @keydown="onKeydown"
                    />
                </div>
            </template>

            <template #visual>
                <VisualEditor v-if="tab === 'visual'" :id="`${id}-visual`" v-model="model" :invalid="invalid" :described-by="describedBy" />
            </template>

            <template #preview>
                <div class="min-h-48 rounded-lg border border-border bg-surface px-5 py-5 sm:px-6">
                    <AnnouncementBody v-if="model?.trim()" :body="model" />
                    <EmptyState v-else inline icon="eye" title="Nothing to preview yet" description="Write the body first, then come back to see how it will look on the portal." />
                </div>
            </template>
        </Tabs>
    </div>
</template>
