<?php

namespace App\Modules\Import;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\ProductService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Gstin;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\IndustryConfig\EntityFields;
use App\Modules\Parties\PartyService;
use App\Support\ApiProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Turns the rows of a CSV file into what the forms send, so both follow the same rules. */
class RowImporter
{
    /** Kind => [entity, what tells one record from another, strongest first]. */
    public const KINDS = [
        'products' => ['product', ['code', 'barcode', 'name']],
        'customers' => ['customer', ['gstin', 'mobile', 'name']],
        'suppliers' => ['supplier', ['gstin', 'mobile', 'name']],
    ];

    private const YES = ['yes', 'y', 'true', '1', 'ஆம்'];

    private const NO = ['no', 'n', 'false', '0', 'இல்லை'];

    public function __construct(private EntityFields $fields, private ProductService $products, private PartyService $parties) {}

    /** @return list<string> the headings of the sample file, in the person's language */
    public function headings(string $kind, User $by): array
    {
        return array_map($this->label(...), $this->fields->for(self::KINDS[$kind][0], $by));
    }

    /**
     * Which field each column of a file holds.
     *
     * @param  list<string>  $headings
     * @return array{array<int, array<string, mixed>>, list<string>} [column => field, headings nobody knows]
     */
    public function columns(string $kind, array $headings, User $by): array
    {
        $entity = self::KINDS[$kind][0];
        $known = [];
        foreach ($this->fields->all($entity) as $field) {
            foreach ([$field['key'], $field['label_ta'], $field['label']] as $name) {
                $known[$this->fold((string) $name)] = $field;
            }
        }
        $allowed = array_column($this->fields->for($entity, $by), null, 'key');

        $columns = $ignored = [];
        foreach ($headings as $i => $heading) {
            $field = $known[$this->fold(CsvReader::plain($heading))] ?? null;
            if ($field === null) {
                if ($heading !== '' && ! in_array($heading, self::problemHeadings(), true)) {
                    $ignored[] = mb_substr($heading, 0, 100);
                }
            } elseif (! isset($allowed[$field['key']])) {
                throw $this->refuse(__('You are not allowed to fill in this column. Take it out of the file: :names', ['names' => $this->label($field)]));
            } elseif (in_array($field['key'], array_column($columns, 'key'), true)) {
                throw $this->refuse(__('This column is in the file twice: :names', ['names' => $this->label($field)]));
            } else {
                $columns[$i] = $field;
            }
        }

        $missing = array_filter($allowed, fn ($f) => $f['is_required'] && ! in_array($f['key'], array_column($columns, 'key'), true));
        if ($missing) {
            throw $this->refuse(__('The file needs these columns too: :names', ['names' => implode(', ', array_map($this->label(...), $missing))]));
        }

        return [$columns, array_slice($ignored, 0, 50)];
    }

    /**
     * @param  array<int, array<string, mixed>>  $columns
     * @param  list<string>  $cells
     * @return array{array<string, mixed>, list<string>} [field key => value, what is wrong]
     */
    public function read(array $columns, array $cells, int $width): array
    {
        $values = $errors = [];
        foreach ($columns as $i => $field) {
            $text = trim(CsvReader::plain($cells[$i] ?? ''));
            if ($field['type'] === 'text' && preg_match('/^\d+([.,]\d+)?E\+\d+$/i', $text)) {
                $errors[] = $this->label($field).': '.__('Excel changed this number. Format the column as Text, type it again and save.');
            }
            $values[$field['key']] = $text === '' ? null : $this->value($field, $text);
        }
        if (trim(implode('', array_slice($cells, $width))) !== '') {
            $errors[] = __('This row has more cells than there are headings. A name with a comma needs quotes around it.');
        }

        return [$values, $errors];
    }

    /** @return list<string> what this row could be recognised by, strongest first */
    public function marks(string $kind, array $values): array
    {
        $marks = [];
        foreach (self::KINDS[$kind][1] as $key) {
            if (($value = $this->identity($key, $values[$key] ?? null)) !== null) {
                $marks[] = "$key:".$this->fold($value);
            }
        }

        return $marks;
    }

