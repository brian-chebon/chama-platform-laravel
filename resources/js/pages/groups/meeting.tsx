import { Form, Head, router, usePage } from '@inertiajs/react';
import { useMemo, useRef } from 'react';
import MeetingAttendanceController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MeetingAttendanceController';
import MeetingCancellationController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MeetingCancellationController';
import MeetingClosureController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MeetingClosureController';
import MeetingMinutesController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MeetingMinutesController';
import MinutesPublicationController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MinutesPublicationController';
import MinutesReviewController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MinutesReviewController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import MinutesAiSummary from '@/components/minutes-ai-summary';
import type { AiPanel } from '@/components/minutes-ai-summary';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLive, useLiveStatus } from '@/hooks/use-live';
import { useTrans } from '@/hooks/use-trans';
import { meetingTime } from '@/lib/meetings';
import { debounce } from '@/lib/realtime';
import type { AttendanceStatus, Meeting } from '@/pages/groups/meetings';
import type { Money } from '@/types';
import { attendanceLabel, meetingStatusLabel } from '@/pages/groups/meetings';

type Props = {
    meeting: Meeting;
    members: { id: string; member_no: string; name: string }[];
    me: { canRun: boolean; canPublish: boolean };
    started: boolean;
    timezone: string;
    live: LiveBoard | null;
    /** Officials only (SPEC §20b). */
    ai: AiPanel | null;
};

type LiveBoard = {
    day: string;
    members: number;
    collected: Money;
    payments: number;
};

const statuses: AttendanceStatus[] = ['present', 'late', 'absent', 'apology'];

const textareaClass =
    'w-full rounded-md border border-input bg-transparent p-2 text-sm shadow-xs';

