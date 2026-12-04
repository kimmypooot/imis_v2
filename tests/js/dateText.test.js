import { describe, expect, it } from 'vitest';
import { formatModelValue, parseDateText, parseDateTimeText, parseMonthText, parseTimeText } from '@cscro8/ui/Utils/dateText.js';

const ymd = (date) => date && `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const hm = (date) => date && `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;

/**
 * What a DatePicker accepts when a value is typed: readable dates, months and
 * times, and nothing that merely resembles one (a 13th month, 30 February).
 */
describe('typed dates', () => {
    it('reads the common ways to write a date', () => {
        expect(ymd(parseDateText('2026-12-04'))).toBe('2026-12-04');
        expect(ymd(parseDateText('12/04/2026'))).toBe('2026-12-04');
        expect(ymd(parseDateText('Dec 4, 2026'))).toBe('2026-12-04');
        expect(ymd(parseDateText('December 4 2026'))).toBe('2026-12-04');
        expect(ymd(parseDateText('Sept 9, 2026'))).toBe('2026-09-09');
    });

    it('rejects what is not a real date, rather than guessing', () => {
        for (const text of ['2026-13-45', '2026-02-30', '02/30/2026', 'Foo 4, 2026', 'hello', '', '2026-12', '31/12/2026']) {
            expect(parseDateText(text), text).toBeNull();
        }
    });

    it('accepts 29 February only in a leap year', () => {
        expect(ymd(parseDateText('2028-02-29'))).toBe('2028-02-29');
        expect(parseDateText('2027-02-29')).toBeNull();
    });
});

describe('typed months', () => {
    it('reads a month as its first day', () => {
        expect(ymd(parseMonthText('2026-12'))).toBe('2026-12-01');
        expect(ymd(parseMonthText('12/2026'))).toBe('2026-12-01');
        expect(ymd(parseMonthText('December 2026'))).toBe('2026-12-01');
        expect(ymd(parseMonthText('Dec 2026'))).toBe('2026-12-01');
    });

    it('rejects a month that does not exist', () => {
        for (const text of ['2026-13', '13/2026', 'Smarch 2026', '2026', '']) {
            expect(parseMonthText(text), text).toBeNull();
        }
    });
});

describe('typed times', () => {
    it('reads 12-hour and 24-hour times', () => {
        expect(hm(parseTimeText('8:30 AM'))).toBe('08:30');
        expect(hm(parseTimeText('8:30am'))).toBe('08:30');
        expect(hm(parseTimeText('8 pm'))).toBe('20:00');
        expect(hm(parseTimeText('12:00 AM'))).toBe('00:00');
        expect(hm(parseTimeText('12:15 PM'))).toBe('12:15');
        expect(hm(parseTimeText('14:05'))).toBe('14:05');
        expect(hm(parseTimeText('08:30'))).toBe('08:30');
    });

    it('rejects an impossible time', () => {
        for (const text of ['25:00', '8:60', '13:00 PM', '0:30 AM', 'noon', '', '8']) {
            expect(parseTimeText(text), text).toBeNull();
        }
    });
});

describe('typed dates with a time', () => {
    it('reads a date then a time', () => {
        expect(formatModelValue(parseDateTimeText('Dec 4, 2026 8:30 AM'), 'datetime-local')).toBe('2026-12-04T08:30');
        expect(formatModelValue(parseDateTimeText('2026-12-04 14:05'), 'datetime-local')).toBe('2026-12-04T14:05');
        expect(formatModelValue(parseDateTimeText('2026-12-04T08:30'), 'datetime-local')).toBe('2026-12-04T08:30');
    });

    it('rejects either half being unreadable', () => {
        expect(parseDateTimeText('2026-13-04 08:30')).toBeNull();
        expect(parseDateTimeText('2026-12-04 25:00')).toBeNull();
        expect(parseDateTimeText('2026-12-04')).toBeNull();
    });
});

describe('model values', () => {
    it('writes the string a native input would hold', () => {
        const date = new Date(2026, 11, 4, 8, 5);
        expect(formatModelValue(date, 'date')).toBe('2026-12-04');
        expect(formatModelValue(date, 'month')).toBe('2026-12');
        expect(formatModelValue(date, 'time')).toBe('08:05');
        expect(formatModelValue(date, 'datetime-local')).toBe('2026-12-04T08:05');
    });
});
