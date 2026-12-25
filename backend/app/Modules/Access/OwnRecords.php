<?php

namespace App\Modules\Access;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Keeps a person to the records they added, when their role says so. Another's record is then not found, as if it were not there. */
class OwnRecords
{
    /** Someone with several roles gets the widest of them. */
    public static function only(User $user): bool
    {
        return $user->roles->isNotEmpty() && $user->roles->every(fn ($role) => $role->data_access === 'own');
    }

    /** For tables with a created_by. */
    public static function limit(Builder $query, User $user): Builder
    {
        return self::only($user) ? $query->where($query->qualifyColumn('created_by'), $user->id) : $query;
    }
}
