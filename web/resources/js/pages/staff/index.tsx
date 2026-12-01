import { Form, Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import StaffController from '@/actions/App/Http/Controllers/StaffController';
import { Page } from '@/components/hms/page';
import { DataTable } from '@/components/hms/data-table';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatWeekday } from '@/lib/hms';
import { fieldClass } from '@/lib/styles';
import type { HousekeeperHistory } from '@/types/hms';

type StaffRow = {
    id: number;
    name: string;
    email: string;
    role: 'front_office' | 'supervisor' | 'housekeeper';
    supervisor_id: number | null;
    is_active: boolean;
    deactivated_at: string | null;
};

type HousekeeperRow = StaffRow & {
    supervisor: { id: number; name: string; is_active: boolean } | null;
};

type SupervisorOption = { id: number; name: string };

type Dialogue =
    | { kind: 'create' }
    | { kind: 'edit'; user: StaffRow }
    | { kind: 'password'; user: StaffRow }
    | null;

const roleLabels: Record<StaffRow['role'], string> = {
    front_office: 'Front Office',
    supervisor: 'Housekeeper Supervisor',
    housekeeper: 'Housekeeper',
};

export default function StaffIndex({
    staff,
    housekeepers,
    supervisors,
    history,
}: {
    staff: StaffRow[];
    housekeepers: HousekeeperRow[];
    supervisors: SupervisorOption[];
    history: Record<number, HousekeeperHistory>;
}) {
    const { auth, errors: pageErrors } = usePage().props;
    const isFrontOffice = auth.user.role === 'front_office';
    const [dialogue, setDialogue] = useState<Dialogue>(null);
    const [selected, setSelected] = useState<number[]>([]);
    const [target, setTarget] = useState('');

    const act = (url: string, message?: string) => {
        if (message && !confirm(message)) {
            return;
        }

        router.post(url, {}, { preserveScroll: true });
    };

    const toggle = (id: number) =>
        setSelected((current) =>
            current.includes(id)
                ? current.filter((value) => value !== id)
                : [...current, id],
        );

    const move = () => {
        router.post(
            StaffController.move.url(),
            { housekeeper_ids: selected, supervisor_id: Number(target) },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelected([]);
                    setTarget('');
                },
            },
        );
    };

    const user = dialogue && dialogue.kind !== 'create' ? dialogue.user : null;

    return (
        <>
            <Head title="Staff" />
            <Page
                title="Staff"
                description={
                    isFrontOffice
                        ? 'Front Office and supervisor accounts'
                        : 'Your housekeepers'
                }
            >
                {pageErrors.shift && (
                    <p
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {pageErrors.shift}
                    </p>
                )}

                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-base font-semibold">
                        {isFrontOffice ? 'Accounts' : 'Housekeepers'}
                    </h2>
                    <Button onClick={() => setDialogue({ kind: 'create' })}>
                        {isFrontOffice ? 'Add staff' : 'Add housekeeper'}
                    </Button>
                </div>

                <DataTable label="Accounts">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {staff.map((row) => (
                            <tr key={row.id}>
                                <td>{row.name}</td>
                                <td>{row.email}</td>
                                <td>{roleLabels[row.role]}</td>
                                <td>
                                    {row.is_active ? 'Active' : 'Deactivated'}
                                </td>
                                <td>
                                    <div className="flex justify-end gap-2 md:flex-wrap">
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                setDialogue({
                                                    kind: 'edit',
                                                    user: row,
                                                })
                                            }
                                        >
                                            Edit
                                        </Button>
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                setDialogue({
                                                    kind: 'password',
                                                    user: row,
                                                })
                                            }
                                        >
                                            Reset password
                                        </Button>
                                        {row.is_active ? (
                                            row.id !== auth.user.id && (
                                                <Button
                                                    variant="outline"
                                                    onClick={() =>
                                                        act(
                                                            StaffController.deactivate.url(
                                                                row.id,
                                                            ),
                                                            `Deactivate ${row.name}? They will be signed out.`,
                                                        )
                                                    }
                                                >
                                                    Deactivate
                                                </Button>
                                            )
                                        ) : (
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    act(
                                                        StaffController.reactivate.url(
                                                            row.id,
                                                        ),
                                                    )
                                                }
                                            >
                                                Reactivate
                                            </Button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {staff.length === 0 && (
                            <tr>
                                <td
                                    colSpan={5}
                                    className="text-muted-foreground"
                                >
                                    No accounts yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </DataTable>

                {!isFrontOffice && staff.length > 0 && (
                    <section
                        className="mt-10"
                        aria-labelledby="history-heading"
                    >
                        <h2
                            id="history-heading"
                            className="mb-1 text-base font-semibold"
                        >
                            Last 7 days
                        </h2>
                        <p className="mb-4 text-sm text-muted-foreground">
                            Rooms approved each day, the average time from start
                            to finish, and rooms you sent back.
                        </p>
                        <DataTable label="Last 7 days">
                            <thead>
                                <tr>
                                    <th>Housekeeper</th>
                                    {(
                                        history[staff[0].id]?.roomsPerDay ?? []
                                    ).map((day) => (
                                        <th
                                            key={day.date}
                                            className="text-center"
                                        >
                                            {formatWeekday(day.date)}
                                        </th>
                                    ))}
                                    <th>Average clean</th>
                                    <th>Sent back</th>
                                </tr>
                            </thead>
                            <tbody>
                                {staff.map((row) => {
                                    const entry = history[row.id];

                                    return (
                                        <tr key={row.id}>
                                            <td>{row.name}</td>
                                            {(entry?.roomsPerDay ?? []).map(
                                                (day) => (
                                                    <td
                                                        key={day.date}
                                                        className="text-center"
                                                    >
                                                        {day.count}
                                                    </td>
                                                ),
                                            )}
                                            <td>
                                                {entry?.avgMinutes != null
                                                    ? `${entry.avgMinutes} min`
                                                    : 'No finished rooms'}
                                            </td>
                                            <td>{entry?.sendBacks ?? 0}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </DataTable>
                    </section>
                )}

                {isFrontOffice && (
                    <section className="mt-10" aria-labelledby="hk-heading">
                        <h2
                            id="hk-heading"
                            className="mb-1 text-base font-semibold"
                        >
                            All housekeepers
                        </h2>
                        <p className="mb-4 text-sm text-muted-foreground">
                            Supervisors manage their own housekeepers. Use Move
                            when a supervisor leaves.
                        </p>

                        <div className="mb-4 flex flex-wrap items-end gap-2">
                            <div className="grid max-w-full grid-cols-1 gap-1">
                                <Label htmlFor="move-target">
                                    Move selected to supervisor
                                </Label>
                                <select
                                    id="move-target"
                                    value={target}
                                    onChange={(e) => setTarget(e.target.value)}
                                    className={fieldClass}
                                >
                                    <option value="">Choose supervisor</option>
                                    {supervisors.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <Button
                                disabled={
                                    selected.length === 0 || target === ''
                                }
                                onClick={move}
                            >
                                Move to supervisor
                            </Button>
                        </div>

                        <DataTable label="All housekeepers">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Supervisor</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {housekeepers.map((row) => (
                                    <tr key={row.id}>
                                        <td>
                                            <label className="flex min-h-11 cursor-pointer items-center gap-3">
                                                <input
                                                    type="checkbox"
                                                    aria-label={`Select ${row.name}`}
                                                    checked={selected.includes(
                                                        row.id,
                                                    )}
                                                    onChange={() =>
                                                        toggle(row.id)
                                                    }
                                                    className="hms-choice"
                                                />
                                                {row.name}
                                            </label>
                                        </td>
                                        <td>
                                            {row.supervisor?.name ?? 'None'}
                                            {row.supervisor &&
                                                !row.supervisor.is_active &&
                                                ' (deactivated)'}
                                        </td>
                                        <td>
                                            {row.is_active
                                                ? 'Active'
                                                : 'Deactivated'}
                                        </td>
                                    </tr>
                                ))}
                                {housekeepers.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="text-muted-foreground"
                                        >
                                            No housekeepers yet.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </DataTable>
                    </section>
                )}
            </Page>

            <Dialog
                open={dialogue !== null}
                onOpenChange={(open) => !open && setDialogue(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {dialogue?.kind === 'edit' && 'Edit account'}
                            {dialogue?.kind === 'password' &&
                                `Reset password for ${user?.name}`}
                            {dialogue?.kind === 'create' &&
                                (isFrontOffice
                                    ? 'Add staff'
                                    : 'Add housekeeper')}
                        </DialogTitle>
                    </DialogHeader>

                    {dialogue?.kind === 'create' && (
                        <Form
                            {...StaffController.store.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess={['password']}
                            onSuccess={() => setDialogue(null)}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input id="name" name="name" required />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">Email</Label>
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            required
                                        />
                                        <InputError message={errors.email} />
                                    </div>
                                    {isFrontOffice && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="role">Role</Label>
                                            <select
                                                id="role"
                                                name="role"
                                                defaultValue="supervisor"
                                                className={fieldClass}
                                            >
                                                <option value="supervisor">
                                                    Housekeeper Supervisor
                                                </option>
                                                <option value="front_office">
                                                    Front Office
                                                </option>
                                            </select>
                                            <InputError message={errors.role} />
                                        </div>
                                    )}
                                    <div className="grid gap-2">
                                        <Label htmlFor="password">
                                            Temporary password
                                        </Label>
                                        <Input
                                            id="password"
                                            name="password"
                                            type="text"
                                            autoComplete="off"
                                            required
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            They must change it when they first
                                            sign in.
                                        </p>
                                        <InputError message={errors.password} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        Create account
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}

                    {dialogue?.kind === 'edit' && user && (
                        <Form
                            key={user.id}
                            {...StaffController.update.form(user.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDialogue(null)}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="edit-name">Name</Label>
                                        <Input
                                            id="edit-name"
                                            name="name"
                                            defaultValue={user.name}
                                            required
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="edit-email">
                                            Email
                                        </Label>
                                        <Input
                                            id="edit-email"
                                            name="email"
                                            type="email"
                                            defaultValue={user.email}
                                            required
                                        />
                                        <InputError message={errors.email} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        Save
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}

                    {dialogue?.kind === 'password' && user && (
                        <Form
                            key={user.id}
                            {...StaffController.resetPassword.form(user.id)}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            onSuccess={() => setDialogue(null)}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="reset-password">
                                            New temporary password
                                        </Label>
                                        <Input
                                            id="reset-password"
                                            name="password"
                                            type="text"
                                            autoComplete="off"
                                            required
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            {user.name} is signed out and must
                                            choose a new password.
                                        </p>
                                        <InputError message={errors.password} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        Reset password
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
