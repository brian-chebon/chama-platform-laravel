import { Link, usePage } from '@inertiajs/react';
import { BookOpen, HandCoins, House, LayoutGrid, Users } from 'lucide-react';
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
import { dashboard } from '@/routes';
import { show } from '@/routes/groups';
import { index as contributions } from '@/routes/groups/contributions';
import { index as members } from '@/routes/groups/members';
import type { NavItem } from '@/types';

const footerNavItems: NavItem[] = [
    {
        title: 'API docs',
        href: '/docs',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { currentGroup } = usePage().props;

    const mainNavItems: NavItem[] = currentGroup
        ? [
              { title: 'Home', href: show(currentGroup.id), icon: House },
              { title: 'Members', href: members(currentGroup.id), icon: Users },
              {
                  title: 'Contributions',
                  href: contributions(currentGroup.id),
                  icon: HandCoins,
              },
          ]
        : [{ title: 'Dashboard', href: dashboard(), icon: LayoutGrid }];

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
