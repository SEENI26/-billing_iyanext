<?php

namespace Tests\Isolation;

use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;

/**
 * One entry per business route: a request a person in business A makes, aimed at business B
 * wherever the route takes an id. Adding a business route without an entry here fails the build.
 */
class IsolationCases
{
    /** Routes that name a record: B's record must look as if it does not exist. */
    public static function aimedAtOther(object $b): array
    {
        return [
            'auth.sessions.destroy' => ['DELETE', "auth/sessions/{$b->session}"],
            'roles.update' => ['PUT', "roles/{$b->role}", ['name' => 'Taken', 'permissions' => []]],
            'roles.destroy' => ['DELETE', "roles/{$b->role}"],
            'invitations.resend' => ['POST', "invitations/{$b->invitation}/resend"],
            'invitations.revoke' => ['DELETE', "invitations/{$b->invitation}"],
            'staff.update' => ['PATCH', "staff/{$b->user}", ['name' => 'Taken']],
            'staff.reset-password' => ['POST', "staff/{$b->user}/reset-password", ['password' => 'Taken12345']],
            'staff.end-sessions' => ['DELETE', "staff/{$b->user}/sessions"],
            'settings.custom-fields.update' => ['PATCH', "settings/custom-fields/{$b->field}", ['label' => 'Taken']],
            'customers.show' => ['GET', "customers/{$b->customer}"],
            'customers.update' => ['PUT', "customers/{$b->customer}", ['name' => 'Taken']],
            'customers.active' => ['PATCH', "customers/{$b->customer}/active", ['is_active' => false]],
            'customers.destroy' => ['DELETE', "customers/{$b->customer}"],
            'suppliers.show' => ['GET', "suppliers/{$b->supplier}"],
            'suppliers.update' => ['PUT', "suppliers/{$b->supplier}", ['name' => 'Taken']],
            'suppliers.active' => ['PATCH', "suppliers/{$b->supplier}/active", ['is_active' => false]],
            'suppliers.destroy' => ['DELETE', "suppliers/{$b->supplier}"],
            'products.show' => ['GET', "products/{$b->product}"],
            'products.update' => ['PUT', "products/{$b->product}", ['name' => 'Taken']],
            'products.active' => ['PATCH', "products/{$b->product}/active", ['is_active' => false]],
            'products.suppliers' => ['PUT', "products/{$b->product}/suppliers", ['suppliers' => []]],
            'products.image.show' => ['GET', "products/{$b->product}/image"],
            'products.image.store' => ['POST', "products/{$b->product}/image", ['image' => UploadedFile::fake()->image('a.png')]],
            'products.image.destroy' => ['DELETE', "products/{$b->product}/image"],
            'products.destroy' => ['DELETE', "products/{$b->product}"],
            'product-lists.update' => ['PATCH', "product-lists/brands/{$b->brand}", ['name' => 'Taken']],
            'product-lists.destroy' => ['DELETE', "product-lists/brands/{$b->brand}"],
            'stock.movements' => ['GET', "stock/{$b->product}/movements"],
            'stock.adjustments.approve' => ['POST', "stock/adjustments/{$b->adjustment}/approve"],
            'stock.adjustments.reject' => ['POST', "stock/adjustments/{$b->adjustment}/reject", ['note' => 'Taken']],
            'imports.show' => ['GET', "imports/{$b->import}"],
            'imports.confirm' => ['POST', "imports/{$b->import}/confirm"],
            'imports.skipped' => ['GET', "imports/{$b->import}/skipped"],
            'settings.images.show' => ['GET', 'settings/images/logo'],
        ];
    }

