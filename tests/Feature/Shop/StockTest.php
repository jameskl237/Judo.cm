<?php

namespace Tests\Feature\Shop;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Livewire\Shop\Cart;
use App\Livewire\Shop\OrderShow;
use App\Livewire\Shop\ProductForm;
use App\Livewire\Shop\ProductShow;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use App\Services\Shop\OrderService;
use App\Services\Shop\ProductService;
use App\Services\Shop\ShoppingCart;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Stock par taille et couleur, et alerte de rupture (BOU-07). */
class StockTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private User $buyer;

    private Product $product;

    private ProductVariant $counted;

    private ProductVariant $free;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->president = User::factory()->role(Role::President)->create();
        $this->buyer = User::factory()->role(Role::Buyer)->create();
        $this->product = app(ProductService::class)->save($this->president, null, ['name' => 'Judogi', 'kind' => 'judogi', 'visible' => true, 'rows' => [
            ['size' => '160', 'color' => '', 'price' => 25000, 'available' => true, 'stock' => '3'], ['size' => '170', 'color' => '', 'price' => 27000, 'available' => true, 'stock' => ''],
        ]]);
        [$this->counted, $this->free] = $this->product->variants->all();
    }

    private function order(int $quantity): Order
    {
        app(ShoppingCart::class)->add($this->counted->id, $quantity);
        app(ShoppingCart::class)->add($this->free->id, 10);

        return app(OrderService::class)->place($this->buyer, app(ShoppingCart::class), ['total' => 25000 * $quantity + 270000]);
    }

    /** @return list<string> */
    private function alerts(): array
    {
        return $this->president->notifications()->get()->pluck('data.title')->all();
    }

    public function test_a_paid_order_lowers_the_stock_once_and_the_president_is_told_when_it_runs_out(): void
    {
        $first = $this->order(2);
        $this->assertSame(3, $this->counted->refresh()->stock);
        Livewire::actingAs($this->buyer)->test(OrderShow::class, ['order' => $first->id])->set('phone', '670123456')->call('pay')->assertHasNoErrors();
        $callback = fn () => app(PaymentService::class)->handleCallback((new SimulatedGateway)->callback($first->refresh()->payment, true));
        $callback();
        $callback();
        $this->assertSame([1, null], [$this->counted->refresh()->stock, $this->free->refresh()->stock]);
        $this->assertNotContains('Article épuisé', $this->alerts());

        app(OrderService::class)->markAsPaid($this->order(1));
        $this->assertSame(0, $this->counted->refresh()->stock);
        $this->assertContains('Article épuisé', $this->alerts());
        $this->assertNotContains('Stock insuffisant pour une commande payée', $this->alerts());

        Livewire::actingAs($this->buyer)->test(ProductShow::class, ['product' => $this->product->id])->assertSee('Épuisé')->set('variant', $this->counted->id)->set('quantity', '1')->call('add')->assertHasErrors('variant');
        $this->actingAs($this->president)->get('/boutique')->assertSee('Modèles épuisés : 1');
    }

    public function test_nobody_orders_or_pays_more_than_what_is_left(): void
    {
        Livewire::actingAs($this->buyer)->test(ProductShow::class, ['product' => $this->product->id])->assertSee('Il en reste 3')
            ->set('variant', $this->counted->id)->set('quantity', '4')->call('add')->assertHasErrors('variant')
            ->set('quantity', '3')->call('add')->assertHasNoErrors()->set('quantity', '1')->call('add')->assertHasErrors('variant');
        $this->assertSame([$this->counted->id => 3], app(ShoppingCart::class)->items());

        $this->counted->forceFill(['stock' => 2])->save();
        Livewire::test(Cart::class)->assertSee('Il en reste 2')->call('order', 75000)->assertHasErrors('cart')
            ->call('change', $this->counted->id, 2)->call('order', 50000)->assertHasNoErrors();
        $order = Order::sole();

        // Un autre acheteur a payé avant.
        $this->counted->forceFill(['stock' => 1])->save();
        $page = Livewire::test(OrderShow::class, ['order' => $order->id])->set('phone', '670123456')->call('pay')->assertHasErrors('payment')->assertSee('il en reste 1');
        $this->assertNull($order->payment);
        $this->counted->forceFill(['stock' => 2])->save();
        $page->call('pay')->assertHasNoErrors();

        // L'argent est déjà parti : la commande est payée, et le président sait ce qui manque.
        $this->counted->forceFill(['stock' => 1])->save();
        app(PaymentService::class)->handleCallback((new SimulatedGateway)->callback($order->refresh()->payment, true));
        $this->assertSame([OrderStatus::Paid, 0], [$order->refresh()->status, $this->counted->refresh()->stock]);
        $alert = $this->president->notifications()->get()->firstWhere('data.title', 'Stock insuffisant pour une commande payée');
        $this->assertStringContainsString('Judogi · 160 : 1', $alert->data['body']);
    }

    public function test_a_sale_during_an_edit_is_not_lost(): void
    {
        $edit = fn () => Livewire::actingAs($this->president)->test(ProductForm::class, ['product' => $this->product->fresh()])->assertSet('rows.0.stock', '3');
        [$price, $restock] = [$edit(), $edit()];
        $this->counted->forceFill(['stock' => 2])->save();

        $price->set('rows.0.price', '26000')->call('save')->assertHasNoErrors();
        $this->assertSame([26000, 2], [$this->counted->refresh()->price, $this->counted->stock]);

        $restock->set('rows.0.stock', '-1')->call('save')->assertHasErrors('rows.0.stock')
            ->set('rows.0.stock', '13')->call('save')->assertHasErrors('rows.0.stock_seen')->assertSee('il est maintenant de 2');
        $this->assertSame(2, $this->counted->refresh()->stock);
        $restock->set('rows.0.stock', '12')->call('save')->assertHasNoErrors();
        $this->assertSame(12, $this->counted->refresh()->stock);
        Livewire::test(ProductForm::class, ['product' => $this->product->fresh()])->set('rows.0.stock', '')->call('save')->assertHasNoErrors();
        $this->assertNull($this->counted->refresh()->stock);
    }
}