    /** The strongest thing a row has decides: two products of one name but different codes are two products. */
    public function exists(string $kind, array $values): bool
    {
        [$entity, $keys] = self::KINDS[$kind];
        foreach ($keys as $key) {
            if (($value = $this->identity($key, $values[$key] ?? null)) !== null) {
                $model = $entity === 'product' ? Product::class : PartyService::MODELS[$entity];

                // Naming both states lets the name index be used.
                return $model::query()->where($key, $value)->when($key === 'name', fn (Builder $q) => $q->whereIn('is_active', [true, false]))->exists();
            }
        }

        return false;
    }

    /** @return list<string> what is wrong with these values, without saving them */
    public function problems(string $kind, array $values, User $by): array
    {
        return $this->problemsOf($kind, fn () => $kind === 'products' ? $this->products->check(null, $values, $by) : $this->parties->check(self::KINDS[$kind][0], null, $values, $by));
    }

    /** @return list<string> what stopped it from being saved, or nothing */
    public function import(string $kind, array $values, User $by): array
    {
        return $this->problemsOf($kind, fn () => $kind === 'products' ? $this->products->save(null, $values, $by) : $this->parties->save(self::KINDS[$kind][0], null, $values, $by));
    }

    /** @return list<string> the last heading of the file of rows to mend, in every language */
    public static function problemHeadings(): array
    {
        return [__('Problem', locale: 'en'), __('Problem', locale: 'ta')];
    }

    private function problemsOf(string $kind, callable $do): array
    {
        try {
            $do();

            return [];
        } catch (ApiProblem $e) {
            // The subscription is full: this row and those after it stay out of it.
            return [$e->getMessage()];
        } catch (ValidationException $e) {
            $labels = array_column($this->fields->all(self::KINDS[$kind][0]), null, 'key');
            $problems = [];
            foreach ($e->errors() as $key => $messages) {
                $field = $labels[strstr($key.'.', '.', true)] ?? null;
                $problems[] = ($field ? $this->label($field).': ' : '').$messages[0];
            }

            return array_values(array_unique($problems));
        }
    }

    private function identity(string $key, mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return match ($key) {
            'gstin' => Gstin::normalise($value),
            'mobile' => IndianMobile::normalise($value) ?? $value,
            default => $value,
        };
    }

    /** What a person typed in a spreadsheet, as the form would send it. What makes no sense is left for the rules to refuse. */
    private function value(array $field, string $text): mixed
    {
        return match ($field['type']) {
            'decimal', 'number' => $this->number($text),
            'boolean' => in_array($this->fold($text), self::YES, true) ? true : (in_array($this->fold($text), self::NO, true) ? false : $text),
            'select' => $this->option($field, $text),
            'multiselect' => array_map(fn ($part) => $this->option($field, trim($part)), preg_split('/[,;|]/', $text, -1, PREG_SPLIT_NO_EMPTY)),
            'date' => $this->date($text),
            default => $text,
        };
    }

    private function number(string $text): string
    {
        $text = preg_replace('/^(₹|Rs\.?|INR)\s*/iu', '', $text);

        // 1,250.00 and 1,25,000 both occur. A comma anywhere else is left in, so it is refused.
        return preg_match('/^-?\d{1,3}(,\d{2,3})*,\d{3}(\.\d+)?$/', $text) ? str_replace(',', '', $text) : $text;
    }

    private function option(array $field, string $text): string
    {
        foreach ($field['options'] ?? [] as $option) {
            if (in_array($this->fold($text), array_map(fn ($name) => $this->fold((string) $name), [$option['value'], $option['label'], $option['label_ta'] ?? '']), true)) {
                return (string) $option['value'];
            }
        }

        return $text;
    }

    /** In India the day comes first. */
    private function date(string $text): string
    {
        return preg_match('~^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$~', $text, $m) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : $text;
    }

    private function label(array $field): string
    {
        return app()->getLocale() === 'ta' ? ($field['label_ta'] ?: $field['label']) : $field['label'];
    }

    private function fold(string $text): string
    {
        return mb_strtolower(Str::squish($text));
    }

    private function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
