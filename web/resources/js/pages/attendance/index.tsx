import { Head, router, usePage } from '@inertiajs/react';
import ShiftController from '@/actions/App/Http/Controllers/ShiftController';
import { Page } from '@/components/hms/page';
import { DataTable } from '@/components/hms/data-table';
import { PageLinks, type Paginated } from '@/components/hms/page-links';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/hms';

type Role = 'front_office' | 'supervisor' | 'housekeeper';

type WorkerRow = {
    user_id: number;
    name: string;
    role: Role;
    supervisor_name: string | null;
    on_shift: boolean;
    is_long: boolean;
    entered_by_other: boolean;
    can_manage: boolean;
};

type ShiftRow = {
    id: number;
    user_id: number;
    name: string;
    role: Role;
    timed_in_at: string;
    timed_out_at: string | null;
    timed_in_by_name: string;
    timed_out_by_name: string | null;
    timed_in_device: string | null;
    timed_out_device: string | null;
    timed_in_by_other: boolean;
    timed_out_by_other: boolean;
    entered_by_other: boolean;
    is_long: boolean;
};

const roleLabels: Record<Role, string> = {
    front_office: 'Front Office',
    supervisor: 'Housekeeper Supervisor',
    housekeeper: 'Housekeeper',
};

const formatTime = (value: string | null) =>
    value ? formatDateTime(value) : '—';

export default function AttendanceIndex({
    rows,
    shifts,
}: {
    rows: WorkerRow[];
    shifts: Paginated<ShiftRow>;
}) {
    const { errors } = usePage().props;

    const act = (url: string, userId: number) =>
        router.post(url, { user_id: userId }, { preserveScroll: true });

    return (
        <>
            <Head title="Attendance" />
            <Page title="Attendance" description="Who is timed in, and when">
                {errors.shift && (
                    <p
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.shift}
                    </p>
                )}

                <h2 className="mb-2 text-base font-semibold">On shift now</h2>
                <DataTable label="On shift now">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.user_id}>
                                <td>{row.name}</td>
                                <td>{roleLabels[row.role]}</td>
                                <td>
                                    {row.on_shift ? 'Timed in' : 'Timed out'}
                                    {row.on_shift &&
                                        row.is_long &&
                                        ' (over 16 hours: check this shift)'}
                                </td>
                                <td>
                                    <div className="flex justify-end gap-2">
                                        {row.can_manage &&
                                            (row.on_shift ? (
                                                <Button
                                                    variant="outline"
                                                    onClick={() =>
                                                        act(
                                                            ShiftController.timeOut.url(),
                                                            row.user_id,
                                                        )
                                                    }
                                                >
                                                    Time out
                                                </Button>
                                            ) : (
                                                <Button
                                                    onClick={() =>
                                                        act(
                                                            ShiftController.timeIn.url(),
                                                            row.user_id,
                                                        )
                                                    }
                                                >
                                                    Time in
                                                </Button>
                                            ))}
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr>
                                <td
                                    colSpan={4}
                                    className="text-muted-foreground"
                                >
                                    No staff to show.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </DataTable>

                <h2 className="mt-8 mb-2 text-base font-semibold">
                    Shift records
                </h2>
                <DataTable label="Shift records">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Timed in</th>
                            <th>Timed out</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        {shifts.data.map((shift) => (
                            <tr key={shift.id}>
                                <td>{shift.name}</td>
                                <td>{roleLabels[shift.role]}</td>
                                <td>
                                    <span className="whitespace-nowrap">
                                        {formatTime(shift.timed_in_at)}
                                    </span>
                                    {shift.timed_in_by_other &&
                                        ` (by ${shift.timed_in_by_name})`}
                                    {shift.timed_in_device &&
                                        ` on ${shift.timed_in_device}`}
                                </td>
                                <td>
                                    <span className="whitespace-nowrap">
                                        {shift.timed_out_at
                                            ? formatTime(shift.timed_out_at)
                                            : 'Still timed in'}
                                    </span>
                                    {shift.timed_out_by_other &&
                                        ` (by ${shift.timed_out_by_name})`}
                                    {shift.timed_out_device &&
                                        ` on ${shift.timed_out_device}`}
                                </td>
                                <td>
                                    {shift.is_long &&
                                        'Over 16 hours: check this shift'}
                                </td>
                            </tr>
                        ))}
                        {shifts.data.length === 0 && (
                            <tr>
                                <td
                                    colSpan={5}
                                    className="text-muted-foreground"
                                >
                                    No shifts recorded yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </DataTable>

                <PageLinks pages={shifts} />
            </Page>
        </>
    );
}
