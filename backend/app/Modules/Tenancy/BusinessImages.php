<?php

namespace App\Modules\Tenancy;

use App\Modules\Audit\AuditLogger;
use App\Modules\Subscription\LimitGuard;
use App\Support\ImageRedraw;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The logo and signature of the business in context: private files, always re-drawn before saving. */
class BusinessImages
{
    private const MAX_SIDE = 800;

    public function __construct(private TenantContext $context, private AuditLogger $audit, private LimitGuard $limits) {}

    public function response(string $kind): StreamedResponse
    {
        $path = $this->context->get()->{"{$kind}_path"};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, "$kind.png", ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=0, must-revalidate', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(string $kind, UploadedFile $image): void
    {
        $path = "tenants/{$this->context->id()}/$kind-".Str::random(20).'.png';
        $png = ImageRedraw::png($image->getContent(), self::MAX_SIDE);
        $this->limits->mustHaveSpace(strlen($png));
        Storage::disk('local')->put($path, $png);
        $this->replace($kind, $path);
    }

    public function remove(string $kind): void
    {
        $this->replace($kind, null);
    }

    private function replace(string $kind, ?string $path): void
    {
        $tenant = $this->context->get();
        $old = $tenant->{"{$kind}_path"};
        $tenant->update(["{$kind}_path" => $path]);
        $this->audit->record($path ? "settings.{$kind}_changed" : "settings.{$kind}_removed");

        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }
}
