import { Form, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import MinutesSummaryController from '@/actions/App/Http/Controllers/Web/Groups/Meetings/MinutesSummaryController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLive } from '@/hooks/use-live';
import { useTrans } from '@/hooks/use-trans';

type Bilingual = { en: string; sw: string };

export type MinutesSummary = {
    id: string;
    meeting_id: string;
    status: 'queued' | 'ready' | 'refused' | 'failed';
    stale: boolean;
    summary: {
        summary: Bilingual;
        decisions: Bilingual[];
        action_items: { task: Bilingual; owner: string; due: string }[];
        amounts: { amount_kes: number; about: Bilingual }[];
    } | null;
    as_minutes: { body: string; resolutions: string[] } | null;
    problem: string | null;
};

export type AiPanel = {
    enabled: boolean;
    remaining: number;
    cap: number;
    summary: MinutesSummary | null;
};

type Props = {
    group: string;
    meetingId: string;
    ai: AiPanel;
    hasNotes: boolean;
    /** Puts the summary into the minutes editor, for the official to check and save. */
    onUse: (minutes: { body: string; resolutions: string[] }) => void;
};

/**
 * The AI summary of the meeting's notes (SPEC §20b), for officials: ask for it, see it when MinutesSummaryReady
 * arrives, and copy it into the draft. It is never published by itself: the secretary reviews the minutes as usual.
 */
export default function MinutesAiSummary({
    group,
    meetingId,
    ai,
    hasNotes,
    onUse,
}: Props) {
    const t = useTrans();
    const { auth, locale } = usePage().props;
    const [language, setLanguage] = useState<'en' | 'sw'>(
        locale === 'sw' ? 'sw' : 'en',
    );
    const summary = ai.summary;

    useLive<{ meeting_id?: string }>(
        auth?.user ? `user.${auth.user.id}` : null,
        ['MinutesSummaryReady'],
        (_event, payload) => {
            if (payload.meeting_id === meetingId) {
                router.reload({ only: ['ai'] });
            }
        },
    );

    if (!ai.enabled) {
        return null;
    }

    const content = summary?.status === 'ready' ? summary.summary : null;

    return (
        <div className="space-y-3 rounded-lg border p-3">
            <Heading
                variant="small"
                title={t('AI summary')}
                description={t(
                    'Made from the saved notes: decisions, action items and amounts, in English and Kiswahili. Check it before you use it.',
                )}
            />
            <Form
                {...MinutesSummaryController.form({
                    group,
                    meeting: meetingId,
                })}
                options={{ preserveScroll: true }}
                className="flex flex-wrap items-center gap-2"
            >
                {({ processing, errors }) => (
                    <>
                        <Button
                            size="sm"
                            variant="secondary"
                            disabled={
                                processing ||
                                !hasNotes ||
                                ai.remaining <= 0 ||
                                summary?.status === 'queued'
                            }
                        >
                            {summary && summary.status !== 'queued'
                                ? t('Summarise again')
                                : t('Summarise with AI')}
                        </Button>
                        <span className="text-xs text-muted-foreground">
                            {hasNotes
                                ? t(':left of :cap AI tokens left this month', {
                                      left: ai.remaining.toLocaleString(locale),
                                      cap: ai.cap.toLocaleString(locale),
                                  })
                                : t('Save the notes as a draft first.')}
                        </span>
                        <InputError message={errors.meeting} />
                    </>
                )}
            </Form>

            {summary?.status === 'queued' && (
                <p className="text-sm text-muted-foreground" role="status">
                    {t('Making the summary…')}
                </p>
            )}
            {(summary?.status === 'refused' ||
                summary?.status === 'failed') && (
                <p className="text-sm text-destructive" role="status">
                    {summary.problem}
                </p>
            )}
            {content && summary?.as_minutes && (
                <div className="space-y-2 text-sm">
                    <div className="flex flex-wrap items-center gap-2">
                        {summary.stale && (
                            <Badge variant="secondary">
                                {t('The notes changed after this was made')}
                            </Badge>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                setLanguage(language === 'en' ? 'sw' : 'en')
                            }
                        >
                            {language === 'en'
                                ? t('Show in Kiswahili')
                                : t('Show in English')}
                        </Button>
                    </div>
                    <p>{content.summary[language]}</p>
                    {content.decisions.length > 0 && (
                        <>
                            <p className="font-medium">{t('Decisions')}</p>
                            <ul className="list-disc pl-6">
                                {content.decisions.map((d, i) => (
                                    <li key={i}>{d[language]}</li>
                                ))}
                            </ul>
                        </>
                    )}
                    {content.action_items.length > 0 && (
                        <>
                            <p className="font-medium">{t('Action items')}</p>
                            <ul className="list-disc pl-6">
                                {content.action_items.map((a, i) => (
                                    <li key={i}>
                                        {a.task[language]}
                                        {[a.owner, a.due]
                                            .filter(Boolean)
                                            .join(', ') &&
                                            ` (${[a.owner, a.due].filter(Boolean).join(', ')})`}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                    {content.amounts.length > 0 && (
                        <>
                            <p className="font-medium">
                                {t('Amounts mentioned')}
                            </p>
                            <ul className="list-disc pl-6">
                                {content.amounts.map((a, i) => (
                                    <li key={i}>
                                        KES{' '}
                                        {a.amount_kes.toLocaleString(locale)}:{' '}
                                        {a.about[language]}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                    <Button
                        size="sm"
                        onClick={() => onUse(summary.as_minutes!)}
                    >
                        {t('Use in the minutes')}
                    </Button>
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'This fills the editor below. Edit it and save the draft; the secretary reviews it before members see it.',
                        )}
                    </p>
                </div>
            )}
        </div>
    );
}
