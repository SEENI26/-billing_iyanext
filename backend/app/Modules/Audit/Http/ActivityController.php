<?php

namespace App\Modules\Audit\Http;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Models\LoginEvent;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\EntityFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController
{
    public function index(Request $request, EntityFields $fields): JsonResponse
    {
        $filter = $request->validate(['action' => ['sometimes', 'string', 'max:80'], 'from' => ['sometimes', 'date'], 'to' => ['sometimes', 'date']]);
        $page = AuditLog::query()
            ->when($filter['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', date('Y-m-d', strtotime("$v +1 day"))))
            ->latest('id')->paginate(50);

        // A price a person may not see on the product must not show up here either.
        // Support staff of the platform see none of them.
        $user = $request->user();
        $visible = $user instanceof User ? $fields->for('product', $user) : array_filter($fields->all('product'), fn ($f) => $f['permission'] === null);
        $secret = array_flip(array_diff(array_column($fields->all('product'), 'key'), array_column($visible, 'key')));
        foreach ($page as $entry) {
            if ($entry->actor_type === 'platform') {
                $entry->actor_name = __('Platform support');
            }
            if ($entry->entity_type === 'product') {
                $entry->before = array_diff_key($entry->before ?? [], $secret) ?: null;
                $entry->after = array_diff_key($entry->after ?? [], $secret) ?: null;
            }
        }

        return new JsonResponse(['data' => $page->getCollection()->map->makeHidden('tenant_id'), 'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function logins(): JsonResponse
    {
        $page = LoginEvent::latest('id')->paginate(50);
        $names = User::whereIn('id', $page->pluck('user_id'))->pluck('name', 'id');

        return new JsonResponse([
            'data' => $page->getCollection()->map(fn (LoginEvent $e) => ['user_name' => $names[$e->user_id] ?? null] + $e->only(['id', 'outcome', 'ip_address', 'user_agent', 'created_at'])),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
