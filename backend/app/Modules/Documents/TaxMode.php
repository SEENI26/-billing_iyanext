<?php

namespace App\Modules\Documents;

use App\Modules\IndustryConfig\Models\State;
use App\Modules\Tenancy\Models\Tenant;

/** Which GST a bill carries. The same-state half is called SGST or UTGST only when printed. */
enum TaxMode: string
{
    case None = 'none';
    case SameState = 'same_state';
    case OtherState = 'other_state';

    /** @param  string  $placeOfSupply  a two-digit GST state code */
    public static function for(Tenant $tenant, string $placeOfSupply): self
    {
        // Only a registered business may charge GST on a bill.
        if ($tenant->gst_status !== 'registered') {
            return self::None;
        }

        return State::findOrFail($tenant->state_id)->gst_code === $placeOfSupply ? self::SameState : self::OtherState;
    }
}
