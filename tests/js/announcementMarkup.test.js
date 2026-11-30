import { describe, expect, it } from 'vitest';
import { parseAnnouncement, parseInline } from '../../resources/js/Utils/announcementMarkup.js';

const links = (tokens) => tokens.filter((token) => token.href).map((token) => token.href);

describe('announcement links', () => {
    it('links only web and email addresses', () => {
        expect(links(parseInline('See [the memo](https://csc.gov.ph/memo) or email hr@csc.gov.ph.'))).toEqual(['https://csc.gov.ph/memo', 'mailto:hr@csc.gov.ph']);
        expect(links(parseInline('Plain https://example.org/page, then more.'))).toEqual(['https://example.org/page']);
    });

    it('never turns a script address into a link', () => {
        for (const text of ['[click](javascript:alert(1))', '[x](data:text/html,<script>alert(1)</script>)', '[x](vbscript:msgbox)', 'javascript:alert(1)']) {
            const tokens = parseInline(text);
            expect(links(tokens)).toEqual([]);
            // The text is kept as text, to be shown with {{ }} (never as HTML).
            expect(tokens.map((token) => token.text).join('')).toBe(text);
        }
    });

    it('keeps markup-looking text as plain text', () => {
        const tokens = parseInline('<img src=x onerror=alert(1)> and <b>bold</b>');
        expect(tokens.map((token) => token.text).join('')).toBe('<img src=x onerror=alert(1)> and <b>bold</b>');
        expect(links(tokens)).toEqual([]);
    });

    it('keeps trailing punctuation out of a bare link', () => {
        expect(links(parseInline('Read https://example.org/a.'))).toEqual(['https://example.org/a']);
        expect(links(parseInline('(see https://example.org/b)'))).toEqual(['https://example.org/b']);
    });
});

describe('announcement emphasis', () => {
    it('marks bold and italic text', () => {
        const tokens = parseInline('**Due** on *Friday* or _Monday_');
        expect(tokens.find((token) => token.text === 'Due')).toMatchObject({ bold: true });
        expect(tokens.find((token) => token.text === 'Friday')).toMatchObject({ italic: true });
        expect(tokens.find((token) => token.text === 'Monday')).toMatchObject({ italic: true });
    });

    it('leaves snake_case words and lone asterisks alone', () => {
        expect(parseInline('the file_name field').every((token) => !token.italic)).toBe(true);
        expect(parseInline('5 * 3 = 15').every((token) => !token.italic)).toBe(true);
    });
});

describe('announcement blocks', () => {
    it('reads headings, lists, quotes, callouts and dividers', () => {
        const { blocks } = parseAnnouncement(['## Schedule', '- Monday\n- Tuesday', '1. First\n2. Second', '> Quoted line', 'Important: bring your ID', '---', 'Closing words.'].join('\n\n'));

        expect(blocks.map((block) => block.kind)).toEqual(['heading', 'ul', 'ol', 'quote', 'callout', 'hr', 'p']);
        expect(blocks[1].items).toHaveLength(2);
        expect(blocks[4]).toMatchObject({ kind: 'callout', label: 'Important', tone: 'warning' });
    });

    it('gives every heading its own anchor, even when two read the same', () => {
        const { headings } = parseAnnouncement('## Requirements\n\n### Details\n\n## Requirements');

        expect(headings.map((heading) => heading.id)).toEqual(['section-requirements', 'section-details', 'section-requirements-2']);
        expect(headings.map((heading) => heading.level)).toEqual([2, 3, 2]);
    });

    it('treats an empty body as nothing to show', () => {
        expect(parseAnnouncement('')).toEqual({ blocks: [], headings: [] });
        expect(parseAnnouncement(null)).toEqual({ blocks: [], headings: [] });
    });
});
