import { usePage } from '@inertiajs/react';
import { DemoBanner } from '@/components/demo-banner';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { show } from '@/routes/groups';
import { index as contributions } from '@/routes/groups/contributions';
import { index as members } from '@/routes/groups/members';
import type { BreadcrumbItem, CurrentGroup } from '@/types';

/** A page inside a group names its section; the layout builds the breadcrumbs from the current group. */
export type GroupSection = 'home' | 'members' | 'contributions';

function groupBreadcrumbs(
    group: CurrentGroup,
    section: GroupSection,
): BreadcrumbItem[] {
    const home = { title: group.name, href: show(group.id) };

    switch (section) {
        case 'members':
            return [home, { title: 'Members', href: members(group.id) }];
        case 'contributions':
            return [
                home,
                { title: 'Contributions', href: contributions(group.id) },
            ];
        default:
            return [home];
    }
}

export default function AppLayout({
    breadcrumbs = [],
    groupSection,
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    groupSection?: GroupSection;
    children: React.ReactNode;
}) {
    const { currentGroup } = usePage().props;
    const crumbs =
        currentGroup && groupSection
            ? groupBreadcrumbs(currentGroup, groupSection)
            : breadcrumbs;

    return (
        <AppLayoutTemplate breadcrumbs={crumbs}>
            <DemoBanner />
            {children}
        </AppLayoutTemplate>
    );
}
