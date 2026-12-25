<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Models\Session;
use App\Modules\Identity\SessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController
{
    public function __construct(private SessionManager $sessions) {}

    public function index(Request $request): JsonResponse
    {
        $current = $request->session()->getId();

        return new JsonResponse(['data' => $this->sessions->for($request->user())->map(fn (Session $s) => [
            'id' => $s->publicId(),
            'ip_address' => $s->ip_address,
            'user_agent' => $s->user_agent,
            'last_active_at' => date(DATE_ATOM, $s->last_activity),
            'is_current' => $s->id === $current,
        ])->values()]);
    }

    public function destroy(Request $request, string $session): JsonResponse
    {
        $match = $this->sessions->for($request->user())->first(fn (Session $s) => hash_equals($s->publicId(), $session));
        abort_unless($match !== null, 404);
        $match->delete();

        return new JsonResponse(null, 204);
    }
}
