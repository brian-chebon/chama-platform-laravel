import { Form, Head, Link, usePage } from '@inertiajs/react';
import ContributionImportController from '@/actions/App/Http/Controllers/Web/Groups/ContributionImportController';
import ContributionImportTemplateController from '@/actions/App/Http/Controllers/Web/Groups/ContributionImportTemplateController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { index as contributionsIndex } from '@/routes/groups/contributions';

type Props = {
    maxRows: number;
};

/**
 * Contributions → Import past contributions (SPEC §19), for the treasurer. The whole file is checked first: if any
 * line is wrong, nothing is recorded and every problem is listed here by line.
 */
export default function ContributionsImport({ maxRows }: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;

    return (
        <>
            <Head title={t('Import past contributions')} />
            <div className="flex max-w-2xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Import past contributions')}
                    description={t(
                        'From a spreadsheet (Excel .xlsx or CSV), with up to :max rows: the records a group keeps before it moves here. Each row is recorded as you would record it by hand, on its own date, and nobody gets a text.',
                        { max: maxRows },
                    )}
                />

                <div className="space-y-2 text-sm">
                    <p>
                        {t(
                            'The first line names the columns: member_no (or phone), schedule, amount, received_on (2026-03-31 or 31/03/2026) and, if you like, method (cash or mpesa; cash when empty).',
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        {t(
                            'The money is booked as received on each date: cash with you, or the paybill for M-Pesa. Importing the same file again records nothing twice.',
                        )}
                    </p>
                    <a
                        href={ContributionImportTemplateController.url(group)}
                        className="underline underline-offset-4"
                    >
                        {t('Download a template')}
                    </a>
                </div>

                <Form
                    {...ContributionImportController.store.form(group)}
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
                                        href={contributionsIndex.url(group)}
                                        className="text-sm underline underline-offset-4"
                                    >
                                        {t('Back to contributions')}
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

ContributionsImport.layout = { groupSection: 'contributions' };
