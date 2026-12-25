<?php

namespace App\Modules\Import\Http;

use App\Modules\Access\PermissionChecker;
use App\Modules\Import\CsvReader;
use App\Modules\Import\ImportRun;
use App\Modules\Import\ImportService;
use App\Modules\Import\RowImporter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Importing needs the same permission as adding one by hand; a run belongs to the person who sent the file. */
class ImportController
{
    private const PROBLEMS_SHOWN = 200;

    public function __construct(private ImportService $imports, private PermissionChecker $permissions) {}

    public function sample(Request $request, RowImporter $rows, string $kind): StreamedResponse
    {
        $this->authorise($request, $kind);

        return $this->download(CsvReader::write([$rows->headings($kind, $request->user())]), "$kind.csv");
    }

    public function store(Request $request): JsonResponse
    {
        $kind = $request->validate(['kind' => ['required', 'string', Rule::in(array_keys(RowImporter::KINDS))]])['kind'];
        $this->authorise($request, $kind);
        $request->validate(['file' => ['required', 'file', 'max:5120']]);
        $file = $request->file('file');

        return $this->respond($this->imports->start($kind, $file->getContent(), $file->getClientOriginalName(), $request->user()), 201);
    }

    public function show(Request $request, int $import): JsonResponse
    {
        return $this->respond($this->find($request, $import));
    }

    public function confirm(Request $request, int $import): JsonResponse
    {
        $run = $this->find($request, $import);
        $this->authorise($request, $run->kind);
        $this->imports->confirm($run);

        return $this->respond($run);
    }

    public function skipped(Request $request, int $import): StreamedResponse
    {
        $run = $this->find($request, $import);

        return $this->download($this->imports->skipped($run), "$run->kind-to-mend.csv");
    }

    private function find(Request $request, int $id): ImportRun
    {
        return ImportRun::where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function authorise(Request $request, string $kind): void
    {
        if (! $this->permissions->allows($request->user(), "$kind.create")) {
            throw new AuthorizationException;
        }
    }

    private function respond(ImportRun $run, int $status = 200): JsonResponse
    {
        $run->refresh();

        return new JsonResponse(['data' => $run->only(['id', 'kind', 'status', 'file_name', 'position', 'ignored']) + [
            'counts' => $this->imports->counts($run), 'problems' => array_slice($run->problems, 0, self::PROBLEMS_SHOWN),
        ]], $status);
    }

    private function download(string $text, string $name): StreamedResponse
    {
        return response()->streamDownload(fn () => print ($text), $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
