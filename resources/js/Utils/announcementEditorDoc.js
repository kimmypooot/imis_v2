import { CALLOUTS, parseAnnouncement } from './announcementMarkup.js';

/**
 * Converts between an announcement body (the plain-text formatting language
 * of announcementMarkup.js, which is what is stored) and the document of the
 * visual editor. The stored body stays plain text; the editor is only
 * another way to write it. Anything the language cannot say (nested lists,
 * underline, strike, code, images) is dropped on the way out, so the editor
 * is configured not to offer it.
 */

/** The callout keys, in the order the editor offers them. */
export const CALLOUT_TYPES = Object.keys(CALLOUTS);

/* ------------------------------------------------------------------ *
 * Markup -> editor document
 * ------------------------------------------------------------------ */

const marksOf = (token) => [
    ...(token.bold ? [{ type: 'bold' }] : []),
    ...(token.italic ? [{ type: 'italic' }] : []),
    ...(token.href ? [{ type: 'link', attrs: { href: token.href } }] : []),
];

/** Inline tokens to editor nodes; a line break inside a paragraph is a hard break. */
const inlineNodes = (tokens) =>
    tokens.flatMap((token) =>
        token.text.split('\n').flatMap((part, index) => [
            ...(index > 0 ? [{ type: 'hardBreak' }] : []),
            ...(part ? [{ type: 'text', text: part, marks: marksOf(token) }] : []),
        ]),
    );

const paragraph = (tokens) => ({ type: 'paragraph', content: inlineNodes(tokens) });

const blockNode = (block) => {
    switch (block.kind) {
        case 'heading':
            return { type: 'heading', attrs: { level: block.level }, content: inlineNodes(block.tokens) };
        case 'quote':
            return { type: 'blockquote', content: [paragraph(block.tokens)] };
        case 'ul':
        case 'ol':
            return {
                type: block.kind === 'ul' ? 'bulletList' : 'orderedList',
                content: block.items.map((tokens) => ({ type: 'listItem', content: [paragraph(tokens)] })),
            };
        case 'hr':
            return { type: 'horizontalRule' };
        case 'callout': {
            const inner = block.blocks.map(blockNode);

            return { type: 'callout', attrs: { type: block.label.toLowerCase() }, content: inner.length ? inner : [{ type: 'paragraph' }] };
        }
        default:
            return paragraph(block.tokens);
    }
};

/**
 * @param {string} body
 * @returns {{ type: 'doc', content: Array<object> }}
 */
export function markupToDoc(body) {
    const content = parseAnnouncement(body ?? '').blocks.map(blockNode);

    return { type: 'doc', content: content.length ? content : [{ type: 'paragraph' }] };
}

/* ------------------------------------------------------------------ *
 * Editor document -> markup
 * ------------------------------------------------------------------ */

/** Wraps text in a mark, keeping the spaces on the outside (`** x **` is not bold). */
const wrapMark = (text, mark) => {
    const [, lead, core, trail] = text.match(/^(\s*)([\s\S]*?)(\s*)$/);

    return core ? `${lead}${mark}${core}${mark}${trail}` : text;
};

const textToMarkup = (node) => {
    const types = Object.fromEntries((node.marks ?? []).map((mark) => [mark.type, mark]));
    let text = node.text;

    if (types.link) {
        const { href } = types.link.attrs;
        // A link that is just its own address is written bare, as it was typed.
        text = text === href || `mailto:${text}` === href ? text : `[${text}](${href})`;
    }
    if (types.italic) {
        text = wrapMark(text, '_');
    }
    if (types.bold) {
        text = wrapMark(text, '**');
    }

    return text;
};

const inlineToMarkup = (nodes = []) =>
    nodes.map((node) => (node.type === 'hardBreak' ? '\n' : node.type === 'text' ? textToMarkup(node) : '')).join('');

/** The lines of a container's paragraphs: one line each, in one run (no blank line between). */
const paragraphLines = (node) =>
    (node.content ?? [])
        .filter((child) => child.type === 'paragraph')
        .map((child) => inlineToMarkup(child.content))
        .join('\n');

/** A list's items as lines. The language has no nested lists, so a nested list's items follow as items of their own. */
const listLines = (list) =>
    (list.content ?? []).flatMap((item) => [
        paragraphLines(item).replace(/\n/g, ' '),
        ...(item.content ?? []).filter((child) => child.type === 'bulletList' || child.type === 'orderedList').flatMap(listLines),
    ]);

function blockToMarkup(node) {
    switch (node.type) {
        case 'heading':
            return `${node.attrs?.level === 3 ? '###' : '##'} ${inlineToMarkup(node.content).replace(/\n/g, ' ')}`;
        case 'blockquote':
            return paragraphLines(node)
                .split('\n')
                .map((line) => `> ${line}`)
                .join('\n');
        case 'bulletList':
            return listLines(node).map((line) => `- ${line}`).join('\n');
        case 'orderedList':
            return listLines(node).map((line, index) => `${index + 1}. ${line}`).join('\n');
        case 'horizontalRule':
            return '---';
        case 'callout': {
            const label = CALLOUTS[node.attrs?.type]?.label ?? CALLOUTS.note.label;
            const inner = (node.content ?? []).map(blockToMarkup).filter((text) => text.trim()).join('\n');

            return `${label}: ${inner}`.trimEnd();
        }
        case 'paragraph':
            return inlineToMarkup(node.content);
        default:
            return '';
    }
}

/**
 * @param {{ content?: Array<object> }} doc
 * @returns {string}
 */
export function docToMarkup(doc) {
    return (doc?.content ?? [])
        .map(blockToMarkup)
        .filter((text) => text.trim())
        .join('\n\n');
}
