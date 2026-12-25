<?php

namespace App\Modules\Access;

use App\Modules\Access\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\Tenancy\TenantContext;

class PermissionChecker
{
    public function __construct(private Catalogue $catalogue, private ConfigResolver $resolver, private TenantContext $context) {}

    public function allows(User $user, string $key): bool
    {
        return in_array($key, $this->for($user), true);
    }

    /** @return list<string> what this person may do, in modules that are on */
    public function for(User $user): array
    {
        $granted = array_merge(...($user->roles->map(fn (Role $r) => $this->expand($r->permissions))->all() ?: [[]]));

        return array_values(array_intersect($this->available(), $granted));
    }

    /** @return list<string> permissions of the modules this business has on */
    public function available(): array
    {
        $config = $this->resolver->for($this->context->get());
        $modules = array_intersect_key($this->catalogue->modules(), array_flip($config->modules));

        return array_merge(...(array_map(fn ($m) => array_column($m['permissions'], 'key'), array_values($modules)) ?: [[]]));
    }

    /** @return list<string> "sales.*" and "*" written out in full */
    public function expand(array $patterns): array
    {
        return array_values(array_filter($this->catalogue->permissionKeys(), function (string $key) use ($patterns) {
            return in_array('*', $patterns, true) || in_array($key, $patterns, true) || in_array(strstr($key, '.', true).'.*', $patterns, true);
        }));
    }
}
