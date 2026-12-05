import { Form, Head, Link, usePage } from '@inertiajs/react';
import MemberController from '@/actions/App/Http/Controllers/Web/Groups/MemberController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { roleLabel, statusLabel } from '@/lib/labels';
import { importMethod as membersImport } from '@/routes/groups/members';
import { pdf } from '@/routes/groups/members/statement';
import type { Member } from '@/types';

type Props = {
    members: {
        data: Member[];
        links: { prev: string | null; next: string | null };
        meta: { current_page: number; last_page: number; total: number };
    };
    canInvite: boolean;
    myMembershipId: string;
    invitableRoles: string[];
};

const statusVariant: Record<
    Member['status'],
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    active: 'secondary',
    invited: 'outline',
    suspended: 'destructive',
    exited: 'outline',
};

export default function Members({
    members,
    canInvite,
    invitableRoles,
    myMembershipId,
}: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();
    // In the demo nobody has a phone, and members see only their own: don't show a column of dashes.
    const showPhones = members.data.some((member) => member.phone);

    if (!currentGroup) {
        return null;
    }

    return (
        <>
            <Head title={t('Members')} />
            <div className="flex flex-1 flex-col gap-6 p-4 lg:flex-row">
                <section className="flex-1 space-y-4">
                    <Heading
                        title={t('Members')}
                        description={t(
                            ':count in :group, by member number. Phone numbers are shown only to officials and to each member.',
                            {
                                count: members.meta.total,
                                group: currentGroup.name,
                            },
                        )}
                    />

                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2 font-medium">
                                        {t('No.')}
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        {t('Name')}
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        {t('Role')}
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        {t('Status')}
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        {t('Joined')}
                                    </th>
                                    {showPhones && (
                                        <th className="px-3 py-2 font-medium">
                                            {t('Phone')}
                                        </th>
                                    )}
                                    <th className="px-3 py-2 font-medium">
                                        <span className="sr-only">
                                            {t('Statement')}
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {members.data.map((member) => (
                                    <tr key={member.id} className="border-t">
                                        <td className="px-3 py-2 tabular-nums">
                                            {member.member_no}
                                        </td>
                                        <td className="px-3 py-2">
                                            {member.name}
                                        </td>
                                        <td className="px-3 py-2">
                                            {t(roleLabel(member.role))}
                                        </td>
                                        <td className="px-3 py-2">
                                            <Badge
                                                variant={
                                                    statusVariant[member.status]
                                                }
                                            >
                                                {t(statusLabel(member.status))}
                                            </Badge>
                                        </td>
                                        <td className="px-3 py-2">
                                            {member.joined_at ?? '—'}
                                        </td>
                                        {showPhones && (
                                            <td className="px-3 py-2 tabular-nums">
                                                {member.phone ?? '—'}
                                            </td>
                                        )}
                                        <td className="px-3 py-2 text-right">
                                            {(currentGroup.is_official ||
                                                member.id ===
                                                    myMembershipId) && (
                                                <a
                                                    className="underline underline-offset-4"
                                                    href={
                                                        pdf({
                                                            group: currentGroup.id,
                                                            member: member.id,
                                                        }).url
                                                    }
                                                >
                                                    {t('Statement')}
                                                </a>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {members.meta.last_page > 1 && (
                        <nav
                            className="flex items-center justify-between text-sm"
                            aria-label={t('Pages')}
                        >
                            {members.links.prev ? (
                                <Link href={members.links.prev}>
                                    {t('Previous')}
                                </Link>
                            ) : (
                                <span />
                            )}
                            <span className="text-muted-foreground">
                                {t('Page :page of :pages', {
                                    page: members.meta.current_page,
                                    pages: members.meta.last_page,
                                })}
                            </span>
                            {members.links.next ? (
                                <Link href={members.links.next}>
                                    {t('Next')}
                                </Link>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </section>

                {canInvite && (
                    <aside className="w-full space-y-4 lg:w-80">
                        <Heading
                            variant="small"
                            title={t('Invite a member')}
                            description={t(
                                'They get a text and sign in to the app with their phone. They set their own email later.',
                            )}
                        />
                        <Form
                            {...MemberController.store.form(currentGroup.id)}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="space-y-4 rounded-xl border p-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">
                                            {t('Name')}
                                        </Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            maxLength={100}
                                            placeholder="Akinyi Otieno"
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="phone">
                                            {t('Phone number')}
                                        </Label>
                                        <Input
                                            id="phone"
                                            name="phone"
                                            type="tel"
                                            required
                                            placeholder="0712 345 678"
                                            autoComplete="off"
                                        />
                                        <InputError message={errors.phone} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="role">
                                            {t('Role')}
                                        </Label>
                                        <select
                                            id="role"
                                            name="role"
                                            defaultValue="member"
                                            className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                        >
                                            {invitableRoles.map((role) => (
                                                <option key={role} value={role}>
                                                    {t(roleLabel(role))}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.role} />
                                    </div>
                                    <Button
                                        disabled={processing}
                                        data-test="invite-button"
                                        className="w-full"
                                    >
                                        {t('Send invite')}
                                    </Button>
                                </>
                            )}
                        </Form>
                        <Link
                            href={membersImport.url(currentGroup.id)}
                            className="block text-sm underline underline-offset-4"
                        >
                            {t('Import many from a spreadsheet')}
                        </Link>
                    </aside>
                )}
            </div>
        </>
    );
}

Members.layout = { groupSection: 'members' };
