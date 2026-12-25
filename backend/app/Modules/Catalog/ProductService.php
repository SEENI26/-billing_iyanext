<?php

namespace App\Modules\Catalog;

use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductSupplier;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\AttributeValidator;
use App\Modules\IndustryConfig\EntityFields;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\MovementKind;
use App\Modules\Stock\StockService;
use App\Modules\Subscription\Limit;
use App\Modules\Subscription\LimitGuard;
use App\Support\Decimal;
use App\Support\InUse;
use App\Support\Listing;
use App\Support\Today;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Products. The same rules apply to the form and to a CSV file. */
class ProductService
{
    private const SEARCH_LENGTH = 1000;

    /** Field key => [list, column]. The person types a name; the product keeps its id. */
    private const LISTS = ['category' => ['categories', 'category_id'], 'subcategory' => ['categories', 'subcategory_id'], 'brand' => ['brands', 'brand_id'], 'unit' => ['units', 'unit_id']];

    public function __construct(private EntityFields $fields, private AttributeValidator $validator, private ProductLists $lists, private StockService $stock, private AuditLogger $audit, private LimitGuard $limits) {}

    /** The fields a form for this product has. */
    public function formFields(?Product $product, User $by): array
    {
        // Stock is changed by what happens to it, never by typing over the number.
        return array_values(array_filter($this->fields->for('product', $by), fn ($f) => $product === null || $f['key'] !== 'opening_stock'));
    }

