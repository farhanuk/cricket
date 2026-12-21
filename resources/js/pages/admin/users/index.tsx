import { Head, router, useForm } from '@inertiajs/react';
import { Users, X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Role = 'super_admin' | 'season_manager';

type SeasonOption = {
    id: number;
    name: string;
    team?: { id: number; name: string } | null;
};

type ManagedSeason = {
    id: number;
    name: string;
};

type AdminUser = {
    id: number;
    name: string;
    email: string;
    role: Role;
    managed_seasons: ManagedSeason[];
};

type PageProps = {
    users: AdminUser[];
    seasons: SeasonOption[];
    generatedPassword: string | null;
};

type CreateFormData = {
    name: string;
    email: string;
    password: string;
    role: Role;
    season_ids: number[];
};

type EditFormData = {
    name: string;
    role: Role;
    season_ids: number[];
};

type AssignFormData = {
    season_id: string;
};

type PasswordFormData = {
    password: string;
    password_confirmation: string;
};

const emptyCreateForm: CreateFormData = {
    name: '',
    email: '',
    password: '',
    role: 'season_manager',
    season_ids: [],
};

function generatePassword(): string {
    const alphabet =
        'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%';
    const bytes = new Uint32Array(12);
    crypto.getRandomValues(bytes);

    return Array.from(bytes, (value) => alphabet[value % alphabet.length]).join(
        '',
    );
}

function seasonLabel(season: SeasonOption): string {
    if (season.team?.name) {
        return `${season.name} (${season.team.name})`;
    }

    return season.name;
}

function roleLabel(role: Role): string {
    return role === 'super_admin' ? 'Super admin' : 'Season manager';
}

function toggleSeasonId(ids: number[], seasonId: number): number[] {
    return ids.includes(seasonId)
        ? ids.filter((id) => id !== seasonId)
        : [...ids, seasonId];
}

export default function AdminUsersIndex({
    users,
    seasons,
    generatedPassword,
}: PageProps) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editingUser, setEditingUser] = useState<AdminUser | null>(null);
    const [assignTarget, setAssignTarget] = useState<AdminUser | null>(null);
    const [passwordTarget, setPasswordTarget] = useState<AdminUser | null>(
        null,
    );
    const [passwordReveal, setPasswordReveal] = useState<string | null>(null);
    const [unassigningKey, setUnassigningKey] = useState<string | null>(null);

    const createForm = useForm<CreateFormData>(emptyCreateForm);
    const editForm = useForm<EditFormData>({
        name: '',
        role: 'season_manager',
        season_ids: [],
    });
    const assignForm = useForm<AssignFormData>({ season_id: '' });
    const passwordForm = useForm<PasswordFormData>({
        password: '',
        password_confirmation: '',
    });

    useEffect(() => {
        if (generatedPassword) {
            setPasswordReveal(generatedPassword);
        }
    }, [generatedPassword]);

    const assignedIds = new Set(
        assignTarget?.managed_seasons.map((season) => season.id) ?? [],
    );
    const assignableSeasons = seasons.filter(
        (season) => !assignedIds.has(season.id),
    );

    const openCreate = () => {
        createForm.clearErrors();
        createForm.setData(emptyCreateForm);
        setCreateOpen(true);
    };

    const closeCreate = () => {
        setCreateOpen(false);
        createForm.reset();
        createForm.clearErrors();
    };

    const openEdit = (user: AdminUser) => {
        editForm.clearErrors();
        editForm.setData({
            name: user.name,
            role: user.role,
            season_ids: user.managed_seasons.map((season) => season.id),
        });
        setEditingUser(user);
    };

    const closeEdit = () => {
        setEditingUser(null);
        editForm.reset();
        editForm.clearErrors();
    };

    const openAssign = (user: AdminUser) => {
        assignForm.clearErrors();
        assignForm.setData({ season_id: '' });
        setAssignTarget(user);
    };

    const closeAssign = () => {
        setAssignTarget(null);
        assignForm.reset();
        assignForm.clearErrors();
    };

    const openPasswordReset = (user: AdminUser) => {
        passwordForm.clearErrors();
        passwordForm.reset();
        setPasswordTarget(user);
    };

    const closePasswordReset = () => {
        setPasswordTarget(null);
        passwordForm.reset();
        passwordForm.clearErrors();
    };

    const submitCreate = (event: FormEvent) => {
        event.preventDefault();

        createForm.transform((data) => ({
            name: data.name,
            email: data.email,
            password: data.password || null,
            role: data.role,
            season_ids: data.role === 'season_manager' ? data.season_ids : [],
        }));

        createForm.post('/admin/users', {
            preserveScroll: true,
            onSuccess: () => closeCreate(),
        });
    };

    const submitEdit = (event: FormEvent) => {
        event.preventDefault();

        if (editingUser === null) {
            return;
        }

        editForm.transform((data) => ({
            name: data.name,
            role: data.role,
            season_ids: data.role === 'season_manager' ? data.season_ids : [],
        }));

        editForm.put(`/admin/users/${editingUser.id}`, {
            preserveScroll: true,
            onSuccess: () => closeEdit(),
        });
    };

    const submitAssign = (event: FormEvent) => {
        event.preventDefault();

        if (assignTarget === null) {
            return;
        }

        assignForm.transform((data) => ({
            season_id: data.season_id ? Number(data.season_id) : null,
        }));

        assignForm.post(`/admin/users/${assignTarget.id}/assign`, {
            preserveScroll: true,
            onSuccess: () => closeAssign(),
        });
    };

    const submitPasswordReset = (event: FormEvent) => {
        event.preventDefault();

        if (passwordTarget === null) {
            return;
        }

        passwordForm.put(`/admin/users/${passwordTarget.id}/password`, {
            preserveScroll: true,
            onSuccess: () => closePasswordReset(),
        });
    };

    const unassignSeason = (user: AdminUser, season: ManagedSeason) => {
        const key = `${user.id}:${season.id}`;
        setUnassigningKey(key);

        router.delete(`/admin/users/${user.id}/seasons/${season.id}`, {
            preserveScroll: true,
            onFinish: () => setUnassigningKey(null),
        });
    };

    return (
        <>
            <Head title="Users" />

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Add user</DialogTitle>
                        <DialogDescription>
                            Create an account and hand over the credentials —
                            nothing is emailed.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitCreate} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="user-name">Name</Label>
                            <Input
                                id="user-name"
                                value={createForm.data.name}
                                onChange={(event) =>
                                    createForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                required
                                placeholder="Name"
                            />
                            <InputError message={createForm.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="user-email">Email</Label>
                            <Input
                                id="user-email"
                                type="email"
                                value={createForm.data.email}
                                onChange={(event) =>
                                    createForm.setData(
                                        'email',
                                        event.target.value,
                                    )
                                }
                                required
                                placeholder="user@example.com"
                            />
                            <InputError message={createForm.errors.email} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="user-password">Password</Label>
                            <div className="flex gap-2">
                                <Input
                                    id="user-password"
                                    type="text"
                                    value={createForm.data.password}
                                    onChange={(event) =>
                                        createForm.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                    minLength={8}
                                    placeholder="Leave blank to generate"
                                    className="flex-1"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        createForm.setData(
                                            'password',
                                            generatePassword(),
                                        )
                                    }
                                >
                                    Generate
                                </Button>
                            </div>
                            <InputError message={createForm.errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="user-role">Role</Label>
                            <Select
                                value={createForm.data.role}
                                onValueChange={(value: Role) =>
                                    createForm.setData('role', value)
                                }
                            >
                                <SelectTrigger
                                    id="user-role"
                                    className="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="super_admin">
                                        Super admin
                                    </SelectItem>
                                    <SelectItem value="season_manager">
                                        Season manager
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={createForm.errors.role} />
                        </div>

                        {createForm.data.role === 'season_manager' && (
                            <div className="grid gap-2">
                                <Label>Seasons (optional)</Label>
                                {seasons.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">
                                        No seasons available yet.
                                    </p>
                                ) : (
                                    <div className="max-h-40 space-y-2 overflow-y-auto rounded-md border p-3">
                                        {seasons.map((season) => (
                                            <label
                                                key={season.id}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={createForm.data.season_ids.includes(
                                                        season.id,
                                                    )}
                                                    onChange={() =>
                                                        createForm.setData(
                                                            'season_ids',
                                                            toggleSeasonId(
                                                                createForm.data
                                                                    .season_ids,
                                                                season.id,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <span>
                                                    {seasonLabel(season)}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                )}
                                <InputError
                                    message={createForm.errors.season_ids}
                                />
                            </div>
                        )}

                        <DialogFooter className="gap-2 sm:gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeCreate}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={createForm.processing}
                            >
                                {createForm.processing && <Spinner />}
                                Create user
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={editingUser !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeEdit();
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {editingUser
                                ? `Edit ${editingUser.name}`
                                : 'Edit user'}
                        </DialogTitle>
                        <DialogDescription>
                            Update name, role, and season access for season
                            managers.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="edit-name">Name</Label>
                            <Input
                                id="edit-name"
                                value={editForm.data.name}
                                onChange={(event) =>
                                    editForm.setData('name', event.target.value)
                                }
                                required
                            />
                            <InputError message={editForm.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="edit-role">Role</Label>
                            <Select
                                value={editForm.data.role}
                                onValueChange={(value: Role) =>
                                    editForm.setData('role', value)
                                }
                            >
                                <SelectTrigger
                                    id="edit-role"
                                    className="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="super_admin">
                                        Super admin
                                    </SelectItem>
                                    <SelectItem value="season_manager">
                                        Season manager
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={editForm.errors.role} />
                        </div>

                        {editForm.data.role === 'season_manager' ? (
                            <div className="grid gap-2">
                                <Label>Seasons</Label>
                                {seasons.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">
                                        No seasons available yet.
                                    </p>
                                ) : (
                                    <div className="max-h-40 space-y-2 overflow-y-auto rounded-md border p-3">
                                        {seasons.map((season) => (
                                            <label
                                                key={season.id}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={editForm.data.season_ids.includes(
                                                        season.id,
                                                    )}
                                                    onChange={() =>
                                                        editForm.setData(
                                                            'season_ids',
                                                            toggleSeasonId(
                                                                editForm.data
                                                                    .season_ids,
                                                                season.id,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <span>
                                                    {seasonLabel(season)}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                )}
                                <InputError
                                    message={editForm.errors.season_ids}
                                />
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                Super admins can access every season —
                                assignment is not needed.
                            </p>
                        )}

                        <DialogFooter className="gap-2 sm:gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeEdit}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={editForm.processing}
                            >
                                {editForm.processing && <Spinner />}
                                Save changes
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={assignTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeAssign();
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {assignTarget
                                ? `Assign season to ${assignTarget.name}`
                                : 'Assign season'}
                        </DialogTitle>
                        <DialogDescription>
                            Season managers only see seasons they are assigned
                            to once scoping is enabled.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitAssign} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="assign-season">Season</Label>
                            <Select
                                value={assignForm.data.season_id || undefined}
                                onValueChange={(value) =>
                                    assignForm.setData('season_id', value)
                                }
                            >
                                <SelectTrigger
                                    id="assign-season"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Select a season" />
                                </SelectTrigger>
                                <SelectContent>
                                    {assignableSeasons.map((season) => (
                                        <SelectItem
                                            key={season.id}
                                            value={String(season.id)}
                                        >
                                            {seasonLabel(season)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={assignForm.errors.season_id} />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeAssign}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    assignForm.processing ||
                                    assignableSeasons.length === 0
                                }
                            >
                                {assignForm.processing && <Spinner />}
                                Assign
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={passwordTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closePasswordReset();
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {passwordTarget
                                ? `Reset password for ${passwordTarget.name}`
                                : 'Reset password'}
                        </DialogTitle>
                        <DialogDescription>
                            Set a new password for this user. They can sign in
                            with it immediately — nothing is emailed.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitPasswordReset} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="reset-password">New password</Label>
                            <PasswordInput
                                id="reset-password"
                                value={passwordForm.data.password}
                                onChange={(event) =>
                                    passwordForm.setData(
                                        'password',
                                        event.target.value,
                                    )
                                }
                                autoComplete="new-password"
                                required
                            />
                            <InputError
                                message={passwordForm.errors.password}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="reset-password-confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="reset-password-confirmation"
                                value={passwordForm.data.password_confirmation}
                                onChange={(event) =>
                                    passwordForm.setData(
                                        'password_confirmation',
                                        event.target.value,
                                    )
                                }
                                autoComplete="new-password"
                                required
                            />
                            <InputError
                                message={
                                    passwordForm.errors.password_confirmation
                                }
                            />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closePasswordReset}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={passwordForm.processing}
                            >
                                {passwordForm.processing && <Spinner />}
                                Save password
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={passwordReveal !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPasswordReveal(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Generated password</DialogTitle>
                        <DialogDescription>
                            Copy this now and share it with the user. It will
                            not be shown again.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="bg-muted rounded-md px-3 py-2 font-mono text-sm break-all">
                        {passwordReveal}
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            onClick={() => {
                                if (passwordReveal) {
                                    void navigator.clipboard.writeText(
                                        passwordReveal,
                                    );
                                }
                                setPasswordReveal(null);
                            }}
                        >
                            Copy and close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title="Users"
                        description="Manage accounts, roles, and season assignments."
                    />
                    <Button type="button" onClick={openCreate}>
                        Add user
                    </Button>
                </div>

                {users.length === 0 ? (
                    <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col items-center justify-center gap-2 rounded-xl border px-6 py-16 text-center">
                        <Users className="text-muted-foreground size-8" />
                        <p className="text-lg font-medium">No users yet</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            Create a user and choose their role.
                        </p>
                        <Button
                            type="button"
                            className="mt-2"
                            onClick={openCreate}
                        >
                            Add user
                        </Button>
                    </div>
                ) : (
                    <>
                        <div className="border-sidebar-border/70 dark:border-sidebar-border hidden rounded-xl border md:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Name</TableHead>
                                        <TableHead>Email</TableHead>
                                        <TableHead>Role</TableHead>
                                        <TableHead>Seasons</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {users.map((user) => (
                                        <TableRow key={user.id}>
                                            <TableCell className="font-medium">
                                                {user.name}
                                            </TableCell>
                                            <TableCell>{user.email}</TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={
                                                        user.role ===
                                                        'super_admin'
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {roleLabel(user.role)}
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                {user.role === 'super_admin' ? (
                                                    <span className="text-muted-foreground text-sm">
                                                        All seasons
                                                    </span>
                                                ) : (
                                                    <div className="flex flex-wrap gap-2">
                                                        {user.managed_seasons
                                                            .length === 0 ? (
                                                            <span className="text-muted-foreground text-sm">
                                                                None
                                                            </span>
                                                        ) : (
                                                            user.managed_seasons.map(
                                                                (season) => (
                                                                    <Badge
                                                                        key={
                                                                            season.id
                                                                        }
                                                                        variant="secondary"
                                                                        className="gap-1 pr-1"
                                                                    >
                                                                        {
                                                                            season.name
                                                                        }
                                                                        <button
                                                                            type="button"
                                                                            className="hover:bg-muted rounded-sm p-0.5"
                                                                            disabled={
                                                                                unassigningKey ===
                                                                                `${user.id}:${season.id}`
                                                                            }
                                                                            onClick={() =>
                                                                                unassignSeason(
                                                                                    user,
                                                                                    season,
                                                                                )
                                                                            }
                                                                            aria-label={`Unassign ${season.name}`}
                                                                        >
                                                                            <X className="size-3" />
                                                                        </button>
                                                                    </Badge>
                                                                ),
                                                            )
                                                        )}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="space-x-2 text-right">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        openEdit(user)
                                                    }
                                                >
                                                    Edit
                                                </Button>
                                                {user.role ===
                                                    'season_manager' && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openAssign(user)
                                                        }
                                                    >
                                                        Assign season
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        openPasswordReset(user)
                                                    }
                                                >
                                                    Reset password
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="space-y-3 md:hidden">
                            {users.map((user) => (
                                <div
                                    key={user.id}
                                    className="border-sidebar-border/70 dark:border-sidebar-border space-y-3 rounded-xl border p-3"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="truncate text-base font-semibold">
                                                {user.name}
                                            </p>
                                            <p className="text-muted-foreground text-sm">
                                                {user.email}
                                            </p>
                                        </div>
                                        <Badge
                                            variant={
                                                user.role === 'super_admin'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {roleLabel(user.role)}
                                        </Badge>
                                    </div>

                                    {user.role === 'super_admin' ? (
                                        <p className="text-muted-foreground text-sm">
                                            All seasons
                                        </p>
                                    ) : (
                                        <div className="flex flex-wrap gap-2">
                                            {user.managed_seasons.length ===
                                            0 ? (
                                                <span className="text-muted-foreground text-sm">
                                                    No seasons assigned
                                                </span>
                                            ) : (
                                                user.managed_seasons.map(
                                                    (season) => (
                                                        <Badge
                                                            key={season.id}
                                                            variant="secondary"
                                                            className="gap-1 pr-1"
                                                        >
                                                            {season.name}
                                                            <button
                                                                type="button"
                                                                className="hover:bg-muted rounded-sm p-0.5"
                                                                disabled={
                                                                    unassigningKey ===
                                                                    `${user.id}:${season.id}`
                                                                }
                                                                onClick={() =>
                                                                    unassignSeason(
                                                                        user,
                                                                        season,
                                                                    )
                                                                }
                                                                aria-label={`Unassign ${season.name}`}
                                                            >
                                                                <X className="size-3" />
                                                            </button>
                                                        </Badge>
                                                    ),
                                                )
                                            )}
                                        </div>
                                    )}

                                    <div className="flex gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="flex-1"
                                            onClick={() => openEdit(user)}
                                        >
                                            Edit
                                        </Button>
                                        {user.role === 'season_manager' && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="flex-1"
                                                onClick={() => openAssign(user)}
                                            >
                                                Assign season
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="flex-1"
                                            onClick={() =>
                                                openPasswordReset(user)
                                            }
                                        >
                                            Reset password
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

AdminUsersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Users',
            href: '/admin/users',
        },
    ],
};
