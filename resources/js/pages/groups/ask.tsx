import { Form, Head, router, usePage } from '@inertiajs/react';
import AskController from '@/actions/App/Http/Controllers/Web/Groups/AskController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLive } from '@/hooks/use-live';
import { useTrans } from '@/hooks/use-trans';

type Citation = {
    kind: 'document' | 'minutes';
    id: string;
    title: string;
    cited_text: string;
};

type Question = {
    id: string;
    question: string;
    status: 'queued' | 'ready' | 'refused' | 'failed';
    answer: string | null;
    citations: Citation[];
    problem: string | null;
    sources_left_out: number;
    asked_at: string | null;
};

type Props = {
    enabled: boolean;
    remaining: number;
    maxLength: number;
    questions: Question[];
};

/**
 * Ask (SPEC §20a): a member asks the group's records a question. The answer is made in the background from the
 * documents and the last year's published minutes; AiAnswerReady on the person's own channel brings it in, with the
 * passages it quotes so they can check it.
 */
export default function Ask({
    enabled,
    remaining,
    maxLength,
    questions,
}: Props) {
    const { currentGroup, auth, locale } = usePage().props;
    const t = useTrans();
    const when = new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

    useLive(auth?.user ? `user.${auth.user.id}` : null, ['AiAnswerReady'], () =>
        router.reload({ only: ['questions', 'remaining'] }),
    );

    if (!currentGroup) {
        return null;
    }

    const waiting = questions.some((q) => q.status === 'queued');

    return (
        <>
            <Head title={t('Ask the records')} />
            <div className="flex max-w-3xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Ask the records')}
                    description={t(
                        "Ask about the group's constitution, by-laws or the last year's minutes. The answer quotes them, so you can check it. Only you see your questions.",
                    )}
                />

                {!enabled ? (
                    <p className="text-sm text-muted-foreground">
                        {t('AI is not turned on for this group.')}
                    </p>
                ) : (
                    <Form
                        {...AskController.store.form(currentGroup.id)}
                        resetOnSuccess
                        options={{ preserveScroll: true }}
                        className="space-y-3 rounded-xl border p-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="question">
                                        {t('Your question')}
                                    </Label>
                                    <textarea
                                        id="question"
                                        name="question"
                                        rows={3}
                                        maxLength={maxLength}
                                        required
                                        placeholder={t(
                                            'For example: how much can I borrow?',
                                        )}
                                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                    />
                                    <InputError message={errors.question} />
                                </div>
                                <div className="flex flex-wrap items-center gap-3">
                                    <Button
                                        disabled={
                                            processing ||
                                            waiting ||
                                            remaining <= 0
                                        }
                                    >
                                        {t('Send question')}
                                    </Button>
                                    <span className="text-xs text-muted-foreground">
                                        {t(
                                            'Answers come from the records only, and can be wrong: check the quotes.',
                                        )}
                                    </span>
                                </div>
                            </>
                        )}
                    </Form>
                )}

                <ul className="space-y-4">
                    {questions.map((q) => (
                        <li
                            key={q.id}
                            className="space-y-2 rounded-xl border p-4"
                        >
                            <p className="font-medium">{q.question}</p>
                            {q.asked_at && (
                                <p className="text-xs text-muted-foreground">
                                    {when.format(new Date(q.asked_at))}
                                </p>
                            )}
                            {q.status === 'queued' && (
                                <p
                                    className="text-sm text-muted-foreground"
                                    role="status"
                                >
                                    {t('Looking through the records…')}
                                </p>
                            )}
                            {(q.status === 'refused' ||
                                q.status === 'failed') && (
                                <p
                                    className="text-sm text-destructive"
                                    role="status"
                                >
                                    {q.problem}
                                </p>
                            )}
                            {q.status === 'ready' && (
                                <>
                                    <p className="text-sm whitespace-pre-line">
                                        {q.answer}
                                    </p>
                                    {q.citations.length > 0 && (
                                        <div className="space-y-2">
                                            <p className="text-xs font-medium text-muted-foreground">
                                                {t('From the records')}
                                            </p>
                                            {q.citations.map((c, i) => (
                                                <figure
                                                    key={`${c.id}-${i}`}
                                                    className="border-l-2 pl-3 text-sm"
                                                >
                                                    <blockquote className="whitespace-pre-line">
                                                        {c.cited_text}
                                                    </blockquote>
                                                    <figcaption className="text-xs text-muted-foreground">
                                                        {c.title}
                                                    </figcaption>
                                                </figure>
                                            ))}
                                        </div>
                                    )}
                                    {q.sources_left_out > 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'Some older records were too long to include in this answer.',
                                            )}
                                        </p>
                                    )}
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

Ask.layout = { groupSection: 'ask' };
