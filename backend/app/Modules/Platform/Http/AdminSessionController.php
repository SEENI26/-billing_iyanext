<?php

namespace App\Modules\Platform\Http;

use App\Modules\Platform\Models\AdminSession;
use App\Modules\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Where an administrator is signed in, and how they end it. */
class AdminSessionController
{
    public function index(Request $request): JsonResponse
    {
        $current = $request->session()->getId();

        return new JsonResponse(['data' => $this->mine($request)->map(fn (AdminSession $s) => [
            'id' => $s->publicId(), 'ip_address' => $s->ip_address, 'user_agent' => $s->user_agent,
            'last_active_at' => date(DATE_ATOM, $s->last_activity), 'is_current' => $s->id === $current,
        ])->values()]);
    }

    public function destroy(Request $request, string $session, PlatformAudit $audit): JsonResponse
    {
        $match = $this->mine($request)->first(fn (AdminSession $s) => hash_equals($s->publicId(), $session));
        abort_unless($match !== null, 404);
        $match->delete();
        // A "remember me" elsewhere would otherwise bring it back.
        $request->user()->forceFill(['remember_token' => null])->save();
        $audit->record('admin.session_ended', $request->user());

        return new JsonResponse(null, 204);
    }

    private function mine(Request $request): Collection
    {
        return AdminSession::where('user_id', $request->user()->id)->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)->orderByDesc('last_activity')->get();
    }
}
