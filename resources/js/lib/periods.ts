/**
 * A contribution period's column heading, in two short lines for a narrow column, in the page's language. Monthly
 * periods are named by month over the year ("Jan" / "2026"); weekly, fortnightly and per-meeting ones by day over
 * month ("5" / "Jan"). The due date comes as YYYY-MM-DD.
 */
export function periodHeading(
    due: string,
    frequency: string,
    locale: string,
): { top: string; bottom: string } {
    const date = utcDate(due);
    const part = (options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(intlLocale(locale), {
            ...options,
            timeZone: 'UTC',
        }).format(date);

    return frequency === 'monthly'
        ? { top: part({ month: 'short' }), bottom: part({ year: 'numeric' }) }
        : { top: part({ day: 'numeric' }), bottom: part({ month: 'short' }) };
}

/** The full due date, for screen readers and tooltips ("5 January 2026"). */
export function dueDateLabel(due: string, locale: string): string {
    return new Intl.DateTimeFormat(intlLocale(locale), {
        dateStyle: 'long',
        timeZone: 'UTC',
    }).format(utcDate(due));
}

function utcDate(due: string): Date {
    const [year, month, day] = due.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day));
}

function intlLocale(locale: string): string {
    return locale === 'sw' ? 'sw-KE' : 'en-KE';
}
