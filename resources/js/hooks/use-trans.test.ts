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

    it('replaces placeholders, longest name first', () => {
        expect(
            translate({}, 'Member :member_no (:member)', {
                member: 'Akinyi',
                member_no: '0004',
            }),
        ).toBe('Member 0004 (Akinyi)');
    });
});
