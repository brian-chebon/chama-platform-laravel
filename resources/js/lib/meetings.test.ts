import { describe, expect, it } from 'vite-plus/test';
import { meetingTime } from '@/lib/meetings';

describe('meetingTime', () => {
    it("shows the time in the group's zone, whatever the browser's", () => {
        const shown = meetingTime(
            '2026-04-25T11:00:00+00:00',
            'Africa/Nairobi',
            'en',
        );

        expect(shown).toContain('14:00');
        expect(shown).toContain('25');
        expect(shown).toContain('2026');
    });

    it('speaks Kiswahili', () => {
        expect(
            meetingTime('2026-08-05T11:00:00+00:00', 'Africa/Nairobi', 'sw'),
        ).toMatch(/Ago/);
    });
});
