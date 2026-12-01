import { DemoBanner } from '@/components/demo-banner';
import { LanguageSwitcher } from '@/components/language-switcher';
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
    return (
        <AuthLayoutTemplate title={title} description={description}>
            <DemoBanner className="rounded-md" />
            {children}
            <LanguageSwitcher className="justify-center" />
        </AuthLayoutTemplate>
    );
}