    /** Routes that list or change only what is A's own. */
    public static function ownOnly(object $b): array
    {
        return [
            'activity.index' => ['GET', 'activity'],
            'login-history.index' => ['GET', 'login-history'],
            'permissions.index' => ['GET', 'permissions'],
            'roles.index' => ['GET', 'roles'],
            'roles.store' => ['POST', 'roles', ['name' => 'Mine', 'permissions' => [], 'tenant_id' => $b->tenant]],
            'invitations.index' => ['GET', 'invitations'],
            // B's role must be refused, not used.
            'invitations.store' => ['POST', 'invitations', ['name' => 'X', 'email' => 'x@a.test', 'role_id' => $b->role], 422],
            'staff.index' => ['GET', 'staff'],
            // B's role must be refused, not used.
            'staff.store' => ['POST', 'staff', ['name' => 'X', 'email' => 'x@a.test', 'password' => 'Temp12345', 'role_id' => $b->role], 422],
            'settings.business.show' => ['GET', 'settings/business'],
            'settings.business.update' => ['PATCH', 'settings/business', ['business_name' => 'Mine', 'id' => $b->tenant, 'tenant_id' => $b->tenant]],
            'settings.custom-fields.store' => ['POST', 'settings/custom-fields', ['entity' => 'product', 'type' => 'text', 'label' => 'Mine', 'tenant_id' => $b->tenant]],
            'settings.fields.index' => ['GET', 'settings/fields'],
            'settings.fields.update' => ['PATCH', "settings/fields/{$b->builtInField}", ['label' => 'Mine']],
            'settings.images.store' => ['POST', 'settings/images/logo', ['image' => UploadedFile::fake()->image('a.png')]],
            'settings.images.destroy' => ['DELETE', 'settings/images/logo'],
            'settings.invoice.show' => ['GET', 'settings/invoice'],
            'settings.invoice.update' => ['PUT', 'settings/invoice', ['terms' => 'Mine', 'tenant_id' => $b->tenant]],
            'settings.modules.index' => ['GET', 'settings/modules'],
            'settings.modules.update' => ['PUT', 'settings/modules/medicine', ['enabled' => false]],
            // Searching for B's own words finds nothing.
            'customers.index' => ['GET', 'customers?q=ZZOTHER'],
            'customers.store' => ['POST', 'customers', ['name' => 'Mine', 'tenant_id' => $b->tenant, 'id' => $b->customer]],
            'suppliers.index' => ['GET', 'suppliers?q=ZZOTHER'],
            'suppliers.store' => ['POST', 'suppliers', ['name' => 'Mine', 'tenant_id' => $b->tenant]],
            'products.index' => ['GET', "products?brand={$b->brand}"],
            'products.search' => ['GET', 'products/search?q=ZZOTHER'],
            'products.store' => ['POST', 'products', ['name' => 'Mine', 'unit' => 'Nos', 'selling_price' => 1, 'brand_id' => $b->brand, 'tenant_id' => $b->tenant]],
            'product-lists.index' => ['GET', 'product-lists'],
            'stock.index' => ['GET', 'stock'],
            'stock.adjustments.index' => ['GET', 'stock/adjustments'],
            // B's product must be refused, not moved.
            'stock.adjustments.store' => ['POST', 'stock/adjustments', ['client_key' => '00000000-0000-4000-8000-000000000001', 'reason' => 'found', 'lines' => [['product_id' => $b->product, 'change' => 1]]], 422],
            'imports.sample' => ['GET', 'imports/sample/products'],
            'imports.store' => ['POST', 'imports', ['kind' => 'customers', 'file' => UploadedFile::fake()->createWithContent('a.csv', "Name\nMine\n"), 'tenant_id' => $b->tenant]],
            'settings.stock.show' => ['GET', 'settings/stock'],
            'settings.stock.update' => ['PUT', 'settings/stock', ['allow_negative' => false, 'tenant_id' => $b->tenant]],
            'tenant.config' => ['GET', 'tenant/config'],
            'auth.me.update' => ['PATCH', 'auth/me', ['language' => 'en', 'id' => $b->user]],
            'auth.me' => ['GET', 'auth/me'],
            'auth.sessions.index' => ['GET', 'auth/sessions'],
            'auth.resend-verification' => ['POST', 'auth/resend-verification'],
            'auth.change-password' => ['POST', 'auth/change-password', ['current_password' => 'Secret123', 'password' => 'Newpass12345', 'password_confirmation' => 'Newpass12345']],
        ];
    }

    /** @param  iterable<Route>  $routes  @return list<string> business routes with no entry */
    public static function missing(iterable $routes): array
    {
        // Only the names of the cases matter here, so any id will do.
        $none = new class
        {
            public function __get(string $name): int
            {
                return 0;
            }
        };
        $covered = self::aimedAtOther($none) + self::ownOnly($none);
        $missing = [];
        foreach ($routes as $route) {
            if (in_array('tenant', $route->gatherMiddleware()) && ! isset($covered[$route->getName() ?? ''])) {
                $missing[] = $route->getName() ?? $route->uri();
            }
        }

        return $missing;
    }
}
