import { Form, Head } from '@inertiajs/react';
import BrowserSessionController from '@/actions/App/Http/Controllers/Settings/BrowserSessionController';
import DeviceController from '@/actions/App/Http/Controllers/Settings/DeviceController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { dataExport } from '@/routes';
import { index as devicesIndex } from '@/routes/devices';

type Device = {
    id: number;
    name: string;
    platform: 'android' | 'ios' | 'web' | null;
    push_enabled: boolean;
    last_used_at: string | null;
    created_at: string | null;
};

export default function Devices({ devices }: { devices: Device[] }) {
    const t = useTrans();
    const when = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

    return (
        <>
            <Head title={t('Devices and data')} />

            <div className="space-y-10">
                <section className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('Phones signed in')}
                        description={t(
                            'Each phone where the app is signed in to your account. Sign out one you have lost or no longer use: it stops working at once.',
                        )}
                    />

                    {devices.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('No phones are signed in.')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-md border">
                            {devices.map((device) => (
                                <li
                                    key={device.id}
                                    className="flex items-center justify-between gap-4 p-3"
                                >
                                    <div className="text-sm">
                                        <p className="font-medium">
                                            {device.name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {device.last_used_at
                                                ? t('Last used :date', {
                                                      date: when.format(
                                                          new Date(
                                                              device.last_used_at,
                                                          ),
                                                      ),
                                                  })
                                                : t('Not used yet')}
                                            {device.push_enabled &&
                                                ` · ${t('Gets notifications')}`}
                                        </p>
                                    </div>
                                    <Form
                                        {...DeviceController.destroy.form(
                                            device.id,
                                        )}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                {t('Sign out')}
                                            </Button>
                                        )}
                                    </Form>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title={t('Other browsers')}
                        description={t(
                            'Signed in to the web on a shared or lost computer? Sign out every browser but this one. Your password stays the same.',
                        )}
                    />
                    <Form
                        {...BrowserSessionController.destroy.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="flex max-w-md flex-col gap-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="browsers-password">
                                        {t('Password')}
                                    </Label>
                                    <PasswordInput
                                        id="browsers-password"
                                        name="password"
                                        autoComplete="current-password"
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    className="self-start"
                                >
                                    {t('Sign out other browsers')}
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title={t('Your data')}
                        description={t(
                            'Download everything this service holds about you: your profile, and in each group your records, loans, fines and attendance.',
                        )}
                    />
                    <Button variant="outline" asChild>
                        <a href={dataExport.url()}>{t('Download my data')}</a>
                    </Button>
                </section>
            </div>
        </>
    );
}

Devices.layout = {
    breadcrumbs: [{ title: 'Devices and data', href: devicesIndex() }],
};
