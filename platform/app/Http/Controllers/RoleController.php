<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $userCountsByRole = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $roles = Role::query()
            ->orderByDesc('hierarchy_level')
            ->orderBy('name')
            ->get()
            ->map(function (Role $role) use ($userCountsByRole): array {
                $count = (int) ($userCountsByRole[$role->slug] ?? 0);
                if ($role->slug === User::ROLE_TEAM_LEAD) {
                    $count += (int) ($userCountsByRole[User::ROLE_PROJECT_MANAGER] ?? 0);
                } elseif ($role->slug === User::ROLE_EMPLOYEE) {
                    $count += (int) ($userCountsByRole[User::ROLE_DEVELOPER] ?? 0);
                }

                return [
                    'id' => $role->id,
                    'slug' => $role->slug,
                    'name' => $role->name,
                    'description' => $role->description,
                    'scope' => $role->scope,
                    'hierarchy_level' => $role->hierarchy_level,
                    'permissions' => is_array($role->permissions) ? array_values($role->permissions) : [],
                    'is_system' => $role->is_system,
                    'is_active' => $role->is_active,
                    'users_count' => $count,
                ];
            });

        return Inertia::render('Roles/Index', [
            'roles' => $roles,
            'permissionsCatalog' => config('shieldpass.permissions_catalog', []),
            'roleScopes' => config('shieldpass.role_scopes', []),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validPermissions = array_keys(config('shieldpass.permissions_catalog', []));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:roles,slug'],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', Rule::in(Role::SCOPES)],
            'hierarchy_level' => ['required', 'integer', 'min:1', 'max:95'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in($validPermissions)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slug = ! empty($validated['slug'])
            ? strtolower(trim($validated['slug']))
            : Str::slug($validated['name'], '_');

        if ($slug === '' || Role::query()->where('slug', $slug)->exists()) {
            $slug = ($slug ?: 'custom_role').'_'.random_int(10, 99);
        }

        // Prevent non-super-admin roles from acquiring Super Admin exclusive server permissions
        $perms = array_values(array_unique(array_diff($validated['permissions'], ['settings.manage', 'roles.manage'])));

        $role = Role::query()->create([
            'slug' => $slug,
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'scope' => $validated['scope'],
            'hierarchy_level' => (int) $validated['hierarchy_level'],
            'permissions' => $perms,
            'is_system' => false,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        Role::clearCache();

        $this->audit->log('security', 'role.created', "Created custom role {$role->name} ({$role->slug}, scope: {$role->scope}).", [
            'actor_id' => $actor->id,
            'metadata' => ['role_slug' => $role->slug, 'scope' => $role->scope, 'permissions_count' => count($perms)],
        ], 'warning', 'success', $request);

        return back()->with('success', "Role '{$role->name}' created.");
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validPermissions = array_keys(config('shieldpass.permissions_catalog', []));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', Rule::in(Role::SCOPES)],
            'hierarchy_level' => ['required', 'integer', 'min:1', 'max:100'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in($validPermissions)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($role->slug === User::ROLE_SUPER_ADMIN) {
            // Server Super Admin keeps immutable full permissions & active server scope so lockout is impossible
            $role->update([
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? $role->description,
                'scope' => Role::SCOPE_SERVER,
                'hierarchy_level' => 100,
                'permissions' => $validPermissions,
                'is_active' => true,
            ]);
        } else {
            $perms = array_values(array_unique(array_diff($validated['permissions'], ['settings.manage', 'roles.manage'])));
            $level = min(95, max(1, (int) $validated['hierarchy_level']));

            $role->update([
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'scope' => $role->is_system ? $role->scope : $validated['scope'],
                'hierarchy_level' => $level,
                'permissions' => $perms,
                'is_active' => $role->is_system ? true : (bool) ($validated['is_active'] ?? true),
            ]);
        }

        Role::clearCache();

        $this->audit->log('security', 'role.updated', "Updated role {$role->name} ({$role->slug}).", [
            'actor_id' => $actor->id,
            'metadata' => ['role_slug' => $role->slug, 'permissions' => $role->permissions],
        ], 'warning', 'success', $request);

        return back()->with('success', "Role '{$role->name}' permissions updated.");
    }

    public function resetDefaults(Request $request, Role $role): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $defaults = Role::defaultSystemPermissions();
        if (! array_key_exists($role->slug, $defaults)) {
            return back()->with('error', 'Default presets only exist for built-in system roles.');
        }

        $role->update([
            'permissions' => $defaults[$role->slug],
            'is_active' => true,
        ]);

        Role::clearCache();

        $this->audit->log('security', 'role.reset', "Restored default permissions for role {$role->name} ({$role->slug}).", [
            'actor_id' => $actor->id,
            'metadata' => ['role_slug' => $role->slug],
        ], 'info', 'success', $request);

        return back()->with('success', "Default permissions restored for '{$role->name}'.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        if ($role->is_system) {
            return back()->with('error', "Built-in system role '{$role->name}' cannot be deleted.");
        }

        $assignedCount = User::query()->where('role', $role->slug)->count();
        if ($assignedCount > 0) {
            return back()->with('error', "Cannot delete role '{$role->name}' while {$assignedCount} user(s) are assigned to it.");
        }

        $name = $role->name;
        $slug = $role->slug;
        $role->delete();
        Role::clearCache();

        $this->audit->log('security', 'role.deleted', "Deleted custom role {$name} ({$slug}).", [
            'actor_id' => $actor->id,
        ], 'warning', 'success', $request);

        return back()->with('success', "Custom role '{$name}' deleted.");
    }
}
