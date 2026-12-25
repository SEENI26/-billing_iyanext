<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Tenancy\BusinessImages;
use App\Support\ImageRedraw;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BusinessImageController
{
    public function __construct(private BusinessImages $images) {}

    public function show(string $kind): StreamedResponse
    {
        return $this->images->response($kind);
    }

    public function store(Request $request, string $kind): JsonResponse
    {
        $request->validate(['image' => ImageRedraw::RULES]);
        $this->images->store($kind, $request->file('image'));

        return new JsonResponse(null, 204);
    }

    public function destroy(string $kind): JsonResponse
    {
        $this->images->remove($kind);

        return new JsonResponse(null, 204);
    }
}
