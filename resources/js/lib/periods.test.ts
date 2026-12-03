import { describe, expect, it } from 'vite-plus/test';
import { dueDateLabel, periodHeading } from '@/lib/periods';

describe('periodHeading', () => {
    it('names monthly periods by month over the year', () => {
        expect(periodHeading('2026-01-05', 'monthly', 'en')).toEqual({
            top: 'Jan',
            bottom: '2026',
        });
    });

    it('names other periods by day over the month', () => {
        expect(periodHeading('2026-03-16', 'weekly', 'en')).toEqual({
            top: '16',
            bottom: 'Mar',
        });
        expect(periodHeading('2026-03-16', 'per_meeting', 'en').top).toBe('16');
    });

    it('speaks Kiswahili', () => {
        expect(periodHeading('2026-08-05', 'monthly', 'sw').top).toMatch(
            /^Ago/,
        );
    });

    it('never shifts the day, whatever the time zone', () => {
        expect(periodHeading('2026-01-01', 'weekly', 'en').top).toBe('1');
        expect(dueDateLabel('2026-12-31', 'en')).toBe('31 December 2026');
    });
});
