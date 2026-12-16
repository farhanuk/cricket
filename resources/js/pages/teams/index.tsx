import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Trash2, Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import Heading from '@/components/heading';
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

type Team = {
    id: number;
    name: string;
    short_name: string | null;
    is_primary: boolean;
    players_count: number;
};

type PageProps = {
    teams: Team[];
};

type TeamFormData = {
    name: string;
    short_name: string;
};

const emptyForm: TeamFormData = {
    name: '',
    short_name: '',
};

export default function TeamsIndex({ teams }: PageProps) {
    const [formOpen, setFormOpen] = useState(false);
    const [editingTeam, setEditingTeam] = useState<Team | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Team | null>(null);
    const [deleting, setDeleting] = useState(false);

    const form = useForm<TeamFormData>(emptyForm);

    const openCreate = () => {
        setEditingTeam(null);
        form.clearErrors();
        form.setData(emptyForm);
        setFormOpen(true);
    };

    const openEdit = (team: Team) => {
        setEditingTeam(team);
        form.clearErrors();
        form.setData({
            name: team.name,
            short_name: team.short_name ?? '',
        });
        setFormOpen(true);
    };

    const closeForm = () => {
        setFormOpen(false);
        setEditingTeam(null);
        form.reset();
    };

    const submitTeam = (event: FormEvent) => {
        event.preventDefault();

        if (editingTeam !== null) {
            form.put(`/teams/${editingTeam.id}`, {
                preserveScroll: true,
                onSuccess: () => closeForm(),
            });

            return;
        }

        form.post('/teams', {
            preserveScroll: true,
            onSuccess: () => closeForm(),
        });
    };

    const confirmDelete = () => {
        if (deleteTarget === null) {
            return;
        }

        setDeleting(true);

        router.delete(`/teams/${deleteTarget.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <>
            <Head title="Teams" />

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editingTeam ? 'Edit team' : 'Add team'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingTeam
                                ? 'Update team name or short name.'
                                : 'Add a new team to manage its roster.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitTeam} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="team-name">Name</Label>
                            <Input
                                id="team-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                required
                                placeholder="Team name"
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="team-short-name">Short name</Label>
                            <Input
                                id="team-short-name"
                                value={form.data.short_name}
                                onChange={(event) =>
                                    form.setData(
                                        'short_name',
                                        event.target.value,
                                    )
                                }
                                maxLength={20}
                                placeholder="Optional (e.g. DTS)"
                            />
                            <InputError message={form.errors.short_name} />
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
                                {editingTeam ? 'Save changes' : 'Add team'}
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
                                : 'Delete team?'}
                        </DialogTitle>
                        <DialogDescription>
                            Teams referenced by fixtures or with players who
                            have recorded deliveries cannot be deleted.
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
                            disabled={deleting}
                            onClick={confirmDelete}
                        >
                            {deleting && <Spinner />}
                            Delete team
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading title="Teams" />
                    <Button type="button" onClick={openCreate}>
                        Add team
                    </Button>
                </div>

                {teams.length === 0 ? (
                    <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col items-center justify-center gap-2 rounded-xl border px-6 py-16 text-center">
                        <p className="text-lg font-medium">No teams yet</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            Add a team to start managing squads and opposition
                            rosters.
                        </p>
                        <Button
                            type="button"
                            className="mt-2"
                            onClick={openCreate}
                        >
                            Add team
                        </Button>
                    </div>
                ) : (
                    <>
                        <div className="border-sidebar-border/70 dark:border-sidebar-border hidden rounded-xl border md:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Name</TableHead>
                                        <TableHead>Short name</TableHead>
                                        <TableHead>Players</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {teams.map((team) => (
                                        <TableRow key={team.id}>
                                            <TableCell className="font-medium">
                                                <div className="flex items-center gap-2">
                                                    <span>{team.name}</span>
                                                    {team.is_primary && (
                                                        <Badge variant="default">
                                                            Primary
                                                        </Badge>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {team.short_name ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {team.players_count}
                                            </TableCell>
                                            <TableCell className="space-x-2 text-right">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={`/teams/${team.id}/players`}
                                                    >
                                                        Players
                                                    </Link>
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        openEdit(team)
                                                    }
                                                >
                                                    Edit
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="destructive"
                                                    size="sm"
                                                    disabled={team.is_primary}
                                                    onClick={() =>
                                                        setDeleteTarget(team)
                                                    }
                                                >
                                                    Delete
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="space-y-3 md:hidden">
                            {teams.map((team) => (
                                <div
                                    key={team.id}
                                    className="border-sidebar-border/70 dark:border-sidebar-border flex items-center gap-2 rounded-xl border p-3"
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2">
                                            <p className="truncate text-base font-semibold">
                                                {team.name}
                                            </p>
                                            {team.is_primary && (
                                                <Badge
                                                    variant="default"
                                                    className="shrink-0"
                                                >
                                                    Primary
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-muted-foreground text-sm">
                                            {team.short_name
                                                ? `${team.short_name} · `
                                                : ''}
                                            {team.players_count}{' '}
                                            {team.players_count === 1
                                                ? 'player'
                                                : 'players'}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-9"
                                            asChild
                                        >
                                            <Link
                                                href={`/teams/${team.id}/players`}
                                                aria-label={`Manage ${team.name} roster`}
                                            >
                                                <Users className="size-4" />
                                            </Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-9"
                                            onClick={() => openEdit(team)}
                                            aria-label={`Edit ${team.name}`}
                                        >
                                            <Pencil className="size-4" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="text-destructive hover:text-destructive size-9"
                                            disabled={team.is_primary}
                                            onClick={() =>
                                                setDeleteTarget(team)
                                            }
                                            aria-label={`Delete ${team.name}`}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

TeamsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Teams',
            href: '/teams',
        },
    ],
};
