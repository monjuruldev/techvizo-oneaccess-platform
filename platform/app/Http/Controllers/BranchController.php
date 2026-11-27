<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('branches.view') && $user->hasGlobalBranchScope(), 403);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $query = Branch::query()->withCount(['users', 'projects', 'websites']);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        $canManage = $user->hasPermission('branches.manage');

        $branches = $query->orderBy('name')->paginate(20)->withQueryString()
            ->through(fn (Branch $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'code' => $b->code,
                'status' => $b->status,
                'location' => $b->location,
                'contact_email' => $b->contact_email,
                'notes' => $b->notes,
                'users_count' => $b->users_count,
                'projects_count' => $b->projects_count,
                'websites_count' => $b->websites_count,
                'api_key' => $canManage ? $b->encodedApiKey() : null,
                'created_at' => $b->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Branches/Index', [
            'branches' => $branches,
            'canManageBranches' => $canManage,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('branches.manage') && $actor->hasGlobalBranchScope(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', 'unique:branches,code'],
            'status' => ['required', Rule::in([Branch::STATUS_ACTIVE, Branch::STATUS_INACTIVE])],
            'location' => ['nullable', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $code = ! empty($validated['code'])
            ? Str::upper(Str::slug($validated['code'], '-'))
            : Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(10, 99);

        while (Branch::query()->where('code', $code)->exists()) {
            $code = Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(100, 999);
        }

        $branch = Branch::query()->create([
            'name' => trim($validated['name']),
            'code' => $code,
            'status' => $validated['status'],
            'registration_key' => 'oa_breg_'.bin2hex(random_bytes(24)),
            'location' => $validated['location'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'created_by' => $actor->id,
        ]);

        $this->audit->log('branch', 'branch.created', "Created branch {$branch->name} ({$branch->code}).", [
            'actor_id' => $actor->id,
            'branch_id' => $branch->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Branch '{$branch->name}' ({$branch->code}) created with a dedicated WordPress Auto-Connect API key.");
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('branches.manage') && $actor->hasGlobalBranchScope(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('branches', 'code')->ignore($branch->id)],
            'status' => ['required', Rule::in([Branch::STATUS_ACTIVE, Branch::STATUS_INACTIVE])],
            'location' => ['nullable', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $branch->update([
            'name' => trim($validated['name']),
            'code' => Str::upper(Str::slug($validated['code'], '-')),
            'status' => $validated['status'],
            'location' => $validated['location'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit->log('branch', 'branch.updated', "Updated branch {$branch->name} ({$branch->code}).", [
            'actor_id' => $actor->id,
            'branch_id' => $branch->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Branch '{$branch->name}' updated.");
    }

    public function rotateApiKey(Request $request, Branch $branch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('branches.manage') && $actor->hasGlobalBranchScope(), 403);

        $branch->forceFill([
            'registration_key' => 'oa_breg_'.bin2hex(random_bytes(24)),
        ])->save();

        $this->audit->log('security', 'branch.api_key_rotated', "Rotated WordPress Auto-Connect API key for branch {$branch->name}.", [
            'actor_id' => $actor->id,
            'branch_id' => $branch->id,
        ], 'warning', 'success', $request);

        return back()->with('success', "Rotated Branch API key for '{$branch->name}'. Already-connected websites remain online.");
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('branches.manage') && $actor->hasGlobalBranchScope(), 403);

        $usersCount = $branch->users()->count();
        $projectsCount = $branch->projects()->count();
        $websitesCount = $branch->websites()->count();

        if ($usersCount > 0 || $projectsCount > 0 || $websitesCount > 0) {
            return back()->with(
                'error',
                "Cannot delete branch '{$branch->name}' while it still has {$usersCount} employee(s), {$projectsCount} project(s), and {$websitesCount} website(s). Reassign them first."
            );
        }

        $name = $branch->name;
        $branch->delete();

        $this->audit->log('branch', 'branch.deleted', "Deleted empty branch {$name}.", [
            'actor_id' => $actor->id,
        ], 'warning', 'success', $request);

        return back()->with('success', "Branch '{$name}' deleted.");
    }
}
