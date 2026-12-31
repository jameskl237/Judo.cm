<?php

namespace App\Livewire\Shop;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVideo;
use App\Services\Identity\PhotoStorage;
use App\Services\Shop\ProductService;
use App\Services\Shop\ProductVideoService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Le président ajoute ou modifie un produit, avec une ligne par taille et couleur (BOU-01). */
class ProductForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?string $productId = null;

    public string $name = '';

    public string $kind = '';

    public string $description = '';

    public bool $visible = true;

    /** @var list<array{id: ?string, size: string, color: string, price: string, stock: string, stock_seen: string, available: bool}> */
    public array $rows = [];

    /** @var list<string> photos déjà enregistrées, encore gardées */
    public array $kept = [];

    /** @var list<TemporaryUploadedFile> photos choisies, pas encore enregistrées */
    public array $added = [];

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    /** Remplissage rapide : une ligne pour chaque taille dans chaque couleur. */
    public string $sizes = '';

    public string $colors = '';

    public string $price = '';

    public string $stock = '';

    public function mount(?Product $product = null): void
    {
        $this->authorize('manage-shop');

        if (! $product?->exists) {
            $this->addRow();

            return;
        }

        $this->productId = $product->id;
        $this->fill(['name' => $product->name, 'kind' => $product->kind->value, 'description' => (string) $product->description, 'visible' => $product->visible, 'kept' => $product->photos]);
        $this->rows = $product->variants->map(fn (ProductVariant $variant): array => [
            'id' => $variant->id, 'size' => $variant->size, 'color' => $variant->color, 'price' => (string) $variant->price, 'stock' => (string) $variant->stock, 'stock_seen' => (string) $variant->stock, 'available' => $variant->available,
        ])->values()->all();
    }

    public function addRow(string $size = '', string $color = '', string $price = '', string $stock = ''): void
    {
        $this->rows[] = ['id' => null, 'size' => $size, 'color' => $color, 'price' => $price, 'stock' => $stock, 'stock_seen' => '', 'available' => true];
    }

    public function removeRow(int $index): void
    {
        unset($this->rows[$index]);
        $this->rows = array_values($this->rows);
        $this->resetErrorBag();
    }

    public function fillRows(): void
    {
        $data = $this->validate(['price' => ['required', 'integer', 'min:1', 'max:10000000'], 'sizes' => ['nullable', 'string', 'max:500'], 'colors' => ['nullable', 'string', 'max:500'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:1000000']], attributes: ['price' => __('prix'), 'stock' => __('stock')]);
        $split = fn (?string $list): array => collect(explode(',', (string) $list))->map(fn (string $word): string => Str::squish($word))->filter(filled(...))->unique()->values()->all() ?: [''];
        // La ligne vide du départ laisse la place.
        $this->rows = array_values(array_filter($this->rows, fn (array $row): bool => $row['id'] !== null || $row['size'].$row['color'].$row['price'].$row['stock'] !== ''));
        $known = array_map(fn (array $row): string => Str::lower($row['size'].'|'.$row['color']), $this->rows);

        foreach ($split($data['colors']) as $color) {
            foreach ($split($data['sizes']) as $size) {
                if (count($this->rows) < 100 && ! in_array(Str::lower("$size|$color"), $known, true)) {
                    $this->addRow($size, $color, (string) $data['price'], (string) $data['stock']);
                }
            }
        }
        $this->reset('sizes', 'colors', 'price', 'stock');
    }

    public function updatedPhoto(): void
    {
        if ($this->photo === null) {
            return;
        }

        $this->validate(['photo' => PhotoStorage::RULES], attributes: ['photo' => __('photo')]);

        if (count($this->kept) + count($this->added) >= ProductService::MAX_PHOTOS) {
            $this->addError('photo', __(':count photos au plus.', ['count' => ProductService::MAX_PHOTOS]));
        } else {
            $this->added[] = $this->photo;
        }
        $this->photo = null;
    }

    public function removePhoto(string $list, int $index): void
    {
        abort_unless(in_array($list, ['kept', 'added'], true), 404);
        unset($this->{$list}[$index]);
        $this->{$list} = array_values($this->{$list});
    }

    public function deleteVideo(string $id, ProductVideoService $videos): void
    {
        $videos->delete(Auth::user(), ProductVideo::where('product_id', $this->productId)->findOrFail($id));
        session()->flash('status', __('Vidéo supprimée.'));
    }

    public function save(ProductService $products, bool $thenVideo = false): void
    {
        $this->resetErrorBag();
        $current = $this->productId ? Product::with('variants')->findOrFail($this->productId) : null;

        try {
            $product = $products->save(Auth::user(), $current, $this->only(['name', 'kind', 'description', 'visible', 'rows']), $this->kept, $this->added);
        } catch (ValidationException $e) {
            // Une vente pendant la saisie : le président a vu le nouveau stock, son prochain envoi compte.
            foreach ($this->rows as $index => $row) {
                if (isset($e->errors()["rows.$index.stock_seen"]) && $variant = $current?->variants->find($row['id'])) {
                    $this->rows[$index]['stock_seen'] = (string) $variant->stock;
                }
            }

            throw $e;
        }
        session()->flash('status', __('Produit enregistré.'));
        $this->redirectRoute($thenVideo ? 'shop.edit' : 'shop.show', $product);
    }

    public function render(): View
    {
        $this->authorize('manage-shop');
        $product = $this->productId ? Product::findOrFail($this->productId) : null;

        return view('shop.product-form', ['product' => $product, 'urls' => array_intersect_key($product->photo_urls ?? [], array_flip($this->kept))])
            ->title($product ? __('Modifier un produit') : __('Nouveau produit'));
    }
}
