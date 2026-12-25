<?php

namespace App\Modules\Parties;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Gstin;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\IndustryConfig\AttributeValidator;
use App\Modules\IndustryConfig\EntityFields;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Subscription\Limit;
use App\Modules\Subscription\LimitGuard;
use App\Support\InUse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Customers and suppliers. The same rules apply to the form and to a CSV file. */
class PartyService
{
    public const MODELS = ['customer' => Customer::class, 'supplier' => Supplier::class];

    private const SEARCH_LENGTH = 700;

    public function __construct(private EntityFields $fields, private AttributeValidator $validator, private AuditLogger $audit, private LimitGuard $limits) {}

    /** Checks the values without saving anything. */
    public function check(string $entity, ?Model $party, array $input, User $by): array
    {
        if (is_scalar($input['mobile'] ?? null)) {
            $input['mobile'] = IndianMobile::normalise((string) $input['mobile']) ?? (string) $input['mobile'];
        }
        if (is_string($input['gstin'] ?? null)) {
            $input['gstin'] = Gstin::normalise($input['gstin']);
        }
        $values = $this->validator->validate($entity, $input, $this->fields->for($entity, $by), [
            'name' => ['max:200'],
            'mobile' => ['regex:/^[6-9]\d{9}$/'],
            'credit_limit' => ['decimal:0,2'],
            'gstin' => [fn ($key, $value, $fail) => Gstin::isValid($value) ?: $fail(__('This GSTIN is not valid. Please check each character.'))],
        ], ['mobile.regex' => __('Enter a 10-digit Indian mobile number.'), 'pin_code.regex' => __('Enter a 6-digit PIN code.')]);

        $gstin = array_key_exists('gstin', $values) ? $values['gstin'] : $party?->gstin;
        if ($gstin) {
            $state = Gstin::stateCode($gstin);
            if (($values['state_code'] ?? $state) !== $state) {
                throw ValidationException::withMessages(['state_code' => __('This GSTIN belongs to a different state from the one chosen.')]);
            }
            $values['state_code'] = $state;
        }

        return $values;
    }

    public function save(string $entity, ?Model $party, array $input, User $by): Model
    {
        $values = $this->check($entity, $party, $input, $by);

        return DB::transaction(function () use ($entity, $party, $values) {
            if (! $party && $entity === 'customer') {
                $this->limits->mustAllow(Limit::Customers);
            }
            $party = $party ? $party->newQuery()->lockForUpdate()->findOrFail($party->getKey()) : new (self::MODELS[$entity]);
            $all = $this->fields->all($entity);
            $before = $party->exists ? $this->fields->values($all, $party) : [];
            $split = $this->fields->split($all, $values);

            $party->fill($split['columns'] + (isset($values['state_code']) ? ['state_code' => $values['state_code']] : []));
            $party->setAttribute('attributes', $split['attributes'] + ($party->getAttribute('attributes') ?? []));
            $party->search_text = mb_substr($this->fields->searchText($entity, $party), 0, self::SEARCH_LENGTH);
            $party->save();
            $party->refresh();

            $this->audit->difference("$entity.".($before ? 'updated' : 'created'), $party, $before, $this->fields->values($all, $party));

            return $party;
        });
    }

    public function setActive(string $entity, Model $party, bool $active): void
    {
        if ($party->is_active !== $active) {
            $party->update(['is_active' => $active]);
            $this->audit->record("$entity.".($active ? 'switched_on' : 'switched_off'), $party, [], ['name' => $party->name]);
        }
    }

    public function refreshSearch(): void
    {
        foreach (self::MODELS as $entity => $model) {
            $fields = $this->fields->all($entity);
            $model::query()->chunkById(500, function ($chunk) use ($entity, $fields) {
                foreach ($chunk as $party) {
                    $party->timestamps = false;
                    $party->search_text = mb_substr($this->fields->searchText($entity, $party, $fields), 0, self::SEARCH_LENGTH);
                    $party->saveQuietly();
                }
            });
        }
    }

    public function delete(string $entity, Model $party): void
    {
        InUse::check(fn () => DB::transaction(function () use ($entity, $party) {
            $before = array_filter($this->fields->values($this->fields->all($entity), $party), fn ($v) => $v !== null);
            $party->delete();
            $this->audit->record("$entity.deleted", $party, $before);
        }), __('This has history, so it cannot be deleted. Switch it off instead.'));
    }
}
