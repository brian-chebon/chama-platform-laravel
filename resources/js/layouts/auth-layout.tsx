import { DemoBanner } from '@/components/demo-banner';
import { LanguageSwitcher } from '@/components/language-switcher';
import { useTrans } from '@/hooks/use-trans';
import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    // Pages give the English text; it shows in English until lang/sw.json has it.
    const t = useTrans();

    return (
        <AuthLayoutTemplate
            title={title && t(title)}
            description={description && t(description)}
        >
            <DemoBanner className="rounded-md" />
            {children}
            <LanguageSwitcher className="justify-center" />
        </AuthLayoutTemplate>
    );
}
