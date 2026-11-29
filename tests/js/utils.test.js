import { afterEach, describe, expect, it, vi } from 'vitest';
import { formatPeso } from '../../resources/js/Utils/money.js';
import { dayGroup, formatCalendarDate, fromLocalInput, timeAgo, toLocalInput } from '../../resources/js/Utils/datetime.js';

describe('formatPeso', () => {
    it('shows pesos with two decimals and thousands separators', () => {
        expect(formatPeso(35434)).toBe('₱35,434.00');
        expect(formatPeso('1234.5')).toBe('₱1,234.50');
        expect(formatPeso(0)).toBe('₱0.00');
    });

    it('shows a dash when there is no amount', () => {
        expect(formatPeso(null)).toBe('—');
        expect(formatPeso(undefined)).toBe('—');
        expect(formatPeso('')).toBe('—');
    });
});

describe('datetime', () => {
    afterEach(() => vi.useRealTimers());

    it('reads a calendar date as that day, not the day before (UTC midnight)', () => {
        expect(formatCalendarDate('2020-05-01')).toContain('2020');
        expect(formatCalendarDate('2020-05-01')).toMatch(/\b1\b/);
        expect(formatCalendarDate('2020-05-01T00:00:00.000000Z')).toMatch(/\b1\b/);
        expect(formatCalendarDate(null)).toBe('');
    });

    it('turns an instant into the local wall-clock time for an input, and back', () => {
        // 00:00 UTC is 8:00 AM in Manila.
        expect(toLocalInput('2026-11-29T00:00:00Z')).toBe('2026-11-29T08:00');
        expect(fromLocalInput('2026-11-29T08:00')).toBe('2026-11-29T00:00:00.000Z');
        expect(toLocalInput(null)).toBe('');
        expect(fromLocalInput('')).toBeNull();
    });

    it('says how long ago something happened', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-11-29T10:00:00+08:00'));

        expect(timeAgo('2026-11-29T09:59:40+08:00')).toBe('Just now');
        expect(timeAgo('2026-11-29T09:55:00+08:00')).toBe('5 min ago');
        expect(timeAgo('2026-11-29T07:00:00+08:00')).toBe('3 h ago');
        expect(timeAgo('2026-11-28T08:00:00+08:00')).toBe('Yesterday');
        expect(timeAgo('2026-11-26T10:00:00+08:00')).toBe('3 days ago');
        expect(timeAgo(null)).toBe('');
    });

    it('files a moment under Today, Yesterday, This week or Earlier', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-11-29T10:00:00+08:00'));

        expect(dayGroup('2026-11-29T00:30:00+08:00')).toBe('Today');
        expect(dayGroup('2026-11-28T23:00:00+08:00')).toBe('Yesterday');
        expect(dayGroup('2026-11-24T12:00:00+08:00')).toBe('This week');
        expect(dayGroup('2026-11-01T12:00:00+08:00')).toBe('Earlier');
    });
});
