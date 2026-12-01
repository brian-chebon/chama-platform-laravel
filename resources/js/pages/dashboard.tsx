import { Form, Head } from '@inertiajs/react';
import GroupController from '@/actions/App/Http/Controllers/Web/GroupController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';

type Props = {
    groupTypes: string[];
};

const typeLabels: Record<string, string> = {
    chama: 'Chama (savings or investment group)',
    welfare: 'Welfare group',
    sacco: 'Small SACCO',
};

/**
 * Shown only to people who aren't active in any group yet; everyone else is sent to their first group.
 */
export default function Dashboard({ groupTypes }: Props) {
    return (
        <>
            <Head title="Start a group" />
            <div className="mx-auto flex w-full max-w-xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title="You're not in a group yet"
                    description="If your group already uses this app, ask an official to invite your phone number. Or start a new group: you become its chairperson."
                />

                <Form
                    {...GroupController.store.form()}
                    className="space-y-6 rounded-xl border p-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Group name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    minLength={3}
                                    maxLength={100}
                                    placeholder="Umoja Women Group"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="type">Kind of group</Label>
                                <select
                                    id="type"
                                    name="type"
                                    defaultValue="chama"
                                    className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                >
                                    {groupTypes.map((type) => (
                                        <option key={type} value={type}>
                                            {typeLabels[type] ?? type}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.type} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="locale">
                                    Language for texts
                                </Label>
                                <select
                                    id="locale"
                                    name="locale"
                                    defaultValue="en"
                                    className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                >
                                    <option value="en">English</option>
                                    <option value="sw">Kiswahili</option>
                                </select>
                            </div>

                            <Button
                                disabled={processing}
                                data-test="create-group-button"
                            >
                                Start the group
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
