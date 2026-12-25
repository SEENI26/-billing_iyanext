<?php

namespace App\Modules\Import;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Subscription\LimitGuard;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ImportService
{
    public const MAX_ROWS = 10000;

    private const BATCH = 200;

    public function __construct(private RowImporter $rows, private AuditLogger $audit, private TenantContext $context, private LimitGuard $limits) {}

    /** Keeps the file and has it checked. A file that cannot be used at all is refused here. */
    public function start(string $kind, string $bytes, string $name, User $by): ImportRun
    {
        try {
            $csv = CsvReader::fromString($bytes);
        } catch (UnreadableFile $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $total = iterator_count($csv->rows());
        if ($total === 0 || $total > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => $total ? __('A file may have up to 10,000 rows. Split it into smaller files.') : __('This file has no rows under the headings.')]);
        }
        [, $ignored] = $this->rows->columns($kind, $csv->headings(), $by);

        $this->limits->mustHaveSpace(strlen($bytes));
        $path = "tenants/{$this->context->id()}/imports/".bin2hex(random_bytes(16)).'.csv';
        Storage::disk('local')->put($path, $bytes);
        $run = ImportRun::create(['user_id' => $by->id, 'kind' => $kind, 'status' => 'checking', 'file_path' => $path, 'file_name' => mb_substr($name, 0, 255), 'ignored' => $ignored, 'total' => $total]);
        ProcessImport::dispatch($run->id);

        return $run;
    }

    public function confirm(ImportRun $run): void
    {
        DB::transaction(function () use ($run) {
            $run = ImportRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'ready') {
                throw in_array($run->status, ['importing', 'done'], true)
                    ? new ApiProblem('already_started', __('This file is already being imported.'), 409)
                    : new ApiProblem('not_ready', __('This file is not ready to import.'), 409);
            }
            $run->update(['status' => 'importing', 'position' => 0, 'new_count' => 0, 'exists_count' => 0, 'problems' => []]);
            ProcessImport::dispatch($run->id)->afterCommit();
        });
    }

    /** Deals with the next rows, all or none of them. Returns whether there are more. */
    public function work(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $run = ImportRun::with('user')->lockForUpdate()->findOrFail($id);
            if (! in_array($run->status, ['checking', 'importing'], true)) {
                return false;
            }
            $csv = $this->file($run);
            [$columns] = $this->rows->columns($run->kind, $csv->headings(), $run->user);
            $width = count($csv->headings());
            $problems = $run->problems;
            $bad = array_flip(array_column($problems, 'line'));
            $importing = $run->status === 'importing';
            $seen = [];
            $at = 0;

            foreach ($csv->rows() as $line => $cells) {
                $at++;
                if ($at > $run->position + self::BATCH) {
                    break;
                }
                if ($at <= $run->position && ($importing || isset($bad[$line]))) {
                    continue;
                }
                [$values, $wrong] = $this->rows->read($columns, $cells, $width);
                $marks = $this->rows->marks($run->kind, $values);
                if ($at <= $run->position) {
                    $seen += array_flip($marks);

                    continue;
                }

                if (! $wrong && ((isset($marks[0]) && isset($seen[$marks[0]])) || $this->rows->exists($run->kind, $values))) {
                    $run->exists_count++;
                } elseif ($wrong = $wrong ?: ($importing ? $this->rows->import($run->kind, $values, $run->user) : $this->rows->problems($run->kind, $values, $run->user))) {
                    $problems[] = ['line' => $line, 'errors' => $wrong];
                } else {
                    $run->new_count++;
                    $seen += $importing ? [] : array_flip($marks);
                }
            }

            $run->position = min($run->position + self::BATCH, $run->total);
            $run->problems = $problems;
            $more = $run->position < $run->total;
            if (! $more) {
                $run->status = $importing ? 'done' : 'ready';
            }
            $run->save();
            if (! $more && $importing) {
                $this->audit->record('import.finished', $run, [], ['kind' => $run->kind, 'file' => $run->file_name] + $this->counts($run));
            }

            return $more;
        });
    }

    /** The rows that were not taken, with what is wrong, to be mended and sent again. */
    public function skipped(ImportRun $run): string
    {
        $csv = $this->file($run);
        $problems = array_column($run->problems, 'errors', 'line');
        $keep = array_keys(array_filter($csv->headings(), fn ($h) => ! in_array($h, RowImporter::problemHeadings(), true)));
        $row = fn (array $cells, string $last) => [...array_map(fn ($i) => CsvReader::plain($cells[$i] ?? ''), $keep), $last];

        $rows = [$row($csv->headings(), __('Problem'))];
        foreach ($csv->rows() as $line => $cells) {
            if (isset($problems[$line])) {
                $rows[] = $row($cells, implode(' ', $problems[$line]));
            }
        }

        return CsvReader::write($rows);
    }

    /** @return array{total: int, new: int, exists: int, problem: int} */
    public function counts(ImportRun $run): array
    {
        return ['total' => $run->total, 'new' => $run->new_count, 'exists' => $run->exists_count, 'problem' => count($run->problems)];
    }

    private function file(ImportRun $run): CsvReader
    {
        return CsvReader::fromString(Storage::disk('local')->get($run->file_path) ?? throw new UnreadableFile('The file of this import is gone.'));
    }
}
