import type { Translate } from '@/hooks/use-trans';
import type { LoanStatus } from '@/types';

/** A rate in basis points as people say it: 150 → "1.5%". */
export function percent(bp: number): string {
    return `${(bp / 100).toLocaleString('en-KE', { maximumFractionDigits: 2 })}%`;
}

/** A savings multiple in basis points: 30000 → "3×". */
export function multiple(bp: number): string {
    return `${(bp / 10_000).toLocaleString('en-KE', { maximumFractionDigits: 2 })}×`;
}

export function statusLabel(status: LoanStatus, t: Translate): string {
    const labels: Record<LoanStatus, string> = {
        draft: t('Draft'),
        submitted: t('Waiting for a decision'),
        approved: t('Approved'),
        rejected: t('Rejected'),
        cancelled: t('Withdrawn'),
        active: t('Being repaid'),
        repaid: t('Repaid'),
        defaulted: t('Defaulted'),
        written_off: t('Written off'),
    };

    return labels[status];
}

export function statusVariant(
    status: LoanStatus,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'active':
        case 'approved':
            return 'default';
        case 'submitted':
        case 'draft':
            return 'secondary';
        case 'defaulted':
        case 'rejected':
        case 'written_off':
            return 'destructive';
        default:
            return 'outline';
    }
}
