<?php

namespace App\Modules\IndustryConfig;

use App\Modules\Access\PermissionChecker;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/** Which of a record's fields this business has, and which of them a person may see and fill in. */
class EntityFields
{
    /** Fields whose working part is not built yet. They stay out of forms until it is. */
    public const NOT_READY = ['customer' => ['credit_limit']];

    public function __construct(private ConfigResolver $resolver, private TenantContext $context, private PermissionChecker $permissions) {}

    public static function waits(array $field): bool
    {
        return in_array($field['key'], self::NOT_READY[$field['entity']] ?? [], true);
    }

    /** @return list<array<string, mixed>> */
    public function all(string $entity): array
    {
        $fields = $this->resolver->for($this->context->get())->fields[$entity] ?? [];

        return array_values(array_filter($fields, fn ($f) => ! self::waits($f)));
    }

    /** @return list<array<string, mixed>> the fields this person may see and fill in */
    public function for(string $entity, User $user): array
    {
        $allowed = $this->permissions->for($user);

        return array_values(array_filter($this->all($entity), fn ($f) => $f['permission'] === null || in_array($f['permission'], $allowed, true)));
    }

    /** @return array{columns: array<string, mixed>, attributes: array<string, mixed>} */
    public function split(array $fields, array $values): array
    {
        $split = ['columns' => [], 'attributes' => []];
        foreach ($fields as $f) {
            if (array_key_exists($f['key'], $values)) {
                $split[$f['storage'] === 'column' ? 'columns' : 'attributes'][$f['key']] = $values[$f['key']];
            }
        }

        return $split;
    }

    /** @return array<string, mixed> field key => value */
    public function values(array $fields, Model $m): array
    {
        $extra = $m->getAttribute('attributes') ?? [];
        $values = [];
        foreach ($fields as $f) {
            $values[$f['key']] = $f['storage'] === 'column' ? $m->getAttribute($f['key']) : $extra[$f['key']] ?? null;
        }

        return $values;
    }

    /** What a search looks through: the searchable values, in small letters. Pass $all when doing many. */
    public function searchText(string $entity, Model $m, ?array $all = null): string
    {
        $fields = array_filter($all ?? $this->all($entity), fn ($f) => $f['is_searchable']);
        $words = array_filter($this->values($fields, $m), is_scalar(...));

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', implode(' ', $words))));
    }
}
