<?php

namespace App\Modules\Platform\Http;

use App\Modules\Identity\PersonDetails;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Provisioning\Provisioner;
use App\Modules\Subscription\Limit;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\BusinessImages;
use App\Modules\Tenancy\BusinessProfile;
use App\Modules\Tenancy\Currency;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\ImageRedraw;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The steps of setting a business up. Each saves by itself, so an unfinished business can be picked up later. */
class BusinessSetupController
{
    private const PROFILE = [...BusinessProfile::FIELDS, ...BusinessProfile::PLATFORM_FIELDS];

    public function __construct(private Provisioner $provisioner, private PlatformAudit $audit, private SubscriptionService $subscriptions, private TenantContext $context) {}

    public function options(): JsonResponse
    {
        return new JsonResponse(['data' => [
            'states' => State::orderBy('name')->get(['id', 'gst_code', 'name']),
            'currencies' => array_map(fn ($key, $name) => ['key' => $key, 'name' => $name], array_keys(Currency::NAMES), Currency::NAMES),
            'timezones' => timezone_identifiers_list(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $profile = BusinessProfile::validate($request->only(self::PROFILE) + ['timezone' => 'Asia/Kolkata', 'currency' => 'INR'], BusinessProfile::platformRules());
        $tenant = DB::transaction(function () use ($profile) {
            $tenant = $this->provisioner->createDraft($profile, 'platform');
            $this->audit->onBusiness($tenant, 'business.created', ['business_name' => $tenant->business_name], fn () => null, ['business_name' => null]);

            return $tenant;
        });

        return new JsonResponse(['data' => $tenant->only(['id', 'public_code', 'business_code'])], 201);
    }

    public function profile(Request $request, Tenant $business): JsonResponse
    {
        $profile = BusinessProfile::validate($request->only(self::PROFILE) + $business->only(self::PROFILE), BusinessProfile::platformRules($business));
        $changed = array_filter($profile, fn ($value, $key) => $value != $business->$key, ARRAY_FILTER_USE_BOTH);
        if ($changed !== []) {
            $this->audit->onBusiness($business, 'business.profile_changed', $changed, fn () => $this->provisioner->updateProfile($business, $changed));
        }

        return new JsonResponse(null, 204);
    }

    public function logo(Tenant $business, BusinessImages $images): StreamedResponse
    {
        return $this->context->run($business, fn () => $images->response('logo'));
    }

    public function saveLogo(Request $request, Tenant $business, BusinessImages $images): JsonResponse
    {
        $request->validate(['image' => ImageRedraw::RULES]);
        $this->context->run($business, fn () => $images->store('logo', $request->file('image')));
        $this->audit->record('business.logo_changed', $business, about: $business);

        return new JsonResponse(null, 204);
    }

    public function removeLogo(Tenant $business, BusinessImages $images): JsonResponse
    {
        $this->context->run($business, fn () => $images->remove('logo'));
        $this->audit->record('business.logo_removed', $business, about: $business);

        return new JsonResponse(null, 204);
    }

    public function industry(Request $request, Tenant $business): JsonResponse
    {
        $id = $request->validate(['industry_id' => ['required', 'integer', Rule::exists('industries', 'id')->where('is_active', true)]])['industry_id'];
        $industry = Industry::findOrFail($id);
        $before = Industry::find($business->industry_id)?->name;

        $this->audit->onBusiness($business, 'business.industry_changed', ['industry' => $industry->name], fn () => $this->provisioner->chooseIndustry($business, $industry), ['industry' => $before]);

        return new JsonResponse(null, 204);
    }

    public function modules(Request $request, Tenant $business): JsonResponse
    {
        $keys = $request->validate(['modules' => ['present', 'array', 'list'], 'modules.*' => ['string', 'max:60', 'distinct']])['modules'];
        DB::transaction(function () use ($business, $keys) {
            // The configurator writes the business's own log.
            $change = $this->provisioner->assignModules($business, $keys);
            if (array_filter($change)) {
                $this->audit->record('business.modules_changed', $business, ['removed' => $change['removed']], ['added' => $change['added']], $business);
            }
        });

        return new JsonResponse(null, 204);
    }

    public function owner(Request $request, Tenant $business): JsonResponse
    {
        $data = PersonDetails::validateInvited($request->all());
        // Who it is, not how to reach them, is enough for the log.
        $owner = $this->audit->onBusiness($business, 'business.owner_chosen', ['owner' => $data['name']], fn () => $this->provisioner->setOwner($business, $data + ['login_id' => null, 'mobile' => null]));

        return new JsonResponse(['data' => $this->context->run($business, fn () => $owner->payload())]);
    }

    public function subscription(Request $request, Tenant $business): JsonResponse
    {
        $current = $this->subscriptions->current($business);
        $data = $this->validSubscription($request, $business, required: ! $current);
        $this->audit->onBusiness($business, 'business.subscription_changed', self::forLog($data), fn () => $this->provisioner->setSubscription($business, $data),
            $current ? array_intersect_key(self::forLog($current->only(['plan_id', 'starts_on', 'trial_days', 'ends_on']) + ['limits' => $current->limits->pluck('value', 'key')->all()]), self::forLog($data)) : []);

        return new JsonResponse(null, 204);
    }

    /** A new period, with the one before kept as history. It starts today at the latest, so the business is not shut in between. */
    public function renew(Request $request, Tenant $business): JsonResponse
    {
        $data = $this->validSubscription($request, $business, required: false, renewing: true);
        $this->audit->onBusiness($business, 'business.subscription_renewed', self::forLog($data), fn () => $this->subscriptions->renew($business, $data));

        return new JsonResponse(null, 204);
    }

    private function validSubscription(Request $request, Tenant $business, bool $required, bool $renewing = false): array
    {
        $today = now($business->timezone)->toDateString();
        $current = $this->subscriptions->current($business);
        if ($renewing && (! $current || ! $business->activated_at)) {
            throw ValidationException::withMessages(['plan_id' => __('There is no running subscription to renew.')]);
        }

        $data = Validator::make($request->all(), [
            'plan_id' => [$required ? 'required' : 'sometimes', 'integer', Rule::exists('plans', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current?->plan_id))],
            // The first day may be left to the day of activation, but not once that has passed.
            'starts_on' => ['sometimes', $business->activated_at ? 'required' : 'nullable', 'date_format:Y-m-d', ...($renewing ? ["before_or_equal:$today"] : [])],
            'trial_days' => ['sometimes', 'integer', 'between:0,365'],
            'ends_on' => [$renewing ? 'present' : 'sometimes', 'nullable', 'date_format:Y-m-d', "after_or_equal:$today"],
            'limits' => ['sometimes', 'array:'.implode(',', array_column(Limit::cases(), 'value'))],
            'limits.*' => ['nullable', 'integer', 'between:1,10000000'],
        ], ['ends_on.after_or_equal' => __('Choose a day that has not passed.'), 'starts_on.before_or_equal' => __('A renewal starts today or earlier, so that the business is not shut in between.')])->validate();

        if (array_key_exists('plan_id', $data)) {
            $data['plan_id'] = (int) $data['plan_id'];
        }
        if ($renewing) {
            $data += ['starts_on' => $today];
        }
        $starts = array_key_exists('starts_on', $data) ? $data['starts_on'] : $current?->starts_on;
        if ($starts && isset($data['ends_on']) && $data['ends_on'] < $starts) {
            throw ValidationException::withMessages(['ends_on' => __('The last day cannot be before the first.')]);
        }

        return $data;
    }

    private static function forLog(array $data): array
    {
        if (isset($data['plan_id'])) {
            $data = ['plan' => Plan::find($data['plan_id'])?->name] + $data;
            unset($data['plan_id']);
        }

        return $data;
    }
}
