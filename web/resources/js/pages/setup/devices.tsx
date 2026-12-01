import { Form, Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import DeviceController from '@/actions/App/Http/Controllers/Setup/DeviceController';
import { DataTable } from '@/components/hms/data-table';
import { Page } from '@/components/hms/page';
import InputError from '@/components/input-error';
import SetupNav from '@/components/setup-nav';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/hms';

type DeviceRow = {
    id: number;
    name: string;
    status: 'active' | 'waiting' | 'blocked';
    last_seen_at: string | null;
};

type DeviceCode = { name: string; code: string; minutes: number };

const statusLabels: Record<DeviceRow['status'], string> = {
    active: 'Active',
    waiting: 'Waiting for setup',
    blocked: 'Blocked',
};

export default function Devices({ devices }: { devices: DeviceRow[] }) {
    const [adding, setAdding] = useState(false);
    const [code, setCode] = useState<DeviceCode | null>(null);

    // The code is sent once, right after it is made.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash;

                if (flash?.deviceCode) {
                    setAdding(false);
                    setCode(flash.deviceCode as DeviceCode);
                }
            }),
        [],
    );

    const newCode = (row: DeviceRow) =>
        router.post(
            DeviceController.code.url(row.id),
            {},
            { preserveScroll: true },
        );

    const block = (row: DeviceRow) => {
        if (
            confirm(
                `Block ${row.name}? Anyone using it will be logged out, and it can't be used until it's set up again.`,
            )
        ) {
            router.post(
                DeviceController.block.url(row.id),
                {},
                { preserveScroll: true },
            );
        }
    };

    return (
        <>
            <Head title="Devices" />
            <Page
                title="Setup"
                description="Hotel phones and tablets that can use the mobile app"
            >
                <SetupNav />

                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-base font-semibold">Devices</h2>
                    <Button onClick={() => setAdding(true)}>Add device</Button>
                </div>

                <DataTable label="Devices">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Status</th>
                            <th>Last used</th>
                            <th>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {devices.map((row) => (
                            <tr key={row.id}>
                                <td>{row.name}</td>
                                <td>{statusLabels[row.status]}</td>
                                <td>
                                    {row.last_seen_at
                                        ? formatDateTime(row.last_seen_at)
                                        : 'Never'}
                                </td>
                                <td>
                                    <div className="flex justify-end gap-2">
                                        <Button
                                            variant="outline"
                                            onClick={() => newCode(row)}
                                        >
                                            New setup code
                                        </Button>
                                        {row.status !== 'blocked' && (
                                            <Button
                                                variant="outline"
                                                onClick={() => block(row)}
                                            >
                                                Block
                                            </Button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {devices.length === 0 && (
                            <tr>
                                <td
                                    colSpan={4}
                                    className="text-muted-foreground"
                                >
                                    No devices yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </DataTable>
            </Page>

            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add device</DialogTitle>
                        <DialogDescription>
                            You&apos;ll get a code to enter in the mobile app.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        {...DeviceController.store.form()}
                        options={{ preserveScroll: true }}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Device name</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        placeholder="Tablet 1"
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    Add and get code
                                </Button>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={code !== null}
                onOpenChange={(open) => !open && setCode(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Setup code for {code?.name}</DialogTitle>
                        <DialogDescription>
                            Enter this in the mobile app within {code?.minutes}{' '}
                            minutes. It works once and won&apos;t be shown
                            again.
                        </DialogDescription>
                    </DialogHeader>
                    <p className="py-2 text-center font-display text-4xl font-bold tracking-widest tabular-nums">
                        {code &&
                            `${code.code.slice(0, 4)} ${code.code.slice(4)}`}
                    </p>
                    <Button onClick={() => setCode(null)}>Done</Button>
                </DialogContent>
            </Dialog>
        </>
    );
}
