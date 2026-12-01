import { describe, expect, it } from 'vite-plus/test';
import { roleLabel, statusLabel } from '@/lib/labels';

describe('labels', () => {
    it('turns API values into English labels', () => {
        expect(roleLabel('chairperson')).toBe('Chairperson');
        expect(statusLabel('suspended')).toBe('Suspended');
    });

    it('passes an unknown value through', () => {
        expect(roleLabel('auditor')).toBe('auditor');
    });
});
