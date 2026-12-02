import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import RoomController from '@/actions/App/Http/Controllers/Setup/RoomController';
import AlertError from '@/components/alert-error';
import { DataTable } from '@/components/hms/data-table';
import { Page } from '@/components/hms/page';
import { RoomPlate } from '@/components/hms/room-plate';
import { StatusFob } from '@/components/hms/status-fob';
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
import type { RoomStatus } from '@/types/hms';

type RoomRow = {
    id: number;
    number: string;
    floor_id: number;
    category_id: number | null;
    notes: string | null;
    status: RoomStatus;
    status_label: string;
    floor: string;
    category: string | null;
};
type Option = { id: number; name: string };

export default function Rooms({
    rooms,
    floors,
    categories,
}: {
    rooms: RoomRow[];
    floors: Option[];
    categories: Option[];
}) {
    const [editing, setEditing] = useState<RoomRow | 'new' | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const room = editing && editing !== 'new' ? editing : null;
    const missingSetup = floors.length === 0;

    const remove = (row: RoomRow) => {
        if (!confirm(`Delete room ${row.number}?`)) {
            return;
        }

        setDeleteError(null);
        router.delete(RoomController.destroy.url(row.id), {
            preserveScroll: true,
            onError: (errors) =>
                setDeleteError(Object.values(errors).join(' ')),
        });
    };

    return (
        <>
            <Head title="Rooms" />
            <Page
                title="Setup"
                description="Floors, categories, rooms and hotel details"
            >
                <SetupNav />

                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-base font-semibold">Rooms</h2>
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <a
                                href={RoomController.qrCodes.url()}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Print QR codes
                            </a>
                        </Button>
                        <Button
                            onClick={() => setEditing('new')}
                            disabled={missingSetup}
                        >
                            Add room
                        </Button>
                    </div>
                </div>

                {missingSetup && (
                    <p className="mb-4 text-sm text-muted-foreground">
                        Add at least one floor before adding rooms here.
                    </p>
                )}

                {deleteError && (
                    <div className="mb-4">
                        <AlertError
                            errors={[deleteError]}
                            title="Could not delete"
                        />
                    </div>
                )}

                <DataTable label="Rooms">
                    <thead>
                        <tr>
                            <th>Room</th>
                            <th>Floor</th>
                            <th>Category</th>
                            <th>Status</th>
                            <th>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rooms.map((row) => (
                            <tr key={row.id}>
                                <td>
                                    <RoomPlate number={row.number} />
                                </td>
                                <td>{row.floor}</td>
                                <td>{row.category ?? 'No category'}</td>
                                <td>
                                    <StatusFob status={row.status} />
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
                        {rooms.length === 0 && (
                            <tr>
                                <td
                                    colSpan={5}
                                    className="text-muted-foreground"
                                >
                                    No rooms yet.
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
                            {room ? 'Edit room' : 'Add room'}
                        </DialogTitle>
                    </DialogHeader>
                    <Form
                        key={room?.id ?? 'new'}
                        {...(room
                            ? RoomController.update.form(room.id)
                            : RoomController.store.form())}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setEditing(null)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="number">Room number</Label>
                                    <Input
                                        id="number"
                                        name="number"
                                        defaultValue={room?.number ?? ''}
                                        required
                                    />
                                    <InputError message={errors.number} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="floor_id">Floor</Label>
                                    <select
                                        id="floor_id"
                                        name="floor_id"
                                        className={fieldClass}
                                        defaultValue={
                                            room?.floor_id ?? floors[0]?.id
                                        }
                                        required
                                    >
                                        {floors.map((f) => (
                                            <option key={f.id} value={f.id}>
                                                {f.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.floor_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="category_id">
                                        Category (optional)
                                    </Label>
                                    <select
                                        id="category_id"
                                        name="category_id"
                                        className={fieldClass}
                                        defaultValue={room?.category_id ?? ''}
                                    >
                                        <option value="">No category</option>
                                        {categories.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.category_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="notes">Notes</Label>
                                    <Input
                                        id="notes"
                                        name="notes"
                                        defaultValue={room?.notes ?? ''}
                                    />
                                    <InputError message={errors.notes} />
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
