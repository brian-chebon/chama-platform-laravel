import { Link, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { cn } from '@/lib/utils';
import { update } from '@/routes/locale';

const languages = [
    { code: 'en', label: 'English' },
    { code: 'sw', label: 'Kiswahili' },
] as const;

/**
 * Switches the web app between English and Kiswahili (SPEC §16). Each language is named in itself.
 */
export function LanguageSwitcher({ className }: { className?: string }) {
    const { locale } = usePage().props;

    return (
        <div
            className={cn('flex items-center gap-2 text-sm', className)}
            data-test="language-switcher"
        >
            <Languages className="size-4 text-muted-foreground" aria-hidden />
            {languages.map((language) => (
                <Link
                    key={language.code}
                    href={update()}
                    method="put"
                    data={{ locale: language.code }}
                    as="button"
                    preserveScroll
                    lang={language.code}
                    aria-pressed={locale === language.code}
                    className={cn(
                        'rounded px-1.5 py-0.5',
                        locale === language.code
                            ? 'bg-muted font-medium'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {language.label}
                </Link>
            ))}
        </div>
    );
}
