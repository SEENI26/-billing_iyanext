<?php

namespace App\Modules\Access\Http;

use App\Modules\Access\Models\Role;
use App\Modules\Access\OwnRecords;
use App\Modules\Access\PermissionChecker;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleController
{
    public function __construct(private PermissionChecker $checker, private AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => Role::orderBy('id')->get()->map($this->payload(...))]);
    }

    /** The permission matrix: only modules this business has on. */
    public function permissions(Catalogue $catalogue, ConfigResolver $resolver, TenantContext $context): JsonResponse
    {
        $on = array_flip($resolver->for($context->get())->modules);
        $modules = array_filter(array_intersect_key($catalogue->modules(), $on), fn ($m) => $m['permissions'] !== []);

        return new JsonResponse(['data' => array_values(array_map(fn ($m) => array_intersect_key($m, array_flip(['key', 'name', 'name_ta', 'permissions'])), $modules))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->mustHold($request->user(), $data['permissions'], $data['data_access'] ?? 'all');

        $role = Role::create(['key' => 'custom_'.Str::lower(Str::random(10))] + $data);
        $this->audit->record('role.created', $role, [], $data);

        return new JsonResponse(['data' => $this->payload($role)], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $this->mustNotBeOwner($role);
        $data = $this->validated($request);
        $current = $this->checker->expand($role->permissions);
        // Changing a stronger role, even to weaken it, is for people who hold all of it.
        $this->mustHold($request->user(), [...$data['permissions'], ...array_intersect($current, $this->checker->available())], in_array('all', [$role->data_access, $data['data_access'] ?? null], true) ? 'all' : 'own');

        // Permissions of modules that are off are not on the screen; keep them.
        $data['permissions'] = array_values(array_unique([...$data['permissions'], ...array_diff($current, $this->checker->available())]));
        $before = ['name' => $role->name, 'permissions' => $current, 'data_access' => $role->data_access];
        $role->update($data);
        $this->audit->record('role.updated', $role, $before, $data);

        return new JsonResponse(['data' => $this->payload($role)]);
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        $this->mustNotBeOwner($role);
        $this->mustHold($request->user(), array_intersect($this->checker->expand($role->permissions), $this->checker->available()), $role->data_access);
        if (User::whereHas('roles', fn ($q) => $q->whereKey($role->id))->exists()) {
            throw new ApiProblem('role_in_use', __('Move the people in this role to another role first.'));
        }
        if (Invitation::waiting()->where('role_id', $role->id)->exists()) {
            throw new ApiProblem('role_in_use', __('Cancel the invitations with this role first.'));
        }
        Invitation::where('role_id', $role->id)->update(['role_id' => null]);
        $role->delete();
        $this->audit->record('role.deleted', $role, ['name' => $role->name]);

        return new JsonResponse(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'], 'name_ta' => ['nullable', 'string', 'max:100'],
            'permissions' => ['present', 'array', 'list'], 'permissions.*' => ['string', Rule::in($this->checker->available())],
            'data_access' => ['sometimes', Rule::in(['all', 'own'])],
        ]);
    }

    /** Nobody can hand out more than they have. */
    private function mustHold(User $actor, array $permissions, string $dataAccess = 'own'): void
    {
        if (array_diff($permissions, $this->checker->for($actor)) !== [] || ($dataAccess === 'all' && OwnRecords::only($actor))) {
            throw new AuthorizationException;
        }
    }

    private function mustNotBeOwner(Role $role): void
    {
        if ($role->is_owner) {
            throw new ApiProblem('owner_role_is_fixed', __('The Owner role cannot be changed or deleted.'));
        }
    }

    private function payload(Role $role): array
    {
        return $role->only(['id', 'name', 'name_ta', 'is_owner', 'data_access']) + ['permissions' => array_values(array_intersect($this->checker->available(), $this->checker->expand($role->permissions)))];
    }
}
