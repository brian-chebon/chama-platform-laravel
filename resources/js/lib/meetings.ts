/**
 * When a meeting is, in the group's time zone and the page's language ("Sat, 25 Apr 2026, 14:00"). The platform sends
 * ISO 8601 times in UTC; members read them as local time wherever their browser is.
 */
export function meetingTime(
    iso: string,
    timeZone: string,
    locale: string,
): string {
    return new Intl.DateTimeFormat(locale === 'sw' ? 'sw-KE' : 'en-KE', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone,
    }).format(new Date(iso));
}
