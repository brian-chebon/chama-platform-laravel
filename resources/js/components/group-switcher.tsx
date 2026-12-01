import { Link, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, Plus, Users } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useTrans } from '@/hooks/use-trans';
import { roleLabel } from '@/lib/labels';
import { dashboard } from '@/routes';
import { show } from '@/routes/groups';

/**
 * Switches between the groups the person is active in. A person can belong to several groups (SPEC §1).
 */
export function GroupSwitcher() {
    const { groups, currentGroup } = usePage().props;
    const t = useTrans();

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton size="lg" data-test="group-switcher">
                            <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
                                <Users className="size-4" />
                            </div>
                            <div className="grid flex-1 text-left text-sm leading-tight">
                                <span className="truncate font-semibold">
                                    {currentGroup?.name ?? t('Choose a group')}
                                </span>
                                {currentGroup && (
                                    <span className="truncate text-xs text-muted-foreground capitalize">
                                        {t(roleLabel(currentGroup.role))}
                                    </span>
                                )}
                            </div>
                            <ChevronsUpDown className="ml-auto size-4" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56"
                        align="start"
                    >
                        <DropdownMenuLabel>
                            {t('Your groups')}
                        </DropdownMenuLabel>
                        {groups.map((group) => (
                            <DropdownMenuItem key={group.id} asChild>
                                <Link href={show(group.id)} prefetch>
                                    <span className="flex-1 truncate">
                                        {group.name}
                                    </span>
                                    {group.id === currentGroup?.id && (
                                        <Check className="size-4" />
                                    )}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link href={dashboard()}>
                                <Plus className="size-4" />
                                {groups.length === 0
                                    ? t('Start a group')
                                    : t('All groups')}
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
