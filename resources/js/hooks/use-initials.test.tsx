import { renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vite-plus/test';
import { useInitials } from '@/hooks/use-initials';

function getInitials(fullName: string): string {
    const { result } = renderHook(() => useInitials());

    return result.current(fullName);
}

describe('useInitials', () => {
    it('uses the first and last name', () => {
        expect(getInitials('Zawadi Mfano')).toBe('ZM');
    });

    it('skips middle names', () => {
        expect(getInitials('Zawadi Akinyi Mfano')).toBe('ZM');
    });

    it('uppercases a single name', () => {
        expect(getInitials('zawadi')).toBe('Z');
    });

    it('ignores extra whitespace', () => {
        expect(getInitials('  Zawadi   Mfano  ')).toBe('ZM');
    });

    it('returns an empty string for an empty name', () => {
        expect(getInitials('   ')).toBe('');
    });
});
