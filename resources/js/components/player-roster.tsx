import { router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

export type RosterPlayer = {
    id: number;
    name: string;
    squad_number: number | null;
    active: boolean;
};

type PlayerFormData = {
    name: string;
    squad_number: number | null;
    active: boolean;
};

type PlayerRosterProps = {
    players: RosterPlayer[];
    storeUrl: string;
    playerUrl: (playerId: number) => string;
    title: string;
    description?: string;
    emptyDescription?: string;
    headerBefore?: ReactNode;
};

const emptyForm: PlayerFormData = {
    name: '',
    squad_number: null,
    active: true,
};

export function PlayerRoster({
    players,
    storeUrl,
    playerUrl,
    description,
    emptyDescription = 'Add your first player to start building the squad.',
    headerBefore,
}: PlayerRosterProps) {
    const { auth } = usePage().props;
    const canDelete = auth.user?.role === 'super_admin';

    const [formOpen, setFormOpen] = useState(false);
    const [editingPlayer, setEditingPlayer] = useState<RosterPlayer | null>(
        null,
    );
    const [deleteTarget, setDeleteTarget] = useState<RosterPlayer | null>(null);
    const [deleting, setDeleting] = useState(false);

    const form = useForm<PlayerFormData>(emptyForm);

    const openCreate = () => {
        setEditingPlayer(null);
        form.clearErrors();
        form.setData(emptyForm);
        setFormOpen(true);
    };

    const openEdit = (player: RosterPlayer) => {
        setEditingPlayer(player);
        form.clearErrors();
        form.setData({
            name: player.name,
            squad_number: player.squad_number,
            active: player.active,
        });
        setFormOpen(true);
    };

    const closeForm = () => {
        setFormOpen(false);
        setEditingPlayer(null);
        form.reset();
    };

    const submitPlayer = (event: FormEvent) => {
        event.preventDefault();

        if (editingPlayer !== null) {
            form.put(playerUrl(editingPlayer.id), {
                preserveScroll: true,
                onSuccess: () => closeForm(),
            });

            return;
        }

        form.post(storeUrl, {
            preserveScroll: true,
            onSuccess: () => closeForm(),
        });
    };

    const confirmDelete = () => {
        if (deleteTarget === null) {
            return;
        }

        setDeleting(true);

        router.delete(playerUrl(deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <>
            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editingPlayer ? 'Edit player' : 'Add player'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingPlayer
                                ? 'Update player details or active status.'
                                : 'Add a new player to the squad.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitPlayer} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="player-name">Name</Label>
                            <Input
                                id="player-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                required
                                placeholder="Player name"
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="player-squad-number">
                                Squad number
                            </Label>
                            <Input
                                id="player-squad-number"
                                type="number"
                                min={0}
                                max={999}
                                value={form.data.squad_number ?? ''}
                                onChange={(event) =>
                                    form.setData(
                                        'squad_number',
                                        event.target.value === ''
                                            ? null
                                            : Number(event.target.value),
                                    )
                                }
                                placeholder="Optional"
                            />
                            <InputError message={form.errors.squad_number} />
                        </div>

                        <div className="flex items-center gap-3">
                            <Checkbox
                                id="player-active"
                                checked={form.data.active}
                                onCheckedChange={(checked) =>
                                    form.setData('active', checked === true)
                                }
                            />
                            <Label htmlFor="player-active">Active</Label>
                        </div>
                        <InputError message={form.errors.active} />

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
                                {editingPlayer ? 'Save changes' : 'Add player'}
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
                                : 'Delete player?'}
                        </DialogTitle>
                        <DialogDescription>
                            This permanently deletes the player from the roster
                            and leaderboards. Past matches will show “Player
                            removed”. Team totals and results stay the same.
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
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {headerBefore}

                <div className="flex items-center justify-between gap-4">
                    {description ? (
                        <p className="text-muted-foreground text-sm">
                            {description}
                        </p>
                    ) : (
                        <span />
                    )}
                    <Button type="button" onClick={openCreate}>
                        Add player
                    </Button>
                </div>

                {players.length === 0 ? (
                    <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col items-center justify-center gap-2 rounded-xl border px-6 py-16 text-center">
                        <p className="text-lg font-medium">No players yet</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {emptyDescription}
                        </p>
                        <Button
                            type="button"
                            className="mt-2"
                            onClick={openCreate}
                        >
                            Add player
                        </Button>
                    </div>
                ) : (
                    <>
                        <div className="border-sidebar-border/70 dark:border-sidebar-border hidden rounded-xl border md:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Squad #</TableHead>
                                        <TableHead>Name</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {players.map((player) => (
                                        <TableRow key={player.id}>
                                            <TableCell>
                                                {player.squad_number ?? '—'}
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {player.name}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={
                                                        player.active
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {player.active
                                                        ? 'Active'
                                                        : 'Inactive'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="space-x-2 text-right">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        openEdit(player)
                                                    }
                                                >
                                                    Edit
                                                </Button>
                                                {canDelete ? (
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="sm"
                                                        onClick={() =>
                                                            setDeleteTarget(
                                                                player,
                                                            )
                                                        }
                                                    >
                                                        Delete
                                                    </Button>
                                                ) : null}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="space-y-3 md:hidden">
                            {players.map((player) => (
                                <div
                                    key={player.id}
                                    className="border-sidebar-border/70 dark:border-sidebar-border flex items-center gap-2 rounded-xl border p-3"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-base font-semibold">
                                            {player.name}
                                        </p>
                                        <p className="text-muted-foreground text-sm">
                                            Squad #{player.squad_number ?? '—'}
                                        </p>
                                    </div>
                                    <Badge
                                        variant={
                                            player.active
                                                ? 'default'
                                                : 'secondary'
                                        }
                                        className="shrink-0"
                                    >
                                        {player.active ? 'Active' : 'Inactive'}
                                    </Badge>
                                    <div className="flex shrink-0 items-center">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-9"
                                            onClick={() => openEdit(player)}
                                            aria-label={`Edit ${player.name}`}
                                        >
                                            <Pencil className="size-4" />
                                        </Button>
                                        {canDelete ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="text-destructive hover:text-destructive size-9"
                                                onClick={() =>
                                                    setDeleteTarget(player)
                                                }
                                                aria-label={`Delete ${player.name}`}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        ) : null}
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
