import { usePage } from '@inertiajs/react';
import { DemoBanner } from '@/components/demo-banner';
import type { Translate } from '@/hooks/use-trans';
import { useTrans } from '@/hooks/use-trans';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { overview, show } from '@/routes/groups';
import { index as ask } from '@/routes/groups/ask';
import { index as contributions } from '@/routes/groups/contributions';
import { index as documents } from '@/routes/groups/documents';
import { index as fines } from '@/routes/groups/fines';
import { index as loans } from '@/routes/groups/loans';
import { index as meetings } from '@/routes/groups/meetings';
import { index as merryGoRound } from '@/routes/groups/merry-go-round';
import { index as members } from '@/routes/groups/members';
import { index as approvals } from '@/routes/groups/approvals';
import { index as auditLog } from '@/routes/groups/audit-log';
import { index as reconciliation } from '@/routes/groups/reconciliation';
import { index as reports } from '@/routes/groups/reports';
import type { BreadcrumbItem, CurrentGroup } from '@/types';

/** A page inside a group names its section; the layout builds the breadcrumbs from the current group. */
export type GroupSection =
    | 'home'
    | 'members'
    | 'contributions'
    | 'fines'
    | 'loans'
    | 'merry-go-round'
    | 'meetings'
    | 'documents'
    | 'ask'
    | 'reconciliation'
    | 'reports'
    | 'overview'
    | 'approvals'
    | 'audit-log';

function groupBreadcrumbs(
    group: CurrentGroup,
    section: GroupSection,
    t: Translate,
): BreadcrumbItem[] {
    const home = { title: group.name, href: show(group.id) };

    switch (section) {
        case 'members':
            return [home, { title: t('Members'), href: members(group.id) }];
        case 'contributions':
            return [
                home,
                { title: t('Contributions'), href: contributions(group.id) },
            ];
        case 'loans':
            return [home, { title: t('Loans'), href: loans(group.id) }];
        case 'merry-go-round':
            return [
                home,
                { title: t('Merry-go-round'), href: merryGoRound(group.id) },
            ];
        case 'fines':
            return [home, { title: t('Fines'), href: fines(group.id) }];
        case 'meetings':
            return [home, { title: t('Meetings'), href: meetings(group.id) }];
        case 'ask':
            return [home, { title: t('Ask the records'), href: ask(group.id) }];
        case 'documents':
            return [home, { title: t('Documents'), href: documents(group.id) }];
        case 'audit-log':
            return [home, { title: t('Audit log'), href: auditLog(group.id) }];
        case 'reports':
            return [home, { title: t('Reports'), href: reports(group.id) }];
        case 'overview':
            return [home, { title: t('Overview'), href: overview(group.id) }];
        case 'approvals':
            return [home, { title: t('Approvals'), href: approvals(group.id) }];
        case 'reconciliation':
            return [
                home,
                { title: t('Reconciliation'), href: reconciliation(group.id) },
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
    const t = useTrans();
    const crumbs =
        currentGroup && groupSection
            ? groupBreadcrumbs(currentGroup, groupSection, t)
            : breadcrumbs;

    return (
        <AppLayoutTemplate breadcrumbs={crumbs}>
            <DemoBanner />
            {children}
        </AppLayoutTemplate>
    );
}
