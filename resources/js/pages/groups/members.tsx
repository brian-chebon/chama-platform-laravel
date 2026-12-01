import { Form, Head, Link, usePage } from '@inertiajs/react';
import MemberController from '@/actions/App/Http/Controllers/Web/Groups/MemberController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

    return (
        <>
            <Head title="Members" />
            <div className="flex flex-1 flex-col gap-6 p-4 lg:flex-row">
                <section className="flex-1 space-y-4">
                    <Heading
                        title="Members"
                        description={`${members.meta.total} in ${currentGroup?.name ?? 'this group'}, by member number. Phone numbers are shown only to officials and to each member.`}
                    />

                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2 font-medium">
                                        No.
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Name
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Role
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Status
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Joined
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Phone
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        <span className="sr-only">
                                            Statement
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
                                        <td className="px-3 py-2 capitalize">
                                            {member.role}
                                        </td>
                                        <td className="px-3 py-2">
                                            <Badge
                                                variant={
                                                    statusVariant[member.status]
                                                }
                                                className="capitalize"
                                            >
                                                {member.status}
                                            </Badge>
                                        </td>
                                        <td className="px-3 py-2">
                                            {member.joined_at ?? '—'}
                                        </td>
                                        <td className="px-3 py-2 tabular-nums">
                                            {member.phone ?? '—'}
                                        </td>
                                        <td className="px-3 py-2 text-right">
                                            {(currentGroup?.is_official ||
                                                member.id === myMembershipId) &&
                                                currentGroup && (
                                                    <a
                                                        className="underline underline-offset-4"
                                                        href={
                                                            pdf({
                                                                group: currentGroup.id,
                                                                member: member.id,
                                                            }).url
                                                        }
                                                    >
                                                        Statement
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
                            aria-label="Pages"
                        >
                            {members.links.prev ? (
                                <Link href={members.links.prev}>Previous</Link>
                            ) : (
                                <span />
                            )}
                            <span className="text-muted-foreground">
                                Page {members.meta.current_page} of{' '}
                                {members.meta.last_page}
                            </span>
                            {members.links.next ? (
                                <Link href={members.links.next}>Next</Link>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </section>

                {canInvite && currentGroup && (
                    <aside className="w-full space-y-4 lg:w-80">
                        <Heading
                            variant="small"
                            title="Invite a member"
                            description="They get a text and sign in to the app with their phone. They set their own email later."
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
                                        <Label htmlFor="name">Name</Label>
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
                                            Phone number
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
                                        <Label htmlFor="role">Role</Label>
                                        <select
                                            id="role"
                                            name="role"
                                            defaultValue="member"
                                            className="h-9 rounded-md border border-input bg-transparent px-3 text-sm capitalize shadow-xs"
                                        >
                                            {invitableRoles.map((role) => (
                                                <option key={role} value={role}>
                                                    {role}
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
                                        Send invite
                                    </Button>
                                </>
                            )}
                        </Form>
                    </aside>
                )}
            </div>
        </>
    );
}

Members.layout = { groupSection: 'members' };
