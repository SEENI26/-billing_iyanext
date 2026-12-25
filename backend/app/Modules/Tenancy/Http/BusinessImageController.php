<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Audit\AuditLogger;
use App\Modules\Subscription\LimitGuard;
use App\Modules\Tenancy\TenantContext;
use App\Support\ImageRedraw;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The business's logo and signature: private files, always re-drawn before saving. */
class BusinessImageController
{
    private const MAX_SIDE = 800;

    public function __construct(private TenantContext $context, private AuditLogger $audit, private LimitGuard $limits) {}

    public function show(string $kind): StreamedResponse
    {
        $path = $this->context->get()->{"{$kind}_path"};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, "$kind.png", ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=0, must-revalidate', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, string $kind): JsonResponse
    {
        $request->validate(['image' => ImageRedraw::RULES]);

        $tenant = $this->context->get();
        $path = "tenants/{$tenant->id}/$kind-".Str::random(20).'.png';
        $png = ImageRedraw::png($request->file('image')->getContent(), self::MAX_SIDE);
        $this->limits->mustHaveSpace(strlen($png));
        Storage::disk('local')->put($path, $png);
        $this->replace($kind, $path);

        return new JsonResponse(null, 204);
    }

    public function destroy(string $kind): JsonResponse
    {
        $this->replace($kind, null);

        return new JsonResponse(null, 204);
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
