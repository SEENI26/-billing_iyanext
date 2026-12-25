<?php

namespace App\Modules\Provisioning;

use App\Modules\Access\Models\Role;
use App\Modules\Access\RoleTemplates;

/** Gives the business in context its starting roles. After that they are its own to change. */
class RoleSetup
{
    public function create(): void
    {
        foreach (RoleTemplates::ALL as $key => [$name, $nameTa, $permissions]) {
            $role = new Role(['key' => $key, 'name' => $name, 'name_ta' => $nameTa, 'permissions' => $permissions]);
            $role->is_owner = $key === 'owner';
            $role->save();
        }
    }
}
