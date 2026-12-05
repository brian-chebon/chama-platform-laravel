import { Link, usePage } from '@inertiajs/react';
import {
    Bell,
    BookOpen,
    CalendarDays,
    ScrollText,
    ChartColumn,
    Gavel,
    HandCoins,
    House,
    Landmark,
    LayoutGrid,
    RefreshCw,
    Scale,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { GroupSwitcher } from '@/components/group-switcher';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useTrans } from '@/hooks/use-trans';
import { dashboard } from '@/routes';
import { index as notifications } from '@/routes/notifications';
import { show } from '@/routes/groups';
import { index as contributions } from '@/routes/groups/contributions';
import { index as fines } from '@/routes/groups/fines';
import { index as loans } from '@/routes/groups/loans';
import { index as meetings } from '@/routes/groups/meetings';
import { index as merryGoRound } from '@/routes/groups/merry-go-round';
import { index as members } from '@/routes/groups/members';
import { index as auditLog } from '@/routes/groups/audit-log';
import { index as reconciliation } from '@/routes/groups/reconciliation';
import { index as reports } from '@/routes/groups/reports';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { currentGroup, unreadNotifications } = usePage().props;
    const t = useTrans();

    const footerNavItems: NavItem[] = [
        {
            title:
                unreadNotifications > 0
                    ? t('Notifications (:count)', {
                          count: unreadNotifications,
                      })
                    : t('Notifications'),
            href: notifications(),
            icon: Bell,
        },
        {
            title: t('API docs'),
            href: '/docs',
            icon: BookOpen,
        },
    ];

    const mainNavItems: NavItem[] = currentGroup
        ? [
              { title: t('Home'), href: show(currentGroup.id), icon: House },
              {
                  title: t('Members'),
                  href: members(currentGroup.id),
                  icon: Users,
              },
              {
                  title: t('Contributions'),
                  href: contributions(currentGroup.id),
                  icon: HandCoins,
              },
              {
                  title: t('Fines'),
                  href: fines(currentGroup.id),
                  icon: Gavel,
              },
              {
                  title: t('Loans'),
                  href: loans(currentGroup.id),
                  icon: Landmark,
              },
              {
                  title: t('Merry-go-round'),
                  href: merryGoRound(currentGroup.id),
                  icon: RefreshCw,
              },
              {
                  title: t('Meetings'),
                  href: meetings(currentGroup.id),
                  icon: CalendarDays,
              },
              // Reconciliation is the officials' work (SPEC §10).
              ...(currentGroup.is_official
                  ? [
                        {
                            title: t('Reports'),
                            href: reports(currentGroup.id),
                            icon: ChartColumn,
                        },
                        {
                            title: t('Reconciliation'),
                            href: reconciliation(currentGroup.id),
                            icon: Scale,
                        },
                        {
                            title: t('Audit log'),
                            href: auditLog(currentGroup.id),
                            icon: ScrollText,
                        },
                    ]
                  : []),
          ]
        : [{ title: t('Dashboard'), href: dashboard(), icon: LayoutGrid }];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <GroupSwitcher />
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
