<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/**
 * What each audited route means, in words for the audit page. An action missing here still shows, by its route name.
 */
final class AuditAction
{
    /**
     * Writes that change nothing, so they are not audited.
     */
    public const array READS = ['loan-products.quote'];

    private const array LABELS = [
        'ask.store' => 'Asked the records a question',
        'contributions.store' => 'Recorded a contribution',
        'documents.store' => 'Uploaded a document',
        'members.import.store' => 'Imported members from a spreadsheet',
        'fine-rules.store' => 'Added a fine rule',
        'fine-rules.update' => 'Changed a fine rule',
        'fines.payments.store' => 'Recorded a fine payment',
        'fines.store' => 'Charged a fine',
        'fines.waiver.store' => 'Asked to waive a fine',
        'fines.waiver.update' => 'Decided a fine waiver',
        'loan-products.store' => 'Added a loan product',
        'loan-products.update' => 'Changed a loan product',
        'loans.cancel' => 'Cancelled a loan',
        'loans.decision' => 'Decided a loan',
        'loans.disburse' => 'Paid out a loan',
        'loans.guarantee' => 'Answered a guarantee request',
        'loans.recommend' => 'Recommended a loan',
        'loans.repayments.store' => 'Recorded a loan repayment',
        'loans.store' => 'Applied for a loan',
        'loans.submit' => 'Submitted a loan',
        'meetings.attendance' => 'Marked attendance',
        'meetings.attendance.store' => 'Marked attendance',
        'meetings.cancel' => 'Cancelled a meeting',
        'meetings.close' => 'Closed a meeting',
        'meetings.minutes' => 'Saved minutes',
        'meetings.minutes.update' => 'Saved minutes',
        'meetings.minutes.publish' => 'Published minutes',
        'meetings.minutes.review' => 'Reviewed minutes',
        'meetings.minutes.summary' => 'Asked the AI to summarise minutes',
        'meetings.store' => 'Scheduled a meeting',
        'members.store' => 'Added a member',
        'merry-go-round.payout.store' => 'Asked for a merry-go-round payout',
        'merry-go-round.payout.update' => 'Decided a merry-go-round payout',
        'merry-go-round.slots.destroy' => 'Removed a merry-go-round slot',
        'merry-go-round.store' => 'Started a merry-go-round cycle',
        'merry-go-round.swaps.store' => 'Asked to swap merry-go-round slots',
        'merry-go-round.swaps.update' => 'Decided a slot swap',
        'payments.stk' => 'Started an M-Pesa payment',
        'reconciliation.allocation.store' => 'Proposed where a receipt goes',
        'reconciliation.allocation.update' => 'Decided where a receipt goes',
        'reconciliation.resolution.store' => 'Proposed how to settle a statement line',
        'reconciliation.resolution.update' => 'Decided how to settle a statement line',
        'reconciliation.runs.store' => 'Uploaded an M-Pesa statement',
        'schedules.store' => 'Added a contribution schedule',
        'sync.push' => 'Sent records made offline',
    ];

    /**
     * The route name without `api.v1.groups.` or `groups.`, and whether it came from the API.
     *
     * @return array{string, string}
     */
    public static function fromRouteName(string $name): array
    {
        foreach (['api.v1.groups.' => 'api', 'groups.' => 'web'] as $prefix => $channel) {
            if (str_starts_with($name, $prefix)) {
                return [substr($name, strlen($prefix)), $channel];
            }
        }

        return [$name, 'web'];
    }

    public static function label(string $action): string
    {
        return __(self::LABELS[$action] ?? $action);
    }

    /**
     * @return list<string>
     */
    public static function labels(): array
    {
        return array_values(array_unique(self::LABELS));
    }
}
