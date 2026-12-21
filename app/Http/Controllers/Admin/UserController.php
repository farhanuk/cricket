<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\Season;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    use PasswordValidationRules;

    /**
     * List all users for admin management.
     */
    public function index(): Response
    {
        return Inertia::render('admin/users/index', [
            'users' => User::query()
                ->with(['managedSeasons:id,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role']),
            'seasons' => Season::query()
                ->with('team:id,name')
                ->orderByDesc('id')
                ->get(['id', 'name', 'team_id']),
            'generatedPassword' => session('generated_password'),
        ]);
    }

    /**
     * Create a user with a chosen role.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::in([User::ROLE_SUPER_ADMIN, User::ROLE_SEASON_MANAGER])],
            'season_ids' => ['nullable', 'array'],
            'season_ids.*' => ['integer', Rule::exists('seasons', 'id')],
        ]);

        $plainPassword = filled($validated['password'] ?? null)
            ? $validated['password']
            : Str::password(12);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => $plainPassword,
            'role' => $validated['role'],
            'email_verified_at' => now(),
        ]);

        if ($user->isSeasonManager()) {
            $user->managedSeasons()->sync($validated['season_ids'] ?? []);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('User created.'),
        ]);

        $redirect = redirect()->route('admin.users.index');

        if (! filled($validated['password'] ?? null)) {
            $redirect->with('generated_password', $plainPassword);
        }

        return $redirect;
    }

    /**
     * Update a user's name, role, and season assignments.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', Rule::in([User::ROLE_SUPER_ADMIN, User::ROLE_SEASON_MANAGER])],
            'season_ids' => ['nullable', 'array'],
            'season_ids.*' => ['integer', Rule::exists('seasons', 'id')],
        ]);

        $this->ensureSuperAdminRemains($user, $validated['role']);

        $user->update([
            'name' => trim($validated['name']),
            'role' => $validated['role'],
        ]);

        if ($user->isSeasonManager()) {
            $user->managedSeasons()->sync($validated['season_ids'] ?? []);
        } else {
            $user->managedSeasons()->detach();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('User updated.'),
        ]);

        return redirect()->back();
    }

    /**
     * Set a user's password without requiring the current password.
     */
    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'password' => $this->passwordRules(),
        ]);

        $user->update([
            'password' => $validated['password'],
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Password updated.'),
        ]);

        return redirect()->back();
    }

    /**
     * Assign a season manager to a season.
     */
    public function assign(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isSeasonManager(), 422);

        $validated = $request->validate([
            'season_id' => ['required', 'integer', Rule::exists('seasons', 'id')],
        ]);

        $user->managedSeasons()->syncWithoutDetaching([$validated['season_id']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Season assigned.'),
        ]);

        return redirect()->back();
    }

    /**
     * Remove a season manager from a season.
     */
    public function unassign(User $user, Season $season): RedirectResponse
    {
        abort_unless($user->isSeasonManager(), 422);

        $user->managedSeasons()->detach($season->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Season unassigned.'),
        ]);

        return redirect()->back();
    }

    /**
     * Prevent demoting the last remaining super admin.
     */
    protected function ensureSuperAdminRemains(User $user, string $newRole): void
    {
        if (! $user->isSuperAdmin() || $newRole === User::ROLE_SUPER_ADMIN) {
            return;
        }

        $otherSuperAdminsExist = User::query()
            ->where('role', User::ROLE_SUPER_ADMIN)
            ->whereKeyNot($user->id)
            ->exists();

        if ($otherSuperAdminsExist) {
            return;
        }

        throw ValidationException::withMessages([
            'role' => __('There must be at least one super admin.'),
        ]);
    }
}
