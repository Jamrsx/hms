import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import FloorController from '@/actions/App/Http/Controllers/Setup/FloorController';
import AlertError from '@/components/alert-error';
import { DataTable } from '@/components/hms/data-table';
import { Page } from '@/components/hms/page';
import InputError from '@/components/input-error';
import SetupNav from '@/components/setup-nav';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fieldClass } from '@/lib/styles';

type FloorRow = {
    id: number;
    name: string;
    sort_order: number;
    rooms_count: number;
    housekeeper_id: number | null;
    housekeeper: string | null;
};

export default function Floors({
    floors,
    housekeepers,
}: {
    floors: FloorRow[];
    housekeepers: { id: number; name: string }[];
}) {
    const [editing, setEditing] = useState<FloorRow | 'new' | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const floor = editing && editing !== 'new' ? editing : null;

    const remove = (row: FloorRow) => {
        if (!confirm(`Delete ${row.name}?`)) {
            return;
        }

        setDeleteError(null);
        router.delete(FloorController.destroy.url(row.id), {
            preserveScroll: true,
            onError: (errors) =>
                setDeleteError(Object.values(errors).join(' ')),
        });
    };

    return (
        <>
            <Head title="Floors" />
            <Page
                title="Setup"
                description="Floors, categories, rooms and hotel details"
            >
                <SetupNav />

                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-base font-semibold">Floors</h2>
                    <Button onClick={() => setEditing('new')}>Add floor</Button>
                </div>

                {deleteError && (
                    <div className="mb-4">
                        <AlertError
                            errors={[deleteError]}
                            title="Could not delete"
                        />
                    </div>
                )}

                <DataTable label="Floors">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Order</th>
                            <th>Rooms</th>
                            <th>Floor housekeeper</th>
                            <th>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {floors.map((row) => (
                            <tr key={row.id}>
                                <td>{row.name}</td>
                                <td>{row.sort_order}</td>
                                <td>{row.rooms_count}</td>
                                <td>
                                    {row.housekeeper ?? (
                                        <span className="text-muted-foreground">
                                            Nobody
                                        </span>
                                    )}
                                </td>
                                <td>
                                    <div className="flex justify-end gap-2">
                                        <Button
                                            variant="outline"
                                            onClick={() => setEditing(row)}
                                        >
                                            Edit
                                        </Button>
                                        <Button
                                            variant="outline"
                                            onClick={() => remove(row)}
                                        >
                                            Delete
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {floors.length === 0 && (
                            <tr>
                                <td
                                    colSpan={4}
                                    className="text-muted-foreground"
                                >
                                    No floors yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </DataTable>
            </Page>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {floor ? 'Edit floor' : 'Add floor'}
                        </DialogTitle>
                    </DialogHeader>
                    <Form
                        key={floor?.id ?? 'new'}
                        {...(floor
                            ? FloorController.update.form(floor.id)
                            : FloorController.store.form())}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setEditing(null)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={floor?.name ?? ''}
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="sort_order">Order</Label>
                                    <Input
                                        id="sort_order"
                                        name="sort_order"
                                        type="number"
                                        min={0}
                                        defaultValue={
                                            floor?.sort_order ??
                                            floors.length + 1
                                        }
                                        required
                                    />
                                    <InputError message={errors.sort_order} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="housekeeper_id">
                                        Floor housekeeper
                                    </Label>
                                    <select
                                        id="housekeeper_id"
                                        name="housekeeper_id"
                                        defaultValue={
                                            floor?.housekeeper_id ?? ''
                                        }
                                        className={fieldClass}
                                    >
                                        <option value="">Nobody</option>
                                        {housekeepers.map((person) => (
                                            <option
                                                key={person.id}
                                                value={person.id}
                                            >
                                                {person.name}
                                            </option>
                                        ))}
                                    </select>
                                    <p className="text-sm text-muted-foreground">
                                        Gets this floor's make-up rooms every
                                        morning at 8 AM and its rooms when they
                                        check out. You can still assign any room
                                        to anyone.
                                    </p>
                                    <InputError
                                        message={errors.housekeeper_id}
                                    />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    Save
                                </Button>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}
