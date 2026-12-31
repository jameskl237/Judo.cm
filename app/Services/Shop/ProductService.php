<?php

namespace App\Services\Shop;

use App\Enums\ProductKind;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\PhotoStorage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Catalogue de la boutique : le président et l'administrateur l'écrivent, tout le monde le lit, même sans compte (BOU-01, BOU-08). */
class ProductService
{
    public const MAX_PHOTOS = 6;

    public function __construct(private AccessService $access, private AuditLogger $audit) {}

    /**
     * Un produit masqué ne se montre qu'à ceux qui gèrent la boutique.
     *
     * @return Builder<Product>
     */
    public function visibleTo(?User $user, string $kind = '', string $term = ''): Builder
    {
        $term = Str::squish($term);

        return Product::with('variants')
            ->unless($user !== null && $this->access->canManageShop($user), fn (Builder $query) => $query->where('visible', true))
            ->when($kind !== '', fn (Builder $query) => $query->where('kind', $kind))
            ->when($term !== '', function (Builder $query) use ($term) {
                foreach (explode(' ', $term) as $word) {
                    $query->whereAny(['name', 'description'], 'like', '%'.addcslashes($word, '%_\\').'%');
                }
            })
            ->orderBy('name')->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $input  name, kind, description, visible et rows : id, size, color, price, available, et facultatifs stock (vide : sans compter) et stock_seen, le stock affiché avant la saisie
     * @param  list<string>  $keptPhotos  photos actuelles à garder, dans l'ordre voulu
     * @param  list<UploadedFile>  $newPhotos
     */
    public function save(User $actor, ?Product $product, array $input, array $keptPhotos = [], array $newPhotos = []): Product
    {
        throw_unless($this->access->canManageShop($actor), AuthorizationException::class, __('Le catalogue est géré par le président de la fédération.'));
        $kept = array_values(array_intersect($keptPhotos, $product->photos ?? []));
        $data = $this->validate($input, $kept, $newPhotos);
        $stored = [];

        try {
            $saved = DB::transaction(function () use ($actor, $product, $data, $kept, $newPhotos, &$stored): Product {
                $product = $product ? Product::lockForUpdate()->findOrFail($product->id) : new Product;
                $isNew = ! $product->exists;
                $old = $product->photos ?? [];
                foreach ($newPhotos as $photo) {
                    $stored[] = (string) $photo->store('products', 'local');
                }
                $product->forceFill([
                    'name' => $data['name'], 'kind' => $data['kind'], 'description' => $data['description'] ?? null,
                    'visible' => (bool) $data['visible'], 'photos' => [...$kept, ...$stored],
                ]);
                $fields = array_keys($product->getDirty());
                $product->save();
                $prices = $this->saveVariants($product, $data['rows']);

                if ($isNew) {
                    $this->audit->record('boutique.produit_cree', $actor, $product);
                } elseif ($fields !== [] || $prices !== []) {
                    $this->audit->record('boutique.produit_modifie', $actor, $product, array_filter(['champs' => $fields, 'lignes' => $prices]));
                }
                DB::afterCommit(fn () => Storage::disk('local')->delete(array_diff($old, $product->photos)));

                return $product;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);

            throw $e;
        }

        return $saved->load('variants');
    }

    /**
     * Une ligne gardée conserve son identifiant ; une ligne retirée est effacée.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<string> ce qui change, pour le journal
     */
    private function saveVariants(Product $product, array $rows): array
    {
        $existing = $product->variants()->lockForUpdate()->get()->keyBy('id');
        $changes = [];
        $describe = fn (ProductVariant $variant): string => trim($variant->label.' : '.$variant->price.' FCFA'.($variant->stock === null ? '' : ', stock '.$variant->stock), ' :');

        foreach ($rows as $position => $row) {
            $variant = $existing->pull((string) ($row['id'] ?? '')) ?? new ProductVariant;
            $variant->forceFill([
                'product_id' => $product->id, 'size' => (string) ($row['size'] ?? ''), 'color' => (string) ($row['color'] ?? ''),
                'price' => (int) $row['price'], 'available' => (bool) $row['available'],
            ]);
            $this->setStock($variant, $row, $position);
            if ($variant->isDirty()) {
                $changes[] = $describe($variant).($variant->available ? '' : ' (épuisé)');
            }
            $variant->forceFill(['position' => $position])->save();
        }
        foreach ($existing as $variant) {
            $changes[] = $describe($variant).' (retiré)';
            $variant->delete();
        }

        return $changes;
    }

    /**
     * Un stock laissé tel quel garde les ventes faites pendant la saisie ; un stock changé ne les écrase pas.
     *
     * @param  array<string, mixed>  $row
     */
    private function setStock(ProductVariant $variant, array $row, int $position): void
    {
        if (! array_key_exists('stock', $row)) {
            return;
        }

        $number = fn (mixed $value): ?int => filled($value) ? (int) $value : null;
        $stock = $number($row['stock']);
        $seen = array_key_exists('stock_seen', $row) ? $number($row['stock_seen']) : $variant->stock;

        if ($variant->exists && $stock === $seen) {
            return;
        }
        if ($variant->exists && $seen !== $variant->stock) {
            throw ValidationException::withMessages(["rows.$position.stock_seen" => __('Le stock a changé pendant votre saisie : il est maintenant de :count. Vérifiez, puis enregistrez de nouveau.', ['count' => $variant->stock ?? '—'])]);
        }

        $variant->forceFill(['stock' => $stock]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $kept
     * @param  list<UploadedFile>  $photos
     * @return array<string, mixed>
     */
    private function validate(array $input, array $kept, array $photos): array
    {
        $data = Validator::make([...$input, 'photos' => $photos], [
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::enum(ProductKind::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'visible' => ['required', 'boolean'],
            'photos' => ['array', 'max:'.max(0, self::MAX_PHOTOS - count($kept))],
            'photos.*' => PhotoStorage::RULES,
            'rows' => ['required', 'array', 'list', 'max:100'],
            'rows.*.id' => ['nullable', 'string'],
            'rows.*.size' => ['nullable', 'string', 'max:40'],
            'rows.*.color' => ['nullable', 'string', 'max:40'],
            'rows.*.price' => ['required', 'integer', 'min:1', 'max:10000000'],
            'rows.*.available' => ['required', 'boolean'],
            'rows.*.stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'rows.*.stock_seen' => ['nullable', 'integer'],
        ], [
            'rows.required' => __('Ajoutez au moins une ligne avec un prix.'),
            'photos.max' => __(':count photos au plus.', ['count' => self::MAX_PHOTOS]),
        ], [
            'name' => __('nom'), 'kind' => __('type'), 'description' => __('description'), 'photos.*' => __('photo'),
            'rows.*.size' => __('taille'), 'rows.*.color' => __('couleur'), 'rows.*.price' => __('prix'), 'rows.*.stock' => __('stock'),
        ])->validate();

        $seen = [];
        foreach ($data['rows'] as $index => $row) {
            $data['rows'][$index]['size'] = Str::squish((string) ($row['size'] ?? ''));
            $data['rows'][$index]['color'] = Str::squish((string) ($row['color'] ?? ''));
            $key = Str::lower($data['rows'][$index]['size'].'|'.$data['rows'][$index]['color']);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(["rows.$index.size" => __('Cette taille et cette couleur sont déjà dans la liste.')]);
            }
            $seen[$key] = true;
        }

        return $data;
    }
}
