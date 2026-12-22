import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CalendarRange } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Manager = {
    id: number;
    name: string;
};

type Season = {
    id: number;
    name: string;
    starts_on: string | null;
    ends_on: string | null;
    fixtures_count: number;
    managers: Manager[];
    team?: { id: number; name: string } | null;
};

type PageProps = {
    seasons: Season[];
    canManageSeasons: boolean;
};

type SeasonFormData = {
    name: string;
    starts_on: string;
    ends_on: string;
};

const emptyForm: SeasonFormData = {
    name: '',
    starts_on: '',
    ends_on: '',
};

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function SeasonsIndex({ seasons, canManageSeasons }: PageProps) {
    const { auth } = usePage().props;
    const canManage = canManageSeasons || auth.user?.role === 'super_admin';
    const [formOpen, setFormOpen] = useState(false);
    const [editingSeason, setEditingSeason] = useState<Season | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Season | null>(null);
    const [deleting, setDeleting] = useState(false);

    const form = useForm<SeasonFormData>(emptyForm);

    const openCreate = () => {
        setEditingSeason(null);
        form.clearErrors();
        form.setData(emptyForm);
        setFormOpen(true);
    };

    const openEdit = (season: Season) => {
        setEditingSeason(season);
        form.clearErrors();
        form.setData({
            name: season.name,
            starts_on: season.starts_on?.slice(0, 10) ?? '',
            ends_on: season.ends_on?.slice(0, 10) ?? '',
        });
        setFormOpen(true);
    };

    const closeForm = () => {
        setFormOpen(false);
        setEditingSeason(null);
        form.reset();
        form.clearErrors();
    };

    const submitSeason = (event: FormEvent) => {
        event.preventDefault();

        form.transform((data) => ({
            name: data.name,
            starts_on: data.starts_on || null,
            ends_on: data.ends_on || null,
        }));

        if (editingSeason !== null) {
            form.put(`/seasons/${editingSeason.id}`, {
                preserveScroll: true,
                onSuccess: () => closeForm(),
            });

            return;
        }

        form.post('/seasons', {
            preserveScroll: true,
            onSuccess: () => closeForm(),
        });
    };

    const confirmDelete = () => {
        if (deleteTarget === null) {
            return;
        }

        setDeleting(true);

        router.delete(`/seasons/${deleteTarget.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <>
            <Head title="Seasons" />

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editingSeason ? 'Edit season' : 'Add season'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingSeason
                                ? 'Update the season name or dates.'
                                : 'Create a season for fixtures and managers.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitSeason} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="season-name">Name</Label>
                            <Input
                                id="season-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                required
                                placeholder="e.g. GoMammoth - Sep 2026"
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="season-starts-on">Start date</Label>
                            <Input
                                id="season-starts-on"
                                type="date"
                                value={form.data.starts_on}
                                onChange={(event) =>
                                    form.setData(
                                        'starts_on',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.starts_on} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="season-ends-on">End date</Label>
                            <Input
                                id="season-ends-on"
                                type="date"
                                value={form.data.ends_on}
                                onChange={(event) =>
                                    form.setData('ends_on', event.target.value)
                                }
                            />
                            <InputError message={form.errors.ends_on} />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeForm}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <Spinner />}
                                {editingSeason ? 'Save changes' : 'Add season'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleteTarget(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {deleteTarget?.name
                                ? `Delete ${deleteTarget.name}?`
                                : 'Delete season?'}
                        </DialogTitle>
                        <DialogDescription>
                            Seasons with fixtures cannot be deleted. Empty
                            seasons can be removed safely.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeleteTarget(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={
                                deleting ||
                                (deleteTarget?.fixtures_count ?? 0) > 0
                            }
                            onClick={confirmDelete}
                        >
                            {deleting && <Spinner />}
                            Delete season
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {canManage ? (
                    <div className="flex items-center justify-end gap-4">
                        <Button type="button" onClick={openCreate}>
                            Add season
                        </Button>
                    </div>
                ) : null}

                {seasons.length === 0 ? (
                    <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col items-center justify-center gap-2 rounded-xl border px-6 py-16 text-center">
                        <CalendarRange className="text-muted-foreground size-8" />
                        <p className="text-lg font-medium">No seasons yet</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {canManage
                                ? 'Add a season before creating fixtures.'
                                : 'No seasons are assigned to you yet.'}
                        </p>
                        {canManage ? (
                            <Button
                                type="button"
                                className="mt-2"
                                onClick={openCreate}
                            >
                                Add season
                            </Button>
                        ) : null}
                    </div>
                ) : (
                    <>
                        <div className="border-sidebar-border/70 dark:border-sidebar-border hidden rounded-xl border md:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Name</TableHead>
                                        <TableHead>Dates</TableHead>
                                        <TableHead>Fixtures</TableHead>
                                        <TableHead>Managers</TableHead>
                                        {canManage ? (
                                            <TableHead className="text-right">
                                                Actions
                                            </TableHead>
                                        ) : null}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {seasons.map((season) => (
                                        <TableRow key={season.id}>
                                            <TableCell className="font-medium">
                                                {season.name}
                                            </TableCell>
                                            <TableCell>
                                                {season.starts_on ||
                                                season.ends_on
                                                    ? `${formatDate(season.starts_on)} – ${formatDate(season.ends_on)}`
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                {season.fixtures_count}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1">
                                                    {season.managers.length ===
                                                    0 ? (
                                                        <span className="text-muted-foreground text-sm">
                                                            None
                                                        </span>
                                                    ) : (
                                                        season.managers.map(
                                                            (manager) => (
                                                                <Badge
                                                                    key={
                                                                        manager.id
                                                                    }
                                                                    variant="secondary"
                                                                >
                                                                    {
                                                                        manager.name
                                                                    }
                                                                </Badge>
                                                            ),
                                                        )
                                                    )}
                                                </div>
                                            </TableCell>
                                            {canManage ? (
                                                <TableCell className="space-x-2 text-right">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openEdit(season)
                                                        }
                                                    >
                                                        Edit
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="sm"
                                                        disabled={
                                                            season.fixtures_count >
                                                            0
                                                        }
                                                        onClick={() =>
                                                            setDeleteTarget(
                                                                season,
                                                            )
                                                        }
                                                    >
                                                        Delete
                                                    </Button>
                                                </TableCell>
                                            ) : null}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="space-y-3 md:hidden">
                            {seasons.map((season) => (
                                <div
                                    key={season.id}
                                    className="border-sidebar-border/70 dark:border-sidebar-border space-y-3 rounded-xl border p-3"
                                >
                                    <div>
                                        <p className="text-base font-semibold">
                                            {season.name}
                                        </p>
                                        <p className="text-muted-foreground text-sm">
                                            {season.fixtures_count}{' '}
                                            {season.fixtures_count === 1
                                                ? 'fixture'
                                                : 'fixtures'}
                                        </p>
                                    </div>
                                    {canManage ? (
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="flex-1"
                                                onClick={() => openEdit(season)}
                                            >
                                                Edit
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                size="sm"
                                                className="flex-1"
                                                disabled={
                                                    season.fixtures_count > 0
                                                }
                                                onClick={() =>
                                                    setDeleteTarget(season)
                                                }
                                            >
                                                Delete
                                            </Button>
                                        </div>
                                    ) : null}
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

SeasonsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Seasons',
            href: '/seasons',
        },
    ],
};
