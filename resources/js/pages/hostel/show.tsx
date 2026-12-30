import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Moon, Plus, UserPlus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { SelectField } from '@/components/classwork/class-fields';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import {
    StudentPicker,
    type StudentChoice,
} from '@/components/classwork/student-picker';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Pill, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index, show } from '@/routes/hostel';
import { leave, move, store as place } from '@/routes/hostel/residents';
import { show as rollCall } from '@/routes/hostel/roll-call';
import {
    destroy as destroyRoom,
    store as storeRoom,
    update as updateRoom,
} from '@/routes/hostel/rooms';

type Resident = {
    id: number;
    joinedOn: string;
    student: {
        id: number | null;
        name: string;
        number: string | null;
        class: string | null;
        problems: ('left' | 'branch')[];
    };
};
type Room = {
    id: number;
    name: string;
    beds: number;
    taken: number;
    residents: Resident[];
};
type Past = {
    id: number;
    name: string;
    room: string;
    joinedOn: string;
    leftOn: string;
    reason: string | null;
};
type Props = {
    hostel: {
        id: number;
        name: string;
        gender: 'male' | 'female';
        branch: string | null;
        warden: string | null;
        isActive: boolean;
    };
    rooms: Room[];
    past: Paginated<Past>;
    filters: { search: string };
    canManage: boolean;
    classes: Option[];
    students?: StudentChoice[];
    today: string;
};

type Open =
    | { kind: 'place' }
    | { kind: 'room'; room?: Room }
    | { kind: 'deleteRoom'; room: Room }
    | { kind: 'move'; resident: Resident; from: Room }
    | { kind: 'leave'; resident: Resident };

