import type { Money } from '@/types';

/**
 * The server formats money ("KES 1,234.50", SPEC §5); pages only pick a tone from the sign.
 */
export function moneyTone(money: Money): string {
    if (money.minor < 0) {
        return 'text-destructive';
    }

    return money.minor === 0 ? 'text-muted-foreground' : '';
}
