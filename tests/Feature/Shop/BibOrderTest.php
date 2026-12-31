<?php

namespace Tests\Feature\Shop;

use App\Enums\EntryStatus;
use App\Enums\LicenceFunction;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Livewire\Shop\BibOrder;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Events\EventService;
use App\Services\Shop\ProductService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Dossards commandés par le club au nom de ses athlètes engagés (BOU-06). */
class BibOrderTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;

    private User $manager;

    private User $president;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->club = Club::factory()->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->president = User::factory()->role(Role::President)->create();
        $events = app(EventService::class);
        $this->event = $events->create($this->president, [
            'type' => 'competition', 'title' => 'Open', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé', 'starts_on' => '2027-03-14', 'ends_on' => '2027-03-14',
            'entry_deadline' => '2027-02-28', 'entry_fee' => null, 'categories' => [WeightCategory::firstWhere(['sex' => 'M', 'limit_kg' => 73])->id],
        ]);
        $events->publish($this->president, $this->event);
    }

    private function entry(string $name, EntryStatus $status = EntryStatus::Validated, ?Club $club = null): Entry
    {
        $club ??= $this->club;
        $entry = (new Entry)->forceFill([
            'event_id' => $this->event->id, 'club_id' => $club->id, 'function' => LicenceFunction::Athlete, 'status' => $status, 'event_category_id' => $this->event->categories()->first()->id,
            'athlete_id' => Athlete::factory()->create(['club_id' => $club->id, 'last_name' => $name])->id, 'video_consented_at' => now(),
        ]);
        $entry->save();

        return $entry;
    }

    public function test_the_club_orders_one_bib_of_each_model_for_each_chosen_athlete(): void
    {
        $ngo = $this->entry('Ngo');
        $abena = $this->entry('Abena', EntryStatus::Pending);
        $this->entry('Impaye', EntryStatus::Unpaid);
        $this->entry('Voisin', club: Club::factory()->create());
        $page = Livewire::actingAs($this->manager)->test(BibOrder::class, ['event' => $this->event->id])->assertSee('ne vend pas de dossard');

        $row = fn (string $color, int $price): array => ['size' => '', 'color' => $color, 'price' => $price, 'available' => true];
        $products = app(ProductService::class);
        $products->save($this->president, null, ['name' => 'Judogi', 'kind' => 'judogi', 'visible' => true, 'rows' => [$row('Blanc', 20000)]]);
        [$white, $blue] = $products->save($this->president, null, ['name' => 'Dossard', 'kind' => 'bib', 'visible' => true, 'rows' => [$row('Fond blanc', 3000), $row('Fond bleu', 3500)]])->variants->all();

        $page->call('$refresh')->assertSeeInOrder(['Abena', 'Ngo'])->assertDontSee(['Impaye', 'Voisin', 'Judogi'])
            ->assertSet('chosen', [$abena->id, $ngo->id])->assertSet("printed.{$ngo->id}", 'NGO')
            ->call('order', 0)->assertHasErrors('models')
            ->set('models', [$white->id, $blue->id])->set("printed.{$ngo->id}", ' ')->call('order', 13000)->assertHasErrors("printed.{$ngo->id}")
            ->set("printed.{$ngo->id}", 'NGO B.')->call('order', 6500)->assertHasErrors('cart')->call('order', 13000)->assertHasNoErrors();
        $order = Order::sole();
        $page->assertRedirect(route('orders.show', $order));
        $this->assertSame([$this->club->id, 13000, OrderStatus::Unpaid], [$order->club_id, $order->amount, $order->status]);
        $this->assertSame(['ABENA Fond blanc', 'ABENA Fond bleu', 'NGO B. Fond blanc', 'NGO B. Fond bleu'], $order->lines->map(fn ($line) => "$line->printed $line->variant")->all());
        $this->actingAs($this->president)->get("/commandes/{$order->id}")->assertSee('NGO B.');

        // Déjà commandés : ils ne sont plus cochés d'office, sauf si la commande est annulée.
        Livewire::actingAs($this->manager)->test(BibOrder::class, ['event' => $this->event->id])->assertSet('chosen', [])->assertSee('Déjà commandé');
        $order->forceFill(['status' => OrderStatus::Cancelled])->save();
        Livewire::test(BibOrder::class, ['event' => $this->event->id])->assertCount('chosen', 2)->assertDontSee('Déjà commandé');
    }

    public function test_only_a_club_manager_orders_for_their_own_entries_before_the_end(): void
    {
        $products = app(ProductService::class);
        $bib = $products->save($this->president, null, ['name' => 'Dossard', 'kind' => 'bib', 'visible' => true, 'rows' => [['price' => 3000, 'available' => true]]])->variants[0];
        $other = Club::factory()->create();
        $stranger = $this->entry('Voisin', club: $other);
        $mine = $this->entry('Ngo');

        $this->actingAs($this->president)->get("/evenements/{$this->event->id}/dossards")->assertForbidden();
        $this->actingAs($this->manager)->get("/evenements/{$this->event->id}")->assertSee('Commander les dossards');
        $page = Livewire::test(BibOrder::class, ['event' => $this->event->id])->assertSet('models', [$bib->id]);
        $page->set('chosen', [$mine->id, $stranger->id])->set("printed.{$stranger->id}", 'VOISIN')->call('order', 6000)->assertHasErrors('printed');
        Livewire::test(BibOrder::class, ['event' => $this->event->id])->set('club_id', $other->id)->assertForbidden();

        $this->travelTo('2027-03-15 09:00');
        Livewire::test(BibOrder::class, ['event' => $this->event->id])->call('order', 3000)->assertHasErrors('cart');
        $this->assertSame(0, Order::count());
    }
}
