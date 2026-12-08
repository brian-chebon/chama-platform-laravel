import { describe, expect, it } from 'vite-plus/test';
import { translate } from '@/hooks/use-trans';

describe('translate', () => {
    it('uses the translation when there is one', () => {
        expect(translate({ Members: 'Wanachama' }, 'Members')).toBe(
            'Wanachama',
        );
    });

    it('falls back to the English text', () => {
        expect(translate({}, 'Members')).toBe('Members');
    });

    it("falls back to the English text for a key that names an object's or array's own property", () => {
        // PHP sends an empty table as [] on English pages.
        const empty = [] as unknown as Record<string, string>;

        expect(translate(empty, 'flat')).toBe('flat');
        expect(translate(empty, 'map')).toBe('map');
        expect(translate({}, 'constructor')).toBe('constructor');
        expect(translate({}, 'toString')).toBe('toString');
    });

    it('replaces placeholders, longest name first', () => {
        expect(
            translate({}, 'Member :member_no (:member)', {
                member: 'Akinyi',
                member_no: '0004',
            }),
        ).toBe('Member 0004 (Akinyi)');
    });
});
