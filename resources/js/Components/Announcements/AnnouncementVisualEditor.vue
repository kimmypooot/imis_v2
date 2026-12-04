<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Tooltip from '@cscro8/ui/Components/UI/Tooltip.vue';
import { docToMarkup, markupToDoc } from '../../Utils/announcementEditorDoc.js';
import { Callout } from './calloutNode.js';

/**
 * The visual way to write an announcement body. It reads and writes the same
 * plain-text formatting language as the Write tab (see
 * Utils/announcementEditorDoc.js), so what is stored never changes shape.
 * Only what the language can say is offered: headings, bold, italic, links,
 * lists, quotes, callout boxes and dividers.
 *
 * Loaded on demand by AnnouncementBodyEditor, so the editor's code is only
 * downloaded when someone opens this tab.
 */
const model = defineModel({ type: String, default: '' });

const props = defineProps({
    id: { type: String, required: true },
    invalid: { type: Boolean, default: false },
    describedBy: { type: String, default: null },
});

/** The last text this editor wrote, so its own change is not read back in. */
let written = model.value ?? '';

const editor = useEditor({
    content: markupToDoc(model.value),
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3] },
            strike: false,
            code: false,
            codeBlock: false,
            underline: false,
            link: {
                openOnClick: false,
                isAllowedUri: (url) => /^(https?:\/\/|mailto:)/i.test(url),
            },
        }),
        Callout,
    ],
    editorProps: {
        attributes: {
            id: props.id,
            role: 'textbox',
            'aria-multiline': 'true',
            ...(props.describedBy ? { 'aria-describedby': props.describedBy } : {}),
            class: [
                'min-h-72 space-y-4 px-4 py-3 text-[0.95rem] leading-7 text-text focus:outline-none',
                '[&_h2]:pt-2 [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:pt-1 [&_h3]:text-base [&_h3]:font-semibold',
                '[&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5',
                '[&_blockquote]:rounded-lg [&_blockquote]:border [&_blockquote]:border-border [&_blockquote]:bg-surface-muted/60 [&_blockquote]:px-4 [&_blockquote]:py-2 [&_blockquote]:italic',
                '[&_a]:text-link [&_a]:underline [&_hr]:my-2 [&_hr]:border-border',
            ].join(' '),
        },
    },
    onUpdate: ({ editor: instance }) => {
        written = docToMarkup(instance.getJSON());
        model.value = written;
    },
});

// A change made elsewhere (e.g. the form was reset) replaces what is shown.
watch(model, (value) => {
    if ((value ?? '') !== written && editor.value) {
        written = value ?? '';
        editor.value.commands.setContent(markupToDoc(written), { emitUpdate: false });
    }
});

onBeforeUnmount(() => editor.value?.destroy());

const active = (name, attrs) => editor.value?.isActive(name, attrs) ?? false;
const chain = () => editor.value.chain().focus();

const linkOpen = ref(false);
const linkUrl = ref('');
const linkError = ref(false);

const openLink = () => {
    linkUrl.value = editor.value.getAttributes('link').href ?? 'https://';
    linkError.value = false;
    linkOpen.value = true;
};

const applyLink = () => {
    const url = linkUrl.value.trim();
    if (!/^(https?:\/\/\S+|mailto:\S+)$/i.test(url)) {
        linkError.value = true;

        return;
    }
    chain().extendMarkRange('link').setLink({ href: url }).run();
    linkOpen.value = false;
};

const removeLink = () => {
    chain().extendMarkRange('link').unsetLink().run();
    linkOpen.value = false;
};

const tools = computed(() => [
    { label: 'Heading', glyph: 'H', active: active('heading', { level: 2 }), run: () => chain().toggleHeading({ level: 2 }).run() },
    { label: 'Subheading', glyph: 'H₃', active: active('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
    { label: 'Bold', glyph: 'B', glyphClass: 'font-bold', active: active('bold'), run: () => chain().toggleBold().run() },
    { label: 'Italic', glyph: 'I', glyphClass: 'italic font-serif', active: active('italic'), run: () => chain().toggleItalic().run() },
    { label: 'Link', icon: 'globe', active: active('link'), run: openLink },
    { divider: true },
    { label: 'Bulleted list', glyph: '•', glyphClass: 'text-lg leading-none', active: active('bulletList'), run: () => chain().toggleBulletList().run() },
    { label: 'Numbered list', glyph: '1.', active: active('orderedList'), run: () => chain().toggleOrderedList().run() },
    { label: 'Quote', glyph: '“', glyphClass: 'font-serif text-lg leading-none', active: active('blockquote'), run: () => chain().toggleBlockquote().run() },
    { divider: true },
    { label: 'Note box', icon: 'info', active: active('callout', { type: 'note' }), run: () => chain().toggleCallout('note').run() },
    { label: 'Important box', icon: 'exclamation', active: active('callout', { type: 'important' }), run: () => chain().toggleCallout('important').run() },
    { label: 'Deadline box', icon: 'clock', active: active('callout', { type: 'deadline' }), run: () => chain().toggleCallout('deadline').run() },
    { label: 'Divider', glyph: '—', active: false, run: () => chain().setHorizontalRule().run() },
]);
</script>

<template>
    <div class="overflow-hidden rounded-lg border bg-surface focus-within:border-primary focus-within:ring-2 focus-within:ring-focus-ring" :class="invalid ? 'border-danger' : 'border-border'">
        <div role="toolbar" aria-label="Formatting" :aria-controls="id" class="flex flex-wrap items-center gap-0.5 border-b border-border bg-surface-muted/60 px-1.5 py-1">
            <template v-for="(tool, index) in tools" :key="index">
                <span v-if="tool.divider" class="mx-1 h-5 w-px bg-border" aria-hidden="true" />
                <Tooltip v-else :label="tool.label">
                    <button
                        type="button"
                        :aria-label="tool.label"
                        :aria-pressed="tool.active"
                        class="flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-sm hover:bg-surface hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                        :class="tool.active ? 'bg-surface text-link ring-1 ring-border' : 'text-text-muted'"
                        @mousedown.prevent
                        @click="tool.run"
                    >
                        <Icon v-if="tool.icon" :name="tool.icon" size="sm" />
                        <span v-else :class="tool.glyphClass" aria-hidden="true">{{ tool.glyph }}</span>
                    </button>
                </Tooltip>
            </template>
        </div>

        <form v-if="linkOpen" class="flex flex-wrap items-center gap-2 border-b border-border bg-surface-muted/30 px-3 py-2" @submit.prevent="applyLink">
            <label :for="`${id}-link`" class="text-xs font-medium text-text">Link address</label>
            <input
                :id="`${id}-link`"
                v-model="linkUrl"
                type="text"
                inputmode="url"
                class="min-w-0 flex-1 rounded-md border bg-surface px-2.5 py-1.5 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-focus-ring"
                :class="linkError ? 'border-danger' : 'border-border'"
                :aria-invalid="linkError"
                @input="linkError = false"
            >
            <button type="submit" class="rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-white hover:bg-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">Apply</button>
            <button v-if="active('link')" type="button" class="rounded-md px-2 py-1.5 text-xs font-medium text-danger-fg hover:bg-surface" @click="removeLink">Remove link</button>
            <button type="button" class="rounded-md px-2 py-1.5 text-xs font-medium text-text-muted hover:bg-surface" @click="linkOpen = false">Cancel</button>
            <p v-if="linkError" class="w-full text-xs text-danger-fg">Use a web address (https://…) or an email link (mailto:…).</p>
        </form>

        <EditorContent :editor="editor" />
    </div>
</template>
