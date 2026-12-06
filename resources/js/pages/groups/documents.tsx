import { Form, Head, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import DocumentController from '@/actions/App/Http/Controllers/Web/Groups/DocumentController';
import DocumentDownloadController from '@/actions/App/Http/Controllers/Web/Groups/DocumentDownloadController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';

type DocumentVersion = {
    id: string;
    kind: string;
    kind_label: string;
    title: string;
    version: number;
    filename: string;
    size_bytes: number;
    readable: boolean;
    text_status: 'pending' | 'ready' | 'unreadable';
    uploaded_by?: string | null;
    uploaded_at: string | null;
};

type Props = {
    documents: (DocumentVersion & { older: DocumentVersion[] })[];
    canUpload: boolean;
    demoLogin: boolean;
    kinds: { value: string; label: string }[];
    maxKb: number;
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

function size(bytes: number): string {
    return bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/**
 * Documents (SPEC §9): the constitution, by-laws and others for every member, each downloadable in any version.
 * Officials upload; a file with a title already used becomes its next version. The text is read for the AI, which
 * can't read a scanned PDF.
 */
export default function Documents({
    documents,
    canUpload,
    demoLogin,
    kinds,
    maxKb,
}: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();
    const when = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;
    const details = (d: DocumentVersion) =>
        [
            t('Version :version', { version: d.version }),
            size(d.size_bytes),
            d.uploaded_at ? when.format(new Date(d.uploaded_at)) : null,
            d.uploaded_by ?? null,
        ]
            .filter(Boolean)
            .join(' · ');

    return (
        <>
            <Head title={t('Documents')} />
            <div className="flex max-w-3xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Documents')}
                    description={t(
                        "The group's constitution, by-laws and other papers. Every member can read and download them.",
                    )}
                />

                {documents.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('No documents yet.')}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {documents.map((d) => (
                            <li key={d.id} className="space-y-2 p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="flex items-start gap-3">
                                        <FileText
                                            className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                            aria-hidden
                                        />
                                        <div>
                                            <p className="font-medium">
                                                {d.title}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {d.kind_label} · {details(d)}
                                            </p>
                                            {d.text_status === 'unreadable' && (
                                                <p className="text-sm text-muted-foreground">
                                                    {t(
                                                        'The AI cannot read this file (a scanned page has no text). Upload a PDF made from the typed document, or a text file.',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                    <a
                                        href={DocumentDownloadController.url({
                                            group,
                                            document: d.id,
                                        })}
                                        className="text-sm underline underline-offset-4"
                                    >
                                        {t('Download')}
                                    </a>
                                </div>
                                {d.older.length > 0 && (
                                    <details className="pl-8 text-sm">
                                        <summary className="cursor-pointer text-muted-foreground">
                                            {t('Older versions (:count)', {
                                                count: d.older.length,
                                            })}
                                        </summary>
                                        <ul className="mt-2 space-y-1">
                                            {d.older.map((o) => (
                                                <li key={o.id}>
                                                    <a
                                                        href={DocumentDownloadController.url(
                                                            {
                                                                group,
                                                                document: o.id,
                                                            },
                                                        )}
                                                        className="underline underline-offset-4"
                                                    >
                                                        {details(o)}
                                                    </a>
                                                </li>
                                            ))}
                                        </ul>
                                    </details>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {demoLogin && (
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Uploads are off in the demo: every visitor shares these logins and would see the file.',
                        )}
                    </p>
                )}

                {canUpload && (
                    <Form
                        {...DocumentController.store.form(group)}
                        resetOnSuccess
                        className="space-y-4 rounded-xl border p-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <h2 className="font-medium">
                                    {t('Upload a document')}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'PDF, text or Markdown, up to :mb MB. Using a title that already exists saves a new version; the old one stays.',
                                        { mb: Math.round(maxKb / 1024) },
                                    )}
                                </p>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="document-kind">
                                            {t('Kind')}
                                        </Label>
                                        <select
                                            id="document-kind"
                                            name="kind"
                                            className={selectClass}
                                        >
                                            {kinds.map((k) => (
                                                <option
                                                    key={k.value}
                                                    value={k.value}
                                                >
                                                    {k.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.kind} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="document-title">
                                            {t('Title')}
                                        </Label>
                                        <Input
                                            id="document-title"
                                            name="title"
                                            maxLength={120}
                                            list="document-titles"
                                            required
                                        />
                                        <datalist id="document-titles">
                                            {documents.map((d) => (
                                                <option
                                                    key={d.id}
                                                    value={d.title}
                                                />
                                            ))}
                                        </datalist>
                                        <InputError message={errors.title} />
                                    </div>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="document-file">
                                        {t('File')}
                                    </Label>
                                    <Input
                                        id="document-file"
                                        name="file"
                                        type="file"
                                        accept=".pdf,.txt,.md,application/pdf,text/plain,text/markdown"
                                        required
                                    />
                                    <InputError message={errors.file} />
                                </div>
                                <Button disabled={processing}>
                                    {t('Upload')}
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}

Documents.layout = { groupSection: 'documents' };