    /** Checks the values without saving anything. */
    public function check(?Product $product, array $input, User $by): array
    {
        $quantity = ['decimal:0,3'];
        $values = $this->validator->validate('product', $input, $this->formFields($product, $by), [
            'name' => ['max:200'], 'code' => ['max:60'], 'barcode' => ['max:60'], 'unit' => ['max:30'],
            'category' => ['max:100'], 'subcategory' => ['max:100'], 'brand' => ['max:100'],
            'gst_rate' => ['decimal:0,2'], 'opening_stock' => $quantity, 'min_stock' => $quantity, 'max_stock' => $quantity,
        ], ['hsn_sac.regex' => __('An HSN or SAC code has 4 to 8 digits.')]);

        $now = fn (string $key) => array_key_exists($key, $values) ? $values[$key] : $product?->getAttribute($key);
        $errors = [];
        if ($now('min_stock') !== null && $now('max_stock') !== null && Decimal::cmp($now('max_stock'), $now('min_stock')) < 0) {
            $errors['max_stock'] = __('The maximum must not be below the minimum.');
        }
        if (($values['subcategory'] ?? null) !== null && $now('category') === null) {
            $errors['subcategory'] = __('Choose a category first.');
        }
        if (($values['code'] ?? null) !== null && Product::where('code', $values['code'])->when($product, fn ($q) => $q->whereKeyNot($product->id))->exists()) {
            $errors['code'] = $this->codeTaken();
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }

    public function save(?Product $product, array $input, User $by): Product
    {
        $values = $this->check($product, $input, $by);

        try {
            return DB::transaction(function () use ($product, $values) {
                if (! $product) {
                    $this->limits->mustAllow(Limit::Products);
                }
                $product = $product ? Product::lockForUpdate()->findOrFail($product->id) : new Product;
                $all = $this->fields->all('product');
                $before = $product->exists ? $this->fields->values($all, $product) : [];
                $split = $this->fields->split($all, $values);

                $product->fill($this->columns($product, $split['columns']));
                $product->setAttribute('attributes', $split['attributes'] + ($product->getAttribute('attributes') ?? []));
                $product->unsetRelations();
                $product->search_text = $this->searchText($product);
                $product->save();
                $product->refresh();
                if (! $before) {
                    $this->stock->open($product);
                    if (($values['opening_stock'] ?? null) !== null) {
                        $this->stock->move(MovementKind::Opening, 'product', $product->id, [['product_id' => $product->id, 'quantity' => $values['opening_stock'], 'unit_cost' => $product->purchase_price ?? '0']], Today::date());
                    }
                } elseif ($product->wasChanged('is_service') && $product->is_service && Decimal::cmp($this->stock->levels([$product->id], lock: true)[$product->id]['quantity'], '0') !== 0) {
                    throw ValidationException::withMessages(['is_service' => __('This product still has stock. Bring it to zero first.')]);
                }

                $this->audit->difference('product.'.($before ? 'updated' : 'created'), $product, $before, $this->fields->values($all, $product));

                return $product;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Someone else took the code between the check and the save.
            throw str_contains($e->getMessage(), 'products_tenant_id_code_unique') ? ValidationException::withMessages(['code' => $this->codeTaken()]) : $e;
        }
    }

    public function setActive(Product $product, bool $active): void
    {
        if ($product->is_active !== $active) {
            $product->update(['is_active' => $active]);
            $this->audit->record($active ? 'product.switched_on' : 'product.switched_off', $product, [], ['name' => $product->name]);
        }
    }

    /** @param  list<array{supplier_id: int, supplier_code?: ?string}>  $rows */
    public function setSuppliers(Product $product, array $rows): void
    {
        DB::transaction(function () use ($product, $rows) {
            ProductSupplier::where('product_id', $product->id)->whereNotIn('supplier_id', array_column($rows, 'supplier_id'))->delete();
            foreach ($rows as $row) {
                ProductSupplier::updateOrCreate(['product_id' => $product->id, 'supplier_id' => $row['supplier_id']], ['supplier_code' => $row['supplier_code'] ?? null]);
            }
            $product->load('suppliers.supplier');
            $this->audit->record('product.suppliers_changed', $product, [], ['suppliers' => $product->suppliers->map(fn ($s) => $s->supplier->name)->all()]);
        });
    }

    public function setImage(Product $product, ?string $png): void
    {
        $old = $product->image_path;
        $path = $png === null ? null : "tenants/{$product->tenant_id}/products/{$product->id}-".bin2hex(random_bytes(10)).'.png';
        if ($path) {
            $this->limits->mustHaveSpace(strlen($png));
            Storage::disk('local')->put($path, $png);
        }
        $product->update(['image_path' => $path]);
        $this->audit->record($path ? 'product.image_changed' : 'product.image_removed', $product, [], ['name' => $product->name]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    public function delete(Product $product): void
    {
        InUse::check(fn () => DB::transaction(function () use ($product) {
            $before = array_filter($this->fields->values($this->fields->all('product'), $product), fn ($v) => $v !== null);
            // Only its empty stock row goes with it; a movement refuses.
            StockBalance::where('product_id', $product->id)->delete();
            $product->delete();
            $this->audit->record('product.deleted', $product, $before);
        }), __('This has history, so it cannot be deleted. Switch it off instead.'));

        if ($product->image_path) {
            Storage::disk('local')->delete($product->image_path);
        }
    }

    /** For the billing screen and pickers: an exact barcode or code first, then names that start with the text. */
    public function search(string $text, int $limit): Collection
    {
        $text = trim($text);
        if ($text === '') {
            return new Collection;
        }

        return Product::with(Product::NAMES)->where('is_active', true)
            ->where(fn ($q) => $q->where('barcode', $text)->orWhere('code', $text)->orWhere(fn ($words) => Listing::matching($words, $text)))
            ->orderByRaw('case when barcode = ? or code = ? then 0 when name like ? then 1 else 2 end', [$text, $text, Listing::plain($text).'%'])
            ->orderBy('name')->orderBy('id')->limit($limit)->get();
    }

    public function refreshSearch(Builder $products): void
    {
        $fields = $this->fields->all('product');
        $products->with(Product::NAMES)->chunkById(500, function (Collection $chunk) use ($fields) {
            foreach ($chunk as $product) {
                $product->timestamps = false;
                $product->search_text = $this->searchText($product, $fields);
                $product->saveQuietly();
            }
        });
    }

    private function searchText(Product $product, ?array $fields = null): string
    {
        return mb_substr($this->fields->searchText('product', $product, $fields), 0, self::SEARCH_LENGTH);
    }

    /** Turns typed names into ids, adding the ones that are new. */
    private function columns(Product $product, array $columns): array
    {
        unset($columns['opening_stock']);
        if (array_key_exists('is_service', $columns)) {
            $columns['is_service'] = (bool) $columns['is_service'];
        }
        foreach (self::LISTS as $key => [$kind, $column]) {
            if (! array_key_exists($key, $columns)) {
                continue;
            }
            $parent = $key === 'subcategory' ? ($columns['category_id'] ?? $product->category_id) : null;
            $columns[$column] = $columns[$key] === null ? null : $this->lists->resolve($kind, $columns[$key], $parent);
            unset($columns[$key]);
        }
        // A subcategory belongs to its category, so it cannot stay behind when the category changes.
        if (array_key_exists('category_id', $columns) && $columns['category_id'] !== $product->category_id) {
            $columns += ['subcategory_id' => null];
        }

        return $columns;
    }

    private function codeTaken(): string
    {
        return __('Another product already has this code.');
    }
}