export default function MeetingPage({
    meeting,
    members,
    me,
    started,
    timezone,
    live,
    ai,
}: Props) {
    const { currentGroup, locale, errors } = usePage<{
        errors: Record<string, string>;
    }>().props;
    const t = useTrans();
    const status = useLiveStatus();
    const bodyRef = useRef<HTMLTextAreaElement>(null);
    const resolutionsRef = useRef<HTMLTextAreaElement>(null);
    const refresh = useMemo(
        () => debounce(() => router.reload({ only: ['meeting', 'live'] }), 300),
        [],
    );

    // Live mode (SPEC §9, §15): marks by other officials, the meeting closing, and cash recorded today.
    useLive<{ meeting_id?: string; received_on?: string }>(
        currentGroup ? `group.${currentGroup.id}` : null,
        ['MeetingUpdated', 'ContributionRecorded'],
        (event, payload) => {
            if (
                (event === 'MeetingUpdated' &&
                    payload.meeting_id === meeting.id) ||
                (event === 'ContributionRecorded' &&
                    live !== null &&
                    payload.received_on === live.day)
            ) {
                refresh();
            }
        },
    );

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;
    const scheduled = meeting.status === 'scheduled';
    const marks = new Map(
        (meeting.attendance ?? []).map((m) => [m.member.id, m.status]),
    );
    const minutes = meeting.minutes;

    return (
        <>
            <Head title={meeting.title} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={meeting.title}
                    description={[
                        meetingTime(meeting.scheduled_at, timezone, locale),
                        meeting.location,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                />
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <Badge
                        variant={
                            meeting.status === 'held' ? 'default' : 'secondary'
                        }
                    >
                        {meetingStatusLabel(meeting.status, t)}
                    </Badge>
                    {meeting.my_attendance && (
                        <span>
                            {t('You: :status', {
                                status: attendanceLabel(
                                    meeting.my_attendance,
                                    t,
                                ),
                            })}
                        </span>
                    )}
                    {meeting.status !== 'scheduled' && (
                        <span className="text-muted-foreground">
                            {t(
                                ':present present, :late late, :absent absent, :apology apologies',
                                meeting.counts,
                            )}
                        </span>
                    )}
                    {meeting.cancel_reason && (
                        <span className="text-muted-foreground">
                            {meeting.cancel_reason}
                        </span>
                    )}
                </div>
                <InputError message={errors.meeting} />

                {live && (
                    <section
                        aria-label={t('Live board')}
                        className="rounded-lg border p-4"
                    >
                        <div className="mb-3 flex items-center gap-2">
                            <Heading variant="small" title={t('Live board')} />
                            <Badge
                                variant={
                                    status === 'connected'
                                        ? 'default'
                                        : 'secondary'
                                }
                            >
                                {status === 'connected'
                                    ? t('Live')
                                    : status === 'off'
                                      ? t('Refresh to update')
                                      : t('Connecting…')}
                            </Badge>
                        </div>
                        <dl className="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('Here')}
                                </dt>
                                <dd className="text-2xl font-semibold">
                                    {meeting.counts.present +
                                        meeting.counts.late}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('Not marked yet')}
                                </dt>
                                <dd className="text-2xl font-semibold">
                                    {Math.max(
                                        0,
                                        live.members -
                                            Object.values(
                                                meeting.counts,
                                            ).reduce((sum, n) => sum + n, 0),
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('Collected today')}
                                </dt>
                                <dd className="text-2xl font-semibold">
                                    {live.collected.formatted}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('Payments today')}
                                </dt>
                                <dd className="text-2xl font-semibold">
                                    {live.payments}
                                </dd>
                            </div>
                        </dl>
                    </section>
                )}

                {meeting.agenda && (
                    <section className="space-y-1">
                        <Heading variant="small" title={t('Agenda')} />
                        <p className="text-sm whitespace-pre-line">
                            {meeting.agenda}
                        </p>
                    </section>
                )}

                {me.canRun && (
                    <section className="space-y-3">
                        <Heading
                            variant="small"
                            title={t('Attendance')}
                            description={
                                scheduled
                                    ? t(
                                          'Mark each member, then save. Closing the meeting marks everyone left absent and charges the fine rules.',
                                      )
                                    : t('Attendance is final.')
                            }
                        />
                        <Form
                            {...MeetingAttendanceController.store.form({
                                group,
                                meeting: meeting.id,
                            })}
                            className="space-y-3"
                        >
                            {({ processing }) => (
                                <>
                                    <table className="w-full text-sm">
                                        <thead className="text-left text-muted-foreground">
                                            <tr>
                                                <th className="py-2 font-medium">
                                                    {t('Member')}
                                                </th>
                                                {statuses.map((s) => (
                                                    <th
                                                        key={s}
                                                        className="py-2 text-center font-medium"
                                                    >
                                                        {attendanceLabel(s, t)}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {members.map((m) => (
                                                <tr
                                                    key={m.id}
                                                    className="border-t"
                                                >
                                                    <td className="py-2">
                                                        {`${m.member_no} ${m.name}`}
                                                    </td>
                                                    {statuses.map((s) => (
                                                        <td
                                                            key={s}
                                                            className="py-2 text-center"
                                                        >
                                                            <input
                                                                type="radio"
                                                                name={`marks[${m.id}]`}
                                                                value={s}
                                                                defaultChecked={
                                                                    marks.get(
                                                                        m.id,
                                                                    ) === s
                                                                }
                                                                disabled={
                                                                    !scheduled
                                                                }
                                                                aria-label={`${m.name}: ${attendanceLabel(s, t)}`}
                                                                className="size-4"
                                                            />
                                                        </td>
                                                    ))}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    {scheduled && (
                                        <Button size="sm" disabled={processing}>
                                            {t('Save attendance')}
                                        </Button>
                                    )}
                                </>
                            )}
                        </Form>
                        {scheduled && (
                            <div className="flex flex-wrap gap-2">
                                {started && (
                                    <Form
                                        {...MeetingClosureController.form({
                                            group,
                                            meeting: meeting.id,
                                        })}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                disabled={processing}
                                            >
                                                {t('Close the meeting')}
                                            </Button>
                                        )}
                                    </Form>
                                )}
                                <Form
                                    {...MeetingCancellationController.form({
                                        group,
                                        meeting: meeting.id,
                                    })}
                                    className="flex gap-2"
                                >
                                    {({ processing }) => (
                                        <>
                                            <Input
                                                name="reason"
                                                maxLength={255}
                                                placeholder={t(
                                                    'Why it is cancelled',
                                                )}
                                                aria-label={t(
                                                    'Why it is cancelled',
                                                )}
                                                className="max-w-xs"
                                            />
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                {t('Cancel the meeting')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </div>
                        )}
                    </section>
                )}

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title={t('Minutes')}
                        description={
                            minutes
                                ? minutesStatus(minutes.status, t)
                                : t('No minutes yet.')
                        }
                    />
                    {minutes && minutes.status === 'published' && (
                        <>
                            <p className="text-sm whitespace-pre-line">
                                {minutes.body}
                            </p>
                            {minutes.resolutions.length > 0 && (
                                <>
                                    <Heading
                                        variant="small"
                                        title={t('Resolutions')}
                                    />
                                    <ol className="list-decimal pl-6 text-sm">
                                        {minutes.resolutions.map((r, i) => (
                                            <li key={i}>{r}</li>
                                        ))}
                                    </ol>
                                </>
                            )}
                        </>
                    )}
                    {ai &&
                        meeting.status !== 'cancelled' &&
                        minutes?.status !== 'published' && (
                            <MinutesAiSummary
                                group={group}
                                meetingId={meeting.id}
                                ai={ai}
                                hasNotes={Boolean(minutes?.body)}
                                onUse={({ body, resolutions }) => {
                                    if (bodyRef.current) {
                                        bodyRef.current.value = body;
                                        bodyRef.current.focus();
                                    }

                                    if (resolutionsRef.current) {
                                        resolutionsRef.current.value =
                                            resolutions.join('\n');
                                    }
                                }}
                            />
                        )}
                    {me.canRun &&
                        meeting.status !== 'cancelled' &&
                        minutes?.status !== 'published' && (
                            <Form
                                {...MeetingMinutesController.update.form({
                                    group,
                                    meeting: meeting.id,
                                })}
                                className="space-y-2"
                            >
                                {({ processing, errors: formErrors }) => (
                                    <>
                                        <Label htmlFor="body">
                                            {t('Minutes')}
                                        </Label>
                                        <textarea
                                            id="body"
                                            ref={bodyRef}
                                            name="body"
                                            rows={8}
                                            required
                                            defaultValue={minutes?.body ?? ''}
                                            className={textareaClass}
                                        />
                                        <InputError message={formErrors.body} />
                                        <Label htmlFor="resolutions">
                                            {t('Resolutions, one per line')}
                                        </Label>
                                        <textarea
                                            id="resolutions"
                                            ref={resolutionsRef}
                                            name="resolutions"
                                            rows={3}
                                            defaultValue={(
                                                minutes?.resolutions ?? []
                                            ).join('\n')}
                                            className={textareaClass}
                                        />
                                        <Button size="sm" disabled={processing}>
                                            {t('Save the draft')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                    {me.canPublish && minutes?.status === 'draft' && (
                        <Form
                            {...MinutesReviewController.form({
                                group,
                                meeting: meeting.id,
                            })}
                        >
                            {({ processing }) => (
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    disabled={processing}
                                >
                                    {t('Mark reviewed')}
                                </Button>
                            )}
                        </Form>
                    )}
                    {me.canPublish && minutes?.status === 'reviewed' && (
                        <Form
                            {...MinutesPublicationController.form({
                                group,
                                meeting: meeting.id,
                            })}
                        >
                            {({ processing }) => (
                                <Button size="sm" disabled={processing}>
                                    {t('Publish to members')}
                                </Button>
                            )}
                        </Form>
                    )}
                </section>
            </div>
        </>
    );
}

function minutesStatus(
    status: 'draft' | 'reviewed' | 'published',
    t: ReturnType<typeof useTrans>,
): string {
    switch (status) {
        case 'draft':
            return t('Draft: the secretary reviews it next.');
        case 'reviewed':
            return t('Reviewed: ready to publish.');
        case 'published':
            return t('Published to every member.');
    }
}

MeetingPage.layout = { groupSection: 'meetings' };
