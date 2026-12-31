<?php

namespace Tests\Feature\Shop;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Livewire\Identity\LoginCode;
use App\Livewire\Identity\Register;
use App\Livewire\Shop\Cart;
use App\Livewire\Shop\Orders;
use App\Livewire\Shop\OrderShow;
use App\Livewire\Shop\ProductShow;
use App\Models\Club;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\SecurityCodeNotification;
use App\Services\Payments\PaymentReport;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use App\Services\Shop\OrderService;
use App\Services\Shop\ProductService;
use App\Services\Shop\ShoppingCart;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Panier sans compte, commande avec un compte client (BOU-02) et paiement (BOU-03). */
class OrderTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private User $buyer;

    private Product $product;

    private ProductVariant $small;

    private ProductVariant $large;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->president = User::factory()->role(Role::President)->create();
        $this->buyer = User::factory()->role(Role::Buyer)->create();
        $this->product = app(ProductService::class)->save($this->president, null, ['name' => 'Judogi', 'kind' => 'judogi', 'visible' => true, 'rows' => [
            ['size' => '160', 'color' => 'Blanc', 'price' => 25000, 'available' => true], ['size' => '170', 'color' => 'Blanc', 'price' => 27000, 'available' => true],
        ]]);
        [$this->small, $this->large] = $this->product->variants->all();
    }

    private function order(User $user, int $quantity = 2, string $clubId = ''): Order
    {
        app(ShoppingCart::class)->add($this->small->id, $quantity);
        Livewire::actingAs($user)->test(Cart::class)->set('club_id', $clubId)->call('order', 25000 * $quantity)->assertHasNoErrors();

        return Order::latest('id')->first();
    }

    public function test_a_visitor_fills_the_cart_then_registers_as_a_customer_to_order(): void
    {
        Notification::fake();
        Livewire::test(ProductShow::class, ['product' => $this->product->id])->call('add')->assertHasErrors('variant')
            ->set('variant', $this->small->id)->set('quantity', '0')->call('add')->assertHasErrors('quantity')
            ->set('quantity', '2')->call('add')->assertHasNoErrors()->assertSee('Ajouté au panier.')
            ->set('variant', $this->large->id)->call('add');
        $this->assertSame([$this->small->id => 2, $this->large->id => 1], app(ShoppingCart::class)->items());

        $this->get('/boutique/panier')->assertOk()->assertSee('Se connecter pour commander')->assertSee('Créer un compte client')->assertDontSee('Pour qui ?');
        Livewire::test(Cart::class)->call('order', 77000)->assertStatus(401);
        $this->assertSame(0, Order::count());
        Livewire::test(Cart::class)->call('identify', 'register')->assertRedirect('/inscription');

        Livewire::test(Register::class)->set(['last_name' => 'Client', 'first_name' => 'Clara', 'email' => 'clara@example.test', 'password' => 'Tatami-Rouge-2027!', 'consent' => true])
            ->call('submit')->assertHasNoErrors()->assertRedirect('/connexion/code');
        $user = User::firstWhere('email', 'clara@example.test');
        $this->assertSame([Role::Buyer], $user->roles());
        Livewire::test(LoginCode::class)->set('code', Notification::sent($user, SecurityCodeNotification::class)->first()->code)->call('submit')->assertRedirect(route('shop.cart'));

        Livewire::test(Cart::class)->set('note', 'Livraison à Douala')->call('order', 77000)->assertHasNoErrors();
        $order = Order::sole();
        $this->assertSame([$user->id, null, 77000, OrderStatus::Unpaid, 'CMD-'.today()->year.'-00001'], [$order->user_id, $order->club_id, $order->amount, $order->status, $order->number]);
        $this->assertSame(['160 · Blanc', '170 · Blanc'], $order->lines->pluck('variant')->all());
        $this->assertSame([], app(ShoppingCart::class)->items());

        // Le catalogue change ensuite : la commande garde son prix.
        $this->small->forceFill(['price' => 1])->save();
        $this->actingAs($user)->get("/commandes/{$order->id}")->assertOk()->assertSee('Livraison à Douala')->assertSee(number_format(77000, 0, ',', ' ').' FCFA');
    }

    public function test_a_changed_price_or_a_withdrawn_item_stops_the_order(): void
    {
        $cart = app(ShoppingCart::class);
        $cart->add($this->small->id, 1);
        $cart->add($this->large->id, 500);
        $this->assertSame(ShoppingCart::MAX_QUANTITY, $cart->items()[$this->large->id]);
        $cart->set($this->large->id, 1);
        $page = Livewire::actingAs($this->buyer)->test(Cart::class);

        $this->small->forceFill(['price' => 26000])->save();
        $page->call('order', 52000)->assertHasErrors('cart');
        $this->large->forceFill(['available' => false])->save();
        $page->call('order', 53000)->assertHasErrors('cart');
        $this->assertSame([$this->small->id => 1], $cart->items());
        $page->call('change', $this->small->id, 0)->call('order', 0)->assertHasErrors('cart');
        $this->assertSame(0, Order::count());
    }

    public function test_a_club_manager_orders_for_the_club_and_nobody_else_sees_it(): void
    {
        [$club, $other] = Club::factory()->count(2)->create()->all();
        $manager = User::factory()->role(Role::ClubManager, $club->id)->create();
        $colleague = User::factory()->role(Role::ClubManager, $club->id)->create();
        $order = $this->order($manager, 10, $club->id);
        $this->assertSame([$club->id, 250000], [$order->club_id, $order->amount]);

        app(ShoppingCart::class)->add($this->small->id, 1);
        Livewire::test(Cart::class)->set('club_id', $other->id)->call('order', 25000)->assertForbidden();
        Livewire::actingAs($this->buyer)->test(Cart::class)->set('club_id', $club->id)->call('order', 25000)->assertForbidden();
        $staff = User::factory()->role(Role::TechnicalStaff)->create();
        Livewire::actingAs($staff)->test(Cart::class)->assertSee('sans pouvoir acheter')->call('order', 25000)->assertForbidden();
        $this->actingAs($staff)->get('/commandes')->assertForbidden();

        $this->actingAs($colleague)->get("/commandes/{$order->id}")->assertOk()->assertSee('Numéro à débiter');
        $this->actingAs($this->buyer)->get("/commandes/{$order->id}")->assertNotFound();
        // L'agent suit la commande, sans la payer ni l'annuler à la place du club.
        $agent = User::factory()->role(Role::FederationAgent)->create();
        Livewire::actingAs($agent)->test(Orders::class)->assertSee($order->number)->assertSee($club->name);
        Livewire::test(OrderShow::class, ['order' => $order->id])->assertDontSee('Numéro à débiter')->call('cancel')->assertForbidden();
    }

    public function test_only_the_signed_answer_marks_the_order_as_paid(): void
    {
        $order = $this->order($this->buyer);
        $page = Livewire::test(OrderShow::class, ['order' => $order->id])->set('phone', '670123456')->call('pay')->assertHasNoErrors()->assertSee('En attente de la réponse');
        $this->assertSame(OrderStatus::Unpaid, $order->refresh()->status);
        $page->call('cancel')->assertHasErrors('payment');
        $payment = $order->payment;
        $answer = fn () => app(PaymentService::class)->handleCallback((new SimulatedGateway)->callback($payment, true));

        $answer();
        $answer();
        $this->assertSame([OrderStatus::Paid, 1, 1], [$order->refresh()->status, $this->buyer->notifications()->count(), $this->president->notifications()->count()]);
        $page->call('$refresh')->assertSee('Reçu de paiement')->call('cancel')->assertHasErrors('payment');
        $this->get($payment->refresh()->receipt_url)->assertOk()->assertSee('Commande '.$order->number);
        $this->assertSame(1, app(PaymentReport::class)->search($this->president, term: $order->number)->count());
        $this->actingAs($this->president)->get('/paiements')->assertOk()->assertSee($order->number);
    }

    public function test_an_unpaid_order_is_cancelled_and_a_late_payment_reopens_it(): void
    {
        $order = $this->order($this->buyer);
        $page = Livewire::test(OrderShow::class, ['order' => $order->id])->set('phone', '670123456')->call('pay');
        $this->travel(20)->minutes();
        $page->call('cancel')->assertHasNoErrors();
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $page->call('pay')->assertHasErrors();

        app(PaymentService::class)->handleCallback((new SimulatedGateway)->callback($order->payment, true));
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    public function test_the_president_moves_a_paid_order_step_by_step_and_the_club_is_told(): void
    {
        $club = Club::factory()->create();
        $manager = User::factory()->role(Role::ClubManager, $club->id)->create();
        $colleague = User::factory()->role(Role::ClubManager, $club->id)->create();
        $order = $this->order($manager, 1, $club->id);
        $page = fn (User $user) => Livewire::actingAs($user)->test(OrderShow::class, ['order' => $order->id]);
        $page($this->president)->assertDontSee('Traiter la commande')->call('move', 'preparing')->assertHasErrors('status');
        app(OrderService::class)->markAsPaid($order);

        $page($manager)->assertSee('Suivi')->assertDontSee('Traiter la commande')->call('move', 'preparing')->assertForbidden();
        $agent = User::factory()->role(Role::FederationAgent)->create();
        $page($agent)->assertDontSee('Traiter la commande')->call('move', 'preparing')->assertForbidden();

        $page($this->president)->call('move', 'delivered')->assertHasErrors('status')
            ->call('move', 'preparing')->assertHasNoErrors()->call('move', 'preparing')->assertHasErrors('status')
            ->set('message', 'À retirer au siège samedi.')->call('move', 'ready')->assertHasNoErrors()->assertSet('message', '')
            ->call('move', 'preparing')->call('move', 'ready')->call('move', 'delivered')->assertHasNoErrors();
        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
        $this->assertSame(['preparing', 'ready', 'preparing', 'ready', 'delivered'], $order->steps->map(fn ($step) => $step->status->value)->all());
        // Payée, puis cinq changements, pour chacun des deux responsables.
        $this->assertSame([6, 6], [$manager->notifications()->count(), $colleague->notifications()->count()]);
        $this->assertTrue($manager->notifications->contains(fn ($alert) => $alert->data['title'] === 'Commande prête' && str_contains($alert->data['body'], 'au siège samedi')));
        $page($colleague)->assertSee('À retirer au siège samedi.')->assertSee('Livrée');
    }

    public function test_the_federation_finds_the_orders_by_status_and_buyer(): void
    {
        $paid = $this->order($this->buyer);
        app(OrderService::class)->markAsPaid($paid);
        $unpaid = $this->order(User::factory()->role(Role::Athlete)->create(['last_name' => 'Zambo', 'first_name' => 'Luc']));

        Livewire::actingAs($this->president)->test(Orders::class)->assertSee([$paid->number, $unpaid->number])
            ->call('filter', 'paid')->assertSee($paid->number)->assertDontSee($unpaid->number)
            ->call('filter', '')->set('search', 'luc zambo')->assertSee($unpaid->number)->assertDontSee($paid->number);
        Livewire::actingAs($this->buyer)->test(Orders::class)->assertSee($paid->number)->assertDontSee($unpaid->number)->assertDontSee('Rechercher une commande');
    }
}
