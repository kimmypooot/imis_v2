/**
 * The small formatting language of announcement bodies. Bodies stay plain
 * text; this turns them into a tree of blocks and inline tokens that
 * AnnouncementBody renders with `{{ }}` interpolation, so nothing is ever
 * interpreted as HTML. Links are only ever http(s) or mailto addresses.
 *
 *   ## Heading / ### Subheading     a heading (also listed under "On this page")
 *   **bold**, *italic* or _italic_  emphasis inside a line
 *   [label](https://…)              a link with its own label
 *   - item / 1. item                a bulleted or numbered list
 *   > quoted text                   a quotation
 *   Note: / Important: / …          a callout box (see CALLOUTS)
 *   ---                             a divider
 *
 * Web and email addresses become links on their own.
 */

/** Callout labels, the tone they are shown in and their icon. */
export const CALLOUTS = {
    note: { label: 'Note', tone: 'info', icon: 'info' },
    reminder: { label: 'Reminder', tone: 'info', icon: 'bell' },
    important: { label: 'Important', tone: 'warning', icon: 'exclamation' },
    warning: { label: 'Warning', tone: 'warning', icon: 'exclamation' },
    deadline: { label: 'Deadline', tone: 'danger', icon: 'clock' },
    tip: { label: 'Tip', tone: 'success', icon: 'lightBulb' },
};

const bullet = /^\s*[-*•]\s+/;
const numbered = /^\s*\d+[.)]\s+/;
const quote = /^\s*>\s?/;
const heading = /^\s*(#{1,3})\s+(.+?)\s*#*\s*$/;
const divider = /^\s*(?:-{3,}|\*{3,}|_{3,})\s*$/;
const callout = new RegExp(`^\\s*(${Object.keys(CALLOUTS).join('|')})\\s*:\\s*`, 'i');

/*
 * One pass over a line's inline syntax, earliest match first:
 * [label](url) · bare URL · email · **bold** · *italic* · _italic_.
 */
const inline = new RegExp(
    [
        /\[([^\]\n]+)\]\(((?:https?:\/\/|mailto:)[^\s)]+)\)/.source,
        /(https?:\/\/[^\s<>"]+[^\s<>".,;:!?)\]])/.source,
        /([A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,})/.source,
        /\*\*(?!\s)([^\n]+?)(?<!\s)\*\*/.source,
        /(?<![\w*])\*(?![\s*])([^*\n]+?)(?<!\s)\*(?![\w*])/.source,
        /(?<![\w/])_(?![\s_])([^_\n]+?)(?<!\s)_(?!\w)/.source,
    ].join('|'),
    'g',
);

/**
 * @param {string} text
 * @param {{ bold?: boolean, italic?: boolean }} marks
 * @returns {Array<{ text: string, href?: string, bold?: boolean, italic?: boolean }>}
 */
export function parseInline(text, marks = {}) {
    const tokens = [];
    let last = 0;

    for (const match of text.matchAll(inline)) {
        if (match.index > last) {
            tokens.push({ text: text.slice(last, match.index), ...marks });
        }

        const [, label, labelHref, url, email, bold, starItalic, underscoreItalic] = match;

        if (label !== undefined) {
            tokens.push(...parseInline(label, marks).map((token) => ({ ...token, href: token.href ?? labelHref })));
        } else if (url !== undefined) {
            tokens.push({ text: url, href: url, ...marks });
        } else if (email !== undefined) {
            tokens.push({ text: email, href: `mailto:${email}`, ...marks });
        } else if (bold !== undefined) {
            tokens.push(...parseInline(bold, { ...marks, bold: true }));
        } else {
            tokens.push(...parseInline(starItalic ?? underscoreItalic, { ...marks, italic: true }));
        }

        last = match.index + match[0].length;
    }

    if (last < text.length) {
        tokens.push({ text: text.slice(last), ...marks });
    }

    return tokens;
}

const slugify = (text) =>
    text
        .toLowerCase()
        .replace(/[^a-z0-9\s-]/g, '')
        .trim()
        .replace(/\s+/g, '-') || 'section';

/**
 * A run of lines with no heading or divider in it: a callout, quote, list
 * or paragraph. A paragraph whose last two or more lines are list items
 * ("Bring the following:" then "- …") becomes the paragraph and the list.
 */
function classify(lines) {
    const calloutMatch = lines[0].match(callout);
    if (calloutMatch) {
        const rest = [lines[0].replace(callout, ''), ...lines.slice(1)].filter((line) => line.trim());
        return [{ kind: 'callout', ...CALLOUTS[calloutMatch[1].toLowerCase()], blocks: rest.length ? classify(rest) : [] }];
    }

    if (lines.every((line) => quote.test(line))) {
        const inner = lines.map((line) => line.replace(quote, '')).filter((line) => line.trim());
        return [{ kind: 'quote', tokens: parseInline(inner.join('\n')) }];
    }

    for (const [kind, marker] of [['ul', bullet], ['ol', numbered]]) {
        let first = lines.length;
        while (first > 0 && marker.test(lines[first - 1])) {
            first--;
        }

        if (lines.length - first > 1) {
            const list = { kind, items: lines.slice(first).map((line) => parseInline(line.replace(marker, ''))) };
            return first > 0 ? [{ kind: 'p', tokens: parseInline(lines.slice(0, first).join('\n')) }, list] : [list];
        }
    }

    return [{ kind: 'p', tokens: parseInline(lines.join('\n')) }];
}

/**
 * @param {string} body
 * @returns {{ blocks: Array<object>, headings: Array<{ id: string, text: string, level: number }> }}
 */
export function parseAnnouncement(body) {
    const blocks = [];
    const headings = [];
    const usedIds = new Map();

    for (const chunk of (body ?? '').split(/\n\s*\n/)) {
        let pending = [];
        const flush = () => {
            if (pending.length) {
                blocks.push(...classify(pending));
                pending = [];
            }
        };

        for (const line of chunk.split('\n')) {
            if (!line.trim()) {
                continue;
            }

            const headingMatch = line.match(heading);
            if (headingMatch) {
                flush();
                const level = headingMatch[1].length === 3 ? 3 : 2;
                const tokens = parseInline(headingMatch[2]);
                const text = tokens.map((token) => token.text).join('');
                const base = slugify(text);
                const count = usedIds.get(base) ?? 0;
                usedIds.set(base, count + 1);
                const id = `section-${count ? `${base}-${count + 1}` : base}`;
                blocks.push({ kind: 'heading', level, id, tokens });
                headings.push({ id, text, level });
            } else if (divider.test(line)) {
                flush();
                blocks.push({ kind: 'hr' });
            } else {
                pending.push(line);
            }
        }

        flush();
    }

    return { blocks, headings };
}
