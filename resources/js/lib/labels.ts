import type { GroupRole, MembershipStatus } from '@/types';

/** English labels for the roles and statuses the API sends as values; pages pass them through t(). */
export const roleLabels: Record<GroupRole, string> = {
    member: 'Member',
    treasurer: 'Treasurer',
    secretary: 'Secretary',
    chairperson: 'Chairperson',
};

export const statusLabels: Record<MembershipStatus, string> = {
    invited: 'Invited',
    active: 'Active',
    suspended: 'Suspended',
    exited: 'Exited',
};

export function roleLabel(role: string): string {
    return roleLabels[role as GroupRole] ?? role;
}

export function statusLabel(status: string): string {
    return statusLabels[status as MembershipStatus] ?? status;
}
