import type { Auth } from '@/types/auth';
import type { RealtimeSettings } from '@/lib/realtime';
import type { CurrentGroup, GroupSummaryItem } from '@/types/groups';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            demo: boolean;
            twoFactorRequired: boolean;
            unreadNotifications: number;
            locale: 'en' | 'sw';
            translations: Record<string, string>;
            groups: GroupSummaryItem[];
            currentGroup: CurrentGroup | null;
            realtime?: RealtimeSettings;
            [key: string]: unknown;
        };
    }
}
