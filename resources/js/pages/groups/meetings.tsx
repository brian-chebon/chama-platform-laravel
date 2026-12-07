import { Form, Head, Link, usePage } from '@inertiajs/react';
import MeetingController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MeetingController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Translate } from '@/hooks/use-trans';
import { useTrans } from '@/hooks/use-trans';
import { meetingTime } from '@/lib/meetings';
import { show } from '@/routes/groups/meetings';
import type { Money } from '@/types';

export type Meeting = {
    id: string;
    title: string;
    scheduled_at: string;
    location: string | null;
    agenda: string | null;
    status: 'scheduled' | 'held' | 'cancelled';
    closed_at: string | null;
    cancel_reason: string | null;
    counts: Record<'present' | 'late' | 'absent' | 'apology', number>;
    my_attendance: AttendanceStatus | null;
    /** On the meeting day while it is open (SPEC §9 live mode); null otherwise. */
    live: {
        day: string;
        members: number;
        collected: Money;
        payments: number;
    } | null;
    attendance?: {
        member: { id: string; member_no: string; name: string };
        status: AttendanceStatus;
        arrived_at: string | null;
        note: string | null;
    }[];
    minutes: {
        status: 'draft' | 'reviewed' | 'published';
        body: string;
        resolutions: string[];
        published_at: string | null;
    } | null;
};

export type AttendanceStatus = 'present' | 'late' | 'absent' | 'apology';

export function attendanceLabel(status: AttendanceStatus, t: Translate) {
    switch (status) {
        case 'present':
            return t('Present');
        case 'late':
            return t('Late');
        case 'absent':
            return t('Absent');
        case 'apology':
            return t('Apology');
    }
}

export function meetingStatusLabel(status: Meeting['status'], t: Translate) {
    switch (status) {
        case 'scheduled':
            return t('Scheduled');
        case 'held':
            return t('Held');
        case 'cancelled':
            return t('Cancelled');
    }
}

type Props = {
    upcoming: Meeting[];
    past: Meeting[];
    canSchedule: boolean;
    timezone: string;
};

export default function Meetings({
    upcoming,
    past,
    canSchedule,
    timezone,
}: Props) {
    const { currentGroup, locale } = usePage().props;
    const t = useTrans();

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;
    const row = (meeting: Meeting) => (
        <li key={meeting.id}>
            <Link
                href={show({ group, meeting: meeting.id })}
                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 hover:bg-muted/50"
            >
                <span>
                    <span className="font-medium">{meeting.title}</span>
                    <span className="ml-2 text-muted-foreground">
                        {meetingTime(meeting.scheduled_at, timezone, locale)}
                    </span>
                </span>
                <span className="flex items-center gap-2">
                    {meeting.my_attendance && (
                        <Badge variant="outline">
                            {attendanceLabel(meeting.my_attendance, t)}
                        </Badge>
                    )}
                    {meeting.minutes?.status === 'published' && (
                        <Badge variant="secondary">{t('Minutes')}</Badge>
                    )}
                    <Badge
                        variant={
                            meeting.status === 'held' ? 'default' : 'secondary'
                        }
                    >
                        {meetingStatusLabel(meeting.status, t)}
                    </Badge>
                </span>
            </Link>
        </li>
    );

    return (
        <>
            <Head title={t('Meetings')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Meetings')}
                    description={t(
                        'Attendance is marked by an official. Closing a meeting fines absences and late arrivals under the group’s rules; an apology is never fined.',
                    )}
                />

                <section className="space-y-2">
                    <Heading variant="small" title={t('Upcoming')} />
                    {upcoming.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('No meeting is planned.')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {upcoming.map(row)}
                        </ul>
                    )}
                </section>

                {canSchedule && (
                    <details className="rounded-xl border p-4">
                        <summary className="cursor-pointer text-sm font-medium">
                            {t('Schedule a meeting')}
                        </summary>
                        <Form
                            {...MeetingController.store.form(group)}
                            className="mt-4 grid gap-3 sm:grid-cols-2"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label htmlFor="title">
                                            {t('Title')}
                                        </Label>
                                        <Input
                                            id="title"
                                            name="title"
                                            required
                                            maxLength={120}
                                        />
                                        <InputError message={errors.title} />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="scheduled_at">
                                            {t('Date and time')}
                                        </Label>
                                        <Input
                                            id="scheduled_at"
                                            name="scheduled_at"
                                            type="datetime-local"
                                            required
                                        />
                                        <InputError
                                            message={errors.scheduled_at}
                                        />
                                    </div>
                                    <div className="grid gap-1 sm:col-span-2">
                                        <Label htmlFor="location">
                                            {t('Where')}
                                        </Label>
                                        <Input
                                            id="location"
                                            name="location"
                                            maxLength={120}
                                        />
                                    </div>
                                    <div className="grid gap-1 sm:col-span-2">
                                        <Label htmlFor="agenda">
                                            {t('Agenda')}
                                        </Label>
                                        <textarea
                                            id="agenda"
                                            name="agenda"
                                            rows={4}
                                            maxLength={5000}
                                            className="rounded-md border border-input bg-transparent p-2 text-sm shadow-xs"
                                        />
                                    </div>
                                    <InputError message={errors.meeting} />
                                    <Button
                                        disabled={processing}
                                        className="justify-self-start"
                                    >
                                        {t('Schedule')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </details>
                )}

                <section className="space-y-2">
                    <Heading variant="small" title={t('Past and cancelled')} />
                    {past.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('No meetings yet.')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {past.map(row)}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

Meetings.layout = { groupSection: 'meetings' };
