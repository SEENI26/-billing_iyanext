<?php

namespace App\Modules\Parties\Http;

use App\Modules\Access\OwnRecords;
use App\Modules\IndustryConfig\EntityFields;
use App\Modules\Parties\PartyService;
use App\Support\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Customers and suppliers: the route says which. */
class PartyController
{
    private string $entity;

    public function __construct(Request $request, private PartyService $parties, private EntityFields $fields)
    {
        $this->entity = $request->route('entity') ?? 'customer';
    }

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'active' => ['nullable', 'boolean']]);
        $page = Listing::matching($this->records($request), $filter['q'] ?? null)
            ->where('is_active', (bool) ($filter['active'] ?? true))->orderBy('name')->orderBy('id')->paginate(Listing::PER_PAGE);

        return Listing::respond($page, $this->payload($request));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->respond($request, $this->find($request, $id));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->respond($request, $this->parties->save($this->entity, null, $request->all(), $request->user()), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->respond($request, $this->parties->save($this->entity, $this->find($request, $id), $request->all(), $request->user()));
    }

    public function active(Request $request, int $id): JsonResponse
    {
        $party = $this->find($request, $id);
        $this->parties->setActive($this->entity, $party, $request->validate(['is_active' => ['required', 'boolean']])['is_active']);

        return $this->respond($request, $party);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->parties->delete($this->entity, $this->find($request, $id));

        return new JsonResponse(null, 204);
    }

    private function records(Request $request): Builder
    {
        return OwnRecords::limit(PartyService::MODELS[$this->entity]::query(), $request->user());
    }

    private function find(Request $request, int $id): Model
    {
        return $this->records($request)->findOrFail($id);
    }

    private function respond(Request $request, Model $party, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $this->payload($request)($party)], $status);
    }

    private function payload(Request $request): \Closure
    {
        $fields = $this->fields->for($this->entity, $request->user());

        return fn (Model $p) => ['id' => $p->id, 'is_active' => $p->is_active, 'values' => $this->fields->values($fields, $p), 'updated_at' => $p->updated_at?->toIso8601String()];
    }
}
