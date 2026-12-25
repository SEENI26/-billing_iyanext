<?php

namespace App\Modules\Audit;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    private const SECRET = ['password', 'remember_token', 'token', 'token_hash', 'secret', 'totp_secret'];

    /** Records an action in the current business's activity log. */
    public function record(string $action, ?Model $entity = null, array $before = [], array $after = []): void
    {
        $admin = Auth::guard('platform')->user();
        $actor = $admin ?? Auth::guard('web')->user();

        AuditLog::create([
            'actor_type' => $admin ? 'platform' : ($actor ? 'user' : 'system'),
            'actor_name' => $admin ? 'Platform support' : $actor?->name,
            'actor_id' => $actor?->id,
        ] + self::entry($action, $entity, $before, $after));
    }

    /** Records what changed on a saved model, and nothing if nothing did. */
    public function changed(string $action, Model $model, array $before): void
    {
        $after = array_intersect_key($model->getAttributes(), $before);
        $diff = array_filter($after, fn ($value, $key) => $value != $before[$key], ARRAY_FILTER_USE_BOTH);

        if ($diff !== []) {
            $this->record($action, $model, array_intersect_key($before, $diff), $diff);
        }
    }

    /** Records which of these values became different, and nothing if none did. */
    public function difference(string $action, Model $entity, array $before, array $after): void
    {
        $diff = array_filter($after, fn ($value, $key) => $value !== ($before[$key] ?? null), ARRAY_FILTER_USE_BOTH);

        if ($diff !== []) {
            $this->record($action, $entity, array_filter(array_intersect_key($before, $diff), fn ($v) => $v !== null), $diff);
        }
    }

    public static function entry(string $action, ?Model $entity, array $before, array $after): array
    {
        return [
            'action' => $action,
            'entity_type' => $entity ? strtolower(class_basename($entity)) : null,
            'entity_id' => $entity?->getKey(),
            'before' => self::clean($before) ?: null,
            'after' => self::clean($after) ?: null,
            'ip_address' => Request::ip(),
        ];
    }

    private static function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::SECRET));
    }
}
