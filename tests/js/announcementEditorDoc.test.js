import { describe, expect, it } from 'vitest';
import { docToMarkup, markupToDoc } from '../../resources/js/Utils/announcementEditorDoc.js';

const roundTrip = (body) => docToMarkup(markupToDoc(body));

describe('announcement editor document', () => {
    it('leaves every part of the language as it was written', () => {
        const body = [
            '## Flag ceremony',
            'Join us every **Monday** at _8:00 AM_ at the quadrangle.',
            '### Bring',
            '- an ID\n- a pen',
            '1. Register\n2. Wait for the email',
            '> Employees shall observe the schedule.',
            '---',
            'Deadline: File by [this form](https://csc.gov.ph/form) or email hr@csc.gov.ph.',
        ].join('\n\n');

        expect(roundTrip(body)).toBe(body);
    });

    it('keeps a line break inside a paragraph', () => {
        expect(roundTrip('First line\nSecond line')).toBe('First line\nSecond line');
    });

    it('keeps a callout together with its lines', () => {
        expect(roundTrip('Important: Read this first.\nThen the next line.')).toBe('Important: Read this first.\nThen the next line.');
    });

    it('turns a callout into a callout node of its kind', () => {
        const { content } = markupToDoc('Deadline: Friday');

        expect(content[0]).toMatchObject({ type: 'callout', attrs: { type: 'deadline' } });
    });

    it('writes marks outside the spaces, so they still apply', () => {
        const doc = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: ' bold ', marks: [{ type: 'bold' }] }, { type: 'text', text: 'x' }] }] };

        expect(docToMarkup(doc)).toBe(' **bold** x');
    });

    it('writes a link with its own label, and a bare address as itself', () => {
        const doc = {
            type: 'doc',
            content: [
                {
                    type: 'paragraph',
                    content: [
                        { type: 'text', text: 'the memo', marks: [{ type: 'link', attrs: { href: 'https://csc.gov.ph/memo' } }] },
                        { type: 'text', text: ' ' },
                        { type: 'text', text: 'https://csc.gov.ph', marks: [{ type: 'link', attrs: { href: 'https://csc.gov.ph' } }] },
                    ],
                },
            ],
        };

        expect(docToMarkup(doc)).toBe('[the memo](https://csc.gov.ph/memo) https://csc.gov.ph');
    });

    it('drops empty paragraphs and starts an empty body as one empty paragraph', () => {
        expect(markupToDoc('').content).toEqual([{ type: 'paragraph' }]);
        expect(docToMarkup(markupToDoc(''))).toBe('');
    });

    it('does not change markup that looks like HTML', () => {
        expect(roundTrip('<b>not bold</b> & <script>x</script>')).toBe('<b>not bold</b> & <script>x</script>');
    });
});

describe('announcement editor lists', () => {
    it('flattens a nested list, which the language cannot express', () => {
        const item = (text, nested = []) => ({ type: 'listItem', content: [{ type: 'paragraph', content: [{ type: 'text', text }] }, ...nested] });
        const doc = {
            type: 'doc',
            content: [{ type: 'bulletList', content: [item('One', [{ type: 'bulletList', content: [item('Inner')] }]), item('Two')] }],
        };

        expect(docToMarkup(doc)).toBe('- One\n- Inner\n- Two');
    });
});
