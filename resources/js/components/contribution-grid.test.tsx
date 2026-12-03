import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import { ContributionGrid } from '@/components/contribution-grid';
import type { GridRow } from '@/components/contribution-grid';
import type { GridCell, Money } from '@/types';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { locale: 'en', translations: {} } }),
}));

const kes = (minor: number): Money => ({
    minor,
    currency: 'KES',
    formatted: `KES ${(minor / 100).toLocaleString('en-KE', { minimumFractionDigits: 2 })}`,
});

const cell = (
    status: GridCell['status'],
    covered: number,
    expected = 100_000,
): GridCell => ({
    status,
    covered: kes(covered),
    expected: kes(status === 'none' ? 0 : expected),
});

const row = (
    id: string,
    name: string,
    cells: GridCell[],
    arrears: number,
): GridRow => ({
    member: { id, member_no: id, name, status: 'active' },
    cells,
    expected: kes(400_000),
    paid: kes(400_000 - arrears),
    arrears: kes(arrears),
    advance: kes(0),
});

const rows = [
    row(
        '0001',
        'Amani Mfano',
        [cell('paid', 100_000), cell('part', 50_000), cell('unpaid', 0)],
        150_000,
    ),
    row(
        '0002',
        'Baraka Mfano',
        [cell('none', 0), cell('paid', 100_000), cell('paid', 100_000)],
        0,
    ),
];

describe('ContributionGrid', () => {
    it('names each period and says what every cell means, not only by colour', () => {
        render(
            <ContributionGrid
                due={['2026-01-05', '2026-02-05', '2026-03-05']}
                earlier={0}
                frequency="monthly"
                rows={rows}
                showTotals={false}
            />,
        );

        const headers = screen
            .getAllByRole('columnheader')
            .map((h) => h.textContent);
        expect(headers).toEqual([
            'Member',
            'Jan2026',
            'Feb2026',
            'Mar2026',
            'Paid',
            'Arrears',
        ]);
        expect(screen.getByTitle('5 January 2026')).toBeInTheDocument();

        const amani = within(screen.getByRole('row', { name: /Amani Mfano/ }));
        expect(amani.getByText('KES 1,000.00 paid')).toBeInTheDocument();
        expect(
            amani.getByText('KES 500.00 of KES 1,000.00 paid'),
        ).toBeInTheDocument();
        expect(amani.getByText('KES 1,000.00 unpaid')).toBeInTheDocument();
        expect(amani.getByText('KES 1,500.00')).toHaveClass('text-destructive');

        const baraka = within(
            screen.getByRole('row', { name: /Baraka Mfano/ }),
        );
        expect(baraka.getByText('Nothing due')).toBeInTheDocument();
        expect(baraka.getByText('Up to date')).toBeInTheDocument();
    });

    it('counts who paid each period in full, for officials', () => {
        render(
            <ContributionGrid
                due={['2026-01-05', '2026-02-05', '2026-03-05']}
                earlier={0}
                frequency="monthly"
                rows={rows}
                showTotals
            />,
        );

        const totals = within(
            screen.getByRole('row', { name: /Paid in full/ }),
        );
        expect(totals.getAllByRole('cell').map((c) => c.textContent)).toEqual([
            '1/1',
            '1/2',
            '1/2',
            '',
        ]);
    });

    it('says when older periods are counted but not shown', () => {
        render(
            <ContributionGrid
                due={['2026-03-30', '2026-04-06']}
                earlier={12}
                frequency="weekly"
                rows={rows}
                showTotals={false}
            />,
        );

        expect(
            screen.getByText(
                'Showing the last 2 periods. Paid and Arrears also count the 12 before them.',
            ),
        ).toBeInTheDocument();
        expect(screen.getByTitle('30 March 2026')).toHaveTextContent('30Mar');
    });

    it('says when nothing is due yet', () => {
        render(
            <ContributionGrid
                due={[]}
                earlier={0}
                frequency="monthly"
                rows={[]}
                showTotals
            />,
        );

        expect(
            screen.getByText('No period of this schedule is due yet.'),
        ).toBeInTheDocument();
    });
});
