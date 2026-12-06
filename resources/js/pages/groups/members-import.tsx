import { Form, Head, Link, usePage } from '@inertiajs/react';
import MemberImportController from '@/actions/App/Http/Controllers/Web/Groups/MemberImportController';
import MemberImportTemplateController from '@/actions/App/Http/Controllers/Web/Groups/MemberImportTemplateController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { index as membersIndex } from '@/routes/groups/members';

type Props = {
    maxRows: number;
    canBringInSavings: boolean;
    today: string;
};

/**
 * Members → Import from a spreadsheet (SPEC §19). The whole file is checked first: if any line is wrong, nothing is
 * imported and every problem is listed here by line.
 */
export default function MembersImport({
    maxRows,
    canBringInSavings,
    today,
}: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;

    return (
        <>
            <Head title={t('Import members')} />
            <div className="flex max-w-2xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Import members')}
                    description={t(
                        'From a spreadsheet (Excel .xlsx or CSV), with up to :max members. Everyone in it is invited, as if added one by one, and gets a text.',
                        { max: maxRows },
                    )}
                />

                <div className="space-y-2 text-sm">
                    <p>
                        {t(
                            'The first line names the columns: name, phone and, if you like, opening_savings (what each member has saved so far, in shillings).',
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        {canBringInSavings
                            ? t(
                                  'Opening savings are recorded as cash with you, the treasurer, on the day you choose.',
                              )
                            : t(
                                  'Only the treasurer can bring in opening savings. Leave that column empty, or ask the treasurer to import the file.',
                              )}
                    </p>
                    <a
                        href={MemberImportTemplateController.url(group)}
                        className="underline underline-offset-4"
                    >
                        {t('Download a template')}
                    </a>
                </div>

                <Form
                    {...MemberImportController.store.form(group)}
                    className="space-y-4 rounded-xl border p-4"
                >
                    {({ processing, errors }) => {
                        const rowErrors = Object.entries(errors)
                            .filter(([key]) => key.startsWith('rows.'))
                            .sort(
                                ([a], [b]) =>
                                    Number(a.slice(5)) - Number(b.slice(5)),
                            );

                        return (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="file">{t('File')}</Label>
                                    <Input
                                        id="file"
                                        name="file"
                                        type="file"
                                        accept=".csv,text/csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                        required
                                    />
                                    <InputError message={errors.file} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="as_of">
                                        {t('Savings brought in on')}
                                    </Label>
                                    <Input
                                        id="as_of"
                                        name="as_of"
                                        type="date"
                                        max={today}
                                        defaultValue={today}
                                        required
                                    />
                                    <InputError message={errors.as_of} />
                                </div>

                                {rowErrors.length > 0 && (
                                    <div role="alert" className="space-y-1">
                                        <p className="text-sm font-medium text-destructive">
                                            {t(
                                                'Nothing was imported. Fix these lines and try again:',
                                            )}
                                        </p>
                                        <ul className="list-disc pl-5 text-sm text-destructive">
                                            {rowErrors.map(([key, message]) => (
                                                <li key={key}>{message}</li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                <div className="flex items-center gap-4">
                                    <Button disabled={processing}>
                                        {t('Import')}
                                    </Button>
                                    <Link
                                        href={membersIndex.url(group)}
                                        className="text-sm underline underline-offset-4"
                                    >
                                        {t('Back to members')}
                                    </Link>
                                </div>
                            </>
                        );
                    }}
                </Form>
            </div>
        </>
    );
}

MembersImport.layout = { groupSection: 'members' };
