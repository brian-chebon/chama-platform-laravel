import { index as fines } from '@/routes/groups/fines';
import { index as loans } from '@/routes/groups/loans';
import { index as merryGoRound } from '@/routes/groups/merry-go-round';
import { index as reconciliation } from '@/routes/groups/reconciliation';

/** Where an official decides each kind of two-official request on the web (SPEC §1). */
export function approvalHref(action: string, group: string): string | null {
    switch (action) {
        case 'loan_approval':
        case 'loan_write_off':
            return loans(group).url;
        case 'mgr_payout':
            return merryGoRound(group).url;
        case 'fine_waiver':
            return fines(group).url;
        case 'receipt_allocation':
        case 'issue_resolution':
            return reconciliation(group).url;
        default:
            return null;
    }
}
