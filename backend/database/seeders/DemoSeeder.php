<?php

namespace Database\Seeders;

use App\Modules\Access\Models\Role;
use App\Modules\Identity\InvitationService;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Provisioning\Lifecycle;
use App\Modules\Provisioning\Provisioner;
use App\Modules\Tenancy\BusinessProfile;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\Today;
use Illuminate\Database\Seeder;

/**
 * One sample business to look at, set up the way the console does it: a draft, an industry,
 * an owner, a plan, then activation and the owner's invitation accepted. Runs once; a second
 * run finds the business and changes nothing. Never meant for a production database.
 */
class DemoSeeder extends Seeder
{
    public const CODE = 'DEMO';

    public const PASSWORD = 'Demo@12345';

    public const OWNER = ['name' => 'Kavitha Murugan', 'email' => 'kavitha@demo.iyanext.test'];

    public const CASHIER = ['name' => 'Ravi Kumar', 'email' => 'ravi@demo.iyanext.test', 'mobile' => '9876543211'];

    public function run(): void
    {
        if (Tenant::where('business_code', self::CODE)->exists()) {
            $this->command?->info('The demo business is already here.');

            return;
        }
        $this->call(CatalogueSeeder::class);

        $provisioner = app(Provisioner::class);
        $lifecycle = app(Lifecycle::class);
        $invitations = app(InvitationService::class);
        $context = app(TenantContext::class);

        $tenant = $provisioner->createDraft(BusinessProfile::normalise([
            'business_code' => self::CODE, 'business_name' => 'Sri Murugan Stores', 'owner_name' => self::OWNER['name'],
            'mobile' => '9876543210', 'email' => self::OWNER['email'], 'address' => '12 West Masi Street',
            'state_id' => State::where('gst_code', '33')->value('id'), 'district' => 'Madurai', 'pin_code' => '625001',
            'gst_status' => 'registered', 'gstin' => '33AAPFU0939F1Z2', 'financial_year_start_month' => 4, 'language' => 'en',
            'timezone' => 'Asia/Kolkata', 'currency' => 'INR',
        ]), 'platform');
        $provisioner->chooseIndustry($tenant, Industry::where('key', 'stationery')->firstOrFail());
        $provisioner->setOwner($tenant, self::OWNER + ['login_id' => null, 'mobile' => null, 'language' => 'en']);
        $provisioner->setSubscription($tenant, ['plan_id' => Plan::where('is_default', true)->value('id'), 'starts_on' => Today::date()]);

        $lifecycle->submit($tenant);
        $invitation = $lifecycle->activate($tenant->fresh());
        // The owner opens the link from the email and chooses a password.
        $invitations->accept($context->run($tenant, fn () => $invitations->issue($invitation)), self::PASSWORD);

        $context->run($tenant, function () {
            $cashier = User::create(self::CASHIER + ['password' => self::PASSWORD, 'email_verified_at' => now()]);
            $cashier->roles()->attach(Role::where('key', 'cashier')->value('id'));
        });

        $this->command?->info("Demo business {$tenant->business_name} (code ".self::CODE.') is active.');
        $this->command?->table(['Who', 'Signs in with', 'Password'], [
            ['Owner', self::OWNER['email'], self::PASSWORD],
            ['Cashier', self::CASHIER['email'], self::PASSWORD],
        ]);
    }
}