export default function HostelPage({
    hostel,
    rooms,
    past,
    filters,
    canManage,
    classes,
    students,
    today,
}: Props) {
    const { t, n, locale } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const [open, setOpen] = useState<Open | null>(null);
    const { processing, options } = useSave();
    const close = () => setOpen(null);
    const free = rooms.filter((room) => room.taken < room.beds);
    // While searching, only the rooms with a match are shown.
    const shown = filters.search
        ? rooms.filter((room) => room.residents.length > 0)
        : rooms;

    function find(value: string) {
        router.get(show.url(hostel.id), value ? { search: value } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <AdminPageContent>
            <Head title={hostel.name} />
            <Button asChild variant="ghost" size="sm" className="self-start">
                <Link href={index.url()}>
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    {t('hostel.all')}
                </Link>
            </Button>
            <AdminPageHeader
                title={hostel.name}
                description={[
                    t(`hostel.${hostel.gender}`),
                    hostel.branch ?? t('hostel.allBranches'),
                    hostel.warden
                        ? `${t('hostel.warden')}: ${hostel.warden}`
                        : t('hostel.noWarden'),
                    ...(hostel.isActive ? [] : [t('hostel.closed')]),
                ].join(' · ')}
                actions={
                    <>
                        {canManage && hostel.isActive && (
                            <Button
                                onClick={() => setOpen({ kind: 'place' })}
                                disabled={free.length === 0}
                            >
                                <UserPlus className="size-4" />
                                {t('hostel.give')}
                            </Button>
                        )}
                        {canManage && (
                            <Button
                                variant="outline"
                                onClick={() => setOpen({ kind: 'room' })}
                            >
                                <Plus className="size-4" />
                                {t('hostel.addRoom')}
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={rollCall.url(hostel.id)}>
                                <Moon className="size-4" />
                                {t('hostel.rollCall')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={`/hostel/${hostel.id}/gate-passes`}>
                                {t('hostel.gatePasses')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={`/hostel/${hostel.id}/visits`}>
                                {t('hostel.visits')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={`/hostel/${hostel.id}/prayer-attendance`}>
                                {t('hostel.prayerTitle')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={`/hostel/${hostel.id}/health-visits`}>
                                {t('hostel.healthTitle')}
                            </Link>
                        </Button>
                    </>
                }
            />

            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    find(search);
                }}
                className={`${cardClass} flex flex-wrap items-end gap-3`}
            >
                <Field label={t('hostel.search')} className="min-w-0 flex-1">
                    <input
                        type="search"
                        maxLength={100}
                        className={inputClass}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </Field>
                <Button type="submit">{t('finance.show')}</Button>
            </form>

            {shown.length === 0 ? (
                <EmptyCard>
                    {t(filters.search ? 'hostel.noMatches' : 'hostel.noRooms')}
                </EmptyCard>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2 2xl:grid-cols-3">
                    {shown.map((room) => (
                        <li
                            key={room.id}
                            className={`${cardClass} flex min-w-0 flex-col gap-3`}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-base font-semibold break-words">
                                    <bdi>
                                        {t('hostel.roomNamed', {
                                            name: room.name,
                                        })}
                                    </bdi>
                                </h2>
                                <Pill
                                    tone={
                                        room.taken >= room.beds
                                            ? 'quiet'
                                            : 'good'
                                    }
                                >
                                    {t('hostel.taken', {
                                        taken: n(room.taken),
                                        beds: n(room.beds),
                                    })}
                                </Pill>
                            </div>

                            {room.residents.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('hostel.nobody')}
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {room.residents.map((resident) => (
                                        <li
                                            key={resident.id}
                                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium break-words">
                                                    <bdi>
                                                        {resident.student.name}
                                                    </bdi>{' '}
                                                    {resident.student.problems.map(
                                                        (problem) => (
                                                            <Pill
                                                                key={problem}
                                                                tone="bad"
                                                            >
                                                                {t(
                                                                    `hostel.problem.${problem}`,
                                                                )}
                                                            </Pill>
                                                        ),
                                                    )}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        resident.student.number,
                                                        resident.student.class,
                                                        t('hostel.since', {
                                                            date: formatDate(
                                                                resident.joinedOn,
                                                                locale,
                                                            ),
                                                        }),
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setOpen({
                                                            kind: 'move',
                                                            resident,
                                                            from: room,
                                                        })
                                                    }
                                                >
                                                    {t('hostel.move')}
                                                </Button>
                                                {canManage && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setOpen({
                                                                kind: 'leave',
                                                                resident,
                                                            })
                                                        }
                                                    >
                                                        {t('hostel.leave')}
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {canManage && (
                                <div className="mt-auto flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setOpen({ kind: 'room', room })
                                        }
                                    >
                                        {t('hostel.changeRoom')}
                                    </Button>
                                    {room.taken === 0 && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setOpen({
                                                    kind: 'deleteRoom',
                                                    room,
                                                })
                                            }
                                        >
                                            {t('hostel.deleteRoom')}
                                        </Button>
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {past.data.length > 0 && (
                <Panel title={t('hostel.past')}>
                    <Table
                        label={t('hostel.past')}
                        rows={past.data}
                        columns={[
                            {
                                label: t('hostel.student'),
                                main: true,
                                cell: (row) => <bdi>{row.name}</bdi>,
                            },
                            {
                                label: t('hostel.room'),
                                cell: (row) => <bdi>{row.room}</bdi>,
                            },
                            {
                                label: t('hostel.from'),
                                cell: (row) => formatDate(row.joinedOn, locale),
                            },
                            {
                                label: t('hostel.to'),
                                cell: (row) => (
                                    <>
                                        {formatDate(row.leftOn, locale)}
                                        {row.reason && (
                                            <p className="text-xs text-muted-foreground">
                                                <bdi>{row.reason}</bdi>
                                            </p>
                                        )}
                                    </>
                                ),
                            },
                        ]}
                    />
                    <Pager links={past.links} />
                </Panel>
            )}

            {open?.kind === 'place' && (
                <PlaceForm
                    hostelId={hostel.id}
                    rooms={free}
                    classes={classes}
                    students={students}
                    today={today}
                    onClose={close}
                />
            )}
            {open?.kind === 'room' && (
                <RoomForm
                    hostelId={hostel.id}
                    room={open.room}
                    onClose={close}
                />
            )}
            {open?.kind === 'move' && (
                <MoveForm
                    resident={open.resident}
                    rooms={free.filter((room) => room.id !== open.from.id)}
                    today={today}
                    onClose={close}
                />
            )}
            {open?.kind === 'leave' && (
                <LeaveForm
                    resident={open.resident}
                    today={today}
                    onClose={close}
                />
            )}
            {open?.kind === 'deleteRoom' && (
                <ConfirmDialog
                    title={t('hostel.deleteRoom')}
                    text={t('hostel.deleteRoomHint', { name: open.room.name })}
                    action={t('hostel.deleteRoom')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            destroyRoom.url(open.room.id),
                            options(close),
                        )
                    }
                    onClose={close}
                />
            )}
        </AdminPageContent>
    );
}

const roomOptions = (rooms: Room[], label: (room: Room) => string) =>
    rooms.map((room) => ({ id: room.id, name: label(room) }));

function useRoomLabel() {
    const { t, n } = useI18n();

    return (room: Room) =>
        `${t('hostel.roomNamed', { name: room.name })} (${t('hostel.taken', { taken: n(room.taken), beds: n(room.beds) })})`;
}

function DayField({
    label,
    value,
    today,
    error,
    onChange,
}: {
    label: string;
    value: string;
    today: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field label={label} error={error}>
            <input
                type="date"
                required
                max={today}
                className={inputClass}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </Field>
    );
}

function PlaceForm({
    hostelId,
    rooms,
    classes,
    students,
    today,
    onClose,
}: {
    hostelId: number;
    rooms: Room[];
    classes: Option[];
    students?: StudentChoice[];
    today: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const roomLabel = useRoomLabel();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        student_id: '',
        room_id: '',
        joined_on: today,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('hostel.give')}
            text={t('hostel.giveHint')}
            onClose={onClose}
            onSubmit={() =>
                router.post(place.url(hostelId), form, options(onClose))
            }
        >
            <StudentPicker
                classes={classes}
                students={students}
                value={form.student_id}
                error={errors.student_id}
                onChange={(student_id) => set({ student_id })}
            />
            <SelectField
                label={t('hostel.room')}
                value={form.room_id}
                options={roomOptions(rooms, roomLabel)}
                required
                error={errors.room_id}
                onChange={(room_id) => set({ room_id })}
            />
            <DayField
                label={t('hostel.joinedOn')}
                value={form.joined_on}
                today={today}
                error={errors.joined_on}
                onChange={(joined_on) => set({ joined_on })}
            />
            <FormButtons
                label={t('hostel.give')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function RoomForm({
    hostelId,
    room,
    onClose,
}: {
    hostelId: number;
    room?: Room;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        name: room?.name ?? '',
        beds: String(room?.beds ?? 4),
    });

    return (
        <FormDialog
            title={t(room ? 'hostel.changeRoom' : 'hostel.addRoom')}
            onClose={onClose}
            onSubmit={() =>
                room
                    ? router.put(
                          updateRoom.url(room.id),
                          form,
                          options(onClose),
                      )
                    : router.post(
                          storeRoom.url(hostelId),
                          form,
                          options(onClose),
                      )
            }
        >
            <Field label={t('hostel.roomName')} error={errors.name}>
                <input
                    className={inputClass}
                    required
                    maxLength={50}
                    value={form.name}
                    onChange={(event) =>
                        setForm({ ...form, name: event.target.value })
                    }
                />
            </Field>
            <Field
                label={t('hostel.beds')}
                hint={t('hostel.bedsHint')}
                error={errors.beds}
            >
                <input
                    type="number"
                    inputMode="numeric"
                    dir="ltr"
                    min={0}
                    max={200}
                    required
                    className={`${inputClass} text-start`}
                    value={form.beds}
                    onChange={(event) =>
                        setForm({ ...form, beds: event.target.value })
                    }
                />
            </Field>
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function MoveForm({
    resident,
    rooms,
    today,
    onClose,
}: {
    resident: Resident;
    rooms: Room[];
    today: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const roomLabel = useRoomLabel();
    const { processing, options } = useSave();
    const [form, setForm] = useState({ room_id: '', day: today });

    return (
        <FormDialog
            title={t('hostel.moveTitle', { name: resident.student.name })}
            onClose={onClose}
            onSubmit={() =>
                router.post(move.url(resident.id), form, options(onClose))
            }
        >
            <SelectField
                label={t('hostel.room')}
                value={form.room_id}
                options={roomOptions(rooms, roomLabel)}
                required
                error={errors.room_id ?? errors.message}
                onChange={(room_id) => setForm({ ...form, room_id })}
            />
            <DayField
                label={t('hostel.moveDay')}
                value={form.day}
                today={today}
                error={errors.day}
                onChange={(day) => setForm({ ...form, day })}
            />
            <FormButtons
                label={t('hostel.move')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function LeaveForm({
    resident,
    today,
    onClose,
}: {
    resident: Resident;
    today: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({ left_on: today, reason: '' });

    return (
        <FormDialog
            title={t('hostel.leaveTitle', { name: resident.student.name })}
            text={t('hostel.leaveHint')}
            onClose={onClose}
            onSubmit={() =>
                router.post(leave.url(resident.id), form, options(onClose))
            }
        >
            <DayField
                label={t('hostel.leftOn')}
                value={form.left_on}
                today={today}
                error={errors.left_on ?? errors.message}
                onChange={(left_on) => setForm({ ...form, left_on })}
            />
            <Field label={t('hostel.reason')} error={errors.reason}>
                <input
                    className={inputClass}
                    maxLength={255}
                    value={form.reason}
                    onChange={(event) =>
                        setForm({ ...form, reason: event.target.value })
                    }
                />
            </Field>
            <FormButtons
                label={t('hostel.leave')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
