import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * The UI conventions in CLAUDE.md and docs/ui-design-system.md, checked on
 * every Vue file so drift is caught in CI instead of by eye:
 * - cards and stat tiles sit 12px apart (gap-3 / space-y-3 / mt-3 / mb-3);
 * - colors come from the design tokens, never Tailwind's fixed palette;
 * - no colored left-edge accent bars;
 * - the office is "the Human Resource Division", not "the HR office".
 * Each finding names the file and line.
 */

const root = join(import.meta.dirname, '../..');
const vueFiles = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name);

    return entry.isDirectory() ? vueFiles(path) : entry.name.endsWith('.vue') ? [path] : [];
});
const files = vueFiles(join(root, 'resources/js')).map((path) => ({ path: relative(root, path).replaceAll('\\', '/'), lines: readFileSync(path, 'utf8').split('\n') }));

/** A tag's full text from the line it opens on, attributes spread over several lines included. */
const tagAt = (lines, index) => {
    let text = '';
    for (let line = index; line < Math.min(lines.length, index + 30); line++) {
        text += ` ${lines[line].trim()}`;
        if (/\/?>\s*$/.test(lines[line])) break;
    }

    return text;
};
const classOf = (tag) => (tag.match(/\sclass="([^"]*)"/) ?? [])[1] ?? '';
const tokens = (classes) => classes.split(/\s+/).filter(Boolean);

const CARD = /^<(Card|StatTile|\w+Card|\w+Tile)\b/;
const LOOSE_GAP = /^(gap|space-y)-(4|5|6|8)$/;
const LOOSE_MARGIN = /^(mt|mb)-(4|5|6|8)$/;

describe('UI conventions', () => {
    it('keeps cards and stat tiles 12px apart', () => {
        const findings = [];

        for (const { path, lines } of files) {
            if (/Dialog|Modal|Dev\//.test(path)) continue;

            lines.forEach((line, index) => {
                const opening = line.trim();
                // A card with its own outer margin.
                if (CARD.test(opening) && tokens(classOf(tagAt(lines, index))).some((token) => LOOSE_MARGIN.test(token))) {
                    findings.push(`${path}:${index + 1} card with a margin over 12px`);
                }
                // A grid or stack whose first child is a card.
                if (/^<(div|section|aside)\b/.test(opening) && tokens(classOf(tagAt(lines, index))).some((token) => LOOSE_GAP.test(token))) {
                    const next = lines.slice(index + 1).find((candidate) => candidate.trim() && !/^<(template|Deferred|WhenVisible)\b/.test(candidate.trim()));
                    if (next && CARD.test(next.trim())) {
                        findings.push(`${path}:${index + 1} cards spaced over 12px`);
                    }
                }
            });
        }

        expect(findings).toEqual([]);
    });

    it('takes colors from the design tokens, not Tailwind\'s fixed palette', () => {
        // Deliberate: the signature pad is always drawn on white (the signature is captured on white),
        // and the executive status colors sit on the dark brand banner.
        const allowed = ['resources/js/Components/HR/SignaturePad.vue', 'resources/js/Components/Executive/StatusRing.vue', 'resources/js/Pages/Executive/Dashboard.vue'];
        const palette = /\b(bg|text|border|ring|outline|divide|fill|stroke|from|via|to|decoration|shadow|accent|caret)-(slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}\b|\[#[0-9a-fA-F]{3,8}\]/;
        const findings = [];

        for (const { path, lines } of files) {
            if (allowed.includes(path) || path.startsWith('resources/js/Pages/Dev/')) continue;
            lines.forEach((line, index) => palette.test(line) && findings.push(`${path}:${index + 1} ${line.trim().slice(0, 100)}`));
        }

        expect(findings).toEqual([]);
    });

    it('draws no colored left-edge accent bars', () => {
        const findings = [];

        for (const { path, lines } of files) {
            lines.forEach((line, index) => {
                if (!/\bborder-l-(\d+|\[)/.test(line)) return;
                const colors = tokens(classOf(tagAt(lines, index)) || line).filter((token) => /^border-(?!border$|l-|t-|r-|b-|x-|y-|\d|\[|0$|dashed$|dotted$|solid$|none$)[a-z]/.test(token));
                // A neutral rule (a timeline's line) is fine; a colored edge is the accent bar.
                if (colors.length) findings.push(`${path}:${index + 1} ${colors.join(' ')}`);
            });
        }

        expect(findings).toEqual([]);
    });

    it('calls the office the Human Resource Division', () => {
        const guide = { path: 'config/user-guide.php', lines: readFileSync(join(root, 'config/user-guide.php'), 'utf8').split('\n') };
        const findings = [];

        for (const { path, lines } of [...files, guide]) {
            lines.forEach((line, index) => /\bHR office\b/i.test(line) && findings.push(`${path}:${index + 1}`));
        }

        expect(findings).toEqual([]);
    });
});
