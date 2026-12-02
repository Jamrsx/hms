import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import CategoryController from '@/actions/App/Http/Controllers/Setup/CategoryController';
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

type CategoryRow = {
    id: number;
    name: string;
    bed_type: string | null;
    max_guests: number | null;
    description: string | null;
    photo_areas: string | null;
    rooms_count: number;
};

export default function Categories({
    categories,
}: {
    categories: CategoryRow[];
}) {
    const [editing, setEditing] = useState<CategoryRow | 'new' | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const category = editing && editing !== 'new' ? editing : null;

    const remove = (row: CategoryRow) => {
        if (!confirm(`Delete ${row.name}?`)) {
            return;
        }

        setDeleteError(null);
        router.delete(CategoryController.destroy.url(row.id), {
            preserveScroll: true,
            onError: (errors) =>
                setDeleteError(Object.values(errors).join(' ')),
        });
    };

    return (
        <>
            <Head title="Categories" />
            <Page
                title="Setup"
                description="Floors, categories, rooms and hotel details"
            >
                <SetupNav />

                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-base font-semibold">Categories</h2>
                    <Button onClick={() => setEditing('new')}>
                        Add category
                    </Button>
                </div>

                {deleteError && (
                    <div className="mb-4">
                        <AlertError
                            errors={[deleteError]}
                            title="Could not delete"
                        />
                    </div>
                )}

                <DataTable label="Categories">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Bed type</th>
                            <th>Max guests</th>
                            <th>Rooms</th>
                            <th>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {categories.map((row) => (
                            <tr key={row.id}>
                                <td>{row.name}</td>
                                <td>{row.bed_type ?? '-'}</td>
                                <td>{row.max_guests ?? '-'}</td>
                                <td>{row.rooms_count}</td>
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
                        {categories.length === 0 && (
                            <tr>
                                <td
                                    colSpan={5}
                                    className="text-muted-foreground"
                                >
                                    No categories yet.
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
                            {category ? 'Edit category' : 'Add category'}
                        </DialogTitle>
                    </DialogHeader>
                    <Form
                        key={category?.id ?? 'new'}
                        {...(category
                            ? CategoryController.update.form(category.id)
                            : CategoryController.store.form())}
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
                                        defaultValue={category?.name ?? ''}
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="bed_type">Bed type</Label>
                                    <Input
                                        id="bed_type"
                                        name="bed_type"
                                        defaultValue={category?.bed_type ?? ''}
                                    />
                                    <InputError message={errors.bed_type} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="max_guests">
                                        Max guests
                                    </Label>
                                    <Input
                                        id="max_guests"
                                        name="max_guests"
                                        type="number"
                                        min={1}
                                        defaultValue={
                                            category?.max_guests ?? ''
                                        }
                                    />
                                    <InputError message={errors.max_guests} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="description">
                                        Description
                                    </Label>
                                    <Input
                                        id="description"
                                        name="description"
                                        defaultValue={
                                            category?.description ?? ''
                                        }
                                    />
                                    <InputError message={errors.description} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="photo_areas">
                                        Photo areas
                                    </Label>
                                    <Input
                                        id="photo_areas"
                                        name="photo_areas"
                                        defaultValue={
                                            category?.photo_areas ?? ''
                                        }
                                        placeholder="Leave empty to use the hotel's list"
                                    />
                                    <p className="text-sm text-muted-foreground">
                                        Only for this kind of room, for example
                                        Bed, CR, Balcony. Separate with commas.
                                    </p>
                                    <InputError message={errors.photo_areas} />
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
