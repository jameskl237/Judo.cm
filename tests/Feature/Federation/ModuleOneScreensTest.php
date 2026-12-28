<?php

namespace Tests\Feature\Federation;

use App\Livewire\Federation\Announcements;
use App\Livewire\Federation\Clubs;
use App\Livewire\Federation\Dashboard;
use App\Livewire\Federation\Journal;
use App\Livewire\Identity\Notifications;
use App\Livewire\Licences\Licences;
use App\Livewire\Licences\Payments;
use App\Models\Announcement;
use App\Models\Club;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Services\Federation\CsvExport;
use App\Services\Identity\DevMailbox;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** ADM-10, ADM-11, ADM-12 et suivi des paiements, sur les données de COMPTES-DE-TEST.md. */
class ModuleOneScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    private function account(string $login): User
    {
        return User::firstWhere('email', "$login@judo.test");
    }

    public function test_every_test_account_opens_exactly_its_screens(): void
    {
        $screens = ['/clubs', '/athletes', '/licences', '/paiements', '/licences/verifier', '/annonces', '/journal', '/comptes', '/parametres'];
        $allowed = [
            'admin' => $screens, 'president' => $screens, 'agent' => $screens,
            'club-a' => ['/athletes', '/licences', '/paiements', '/licences/verifier'],
            'staff' => ['/licences/verifier'], 'coach' => [], 'arbitre' => [], 'expert' => [], 'athlete' => [], 'client' => [],
        ];
        foreach ($allowed as $login => $urls) {
            $this->actingAs($this->account($login));
            foreach (['/tableau-de-bord', '/menu', '/notifications', '/mon-compte'] as $url) {
                $this->get($url)->assertOk();
            }
            foreach ($screens as $url) {
                $this->get($url)->assertStatus(in_array($url, $urls, true) ? 200 : 403);
            }
        }
    }

    public function test_dashboard_figures_follow_the_account(): void
    {
        $this->actingAs($this->account('agent'));
        Livewire::test(Dashboard::class)->assertViewIs('dashboard.federation')
            ->assertViewHas('activeClubs', 4)
            ->assertViewHas('revenue', 45000)
            ->assertViewHas('byStatus', fn ($s) => $s->all() === ['requested' => 2, 'paid' => 2, 'validated' => 4, 'refused' => 1])
            ->assertViewHas('byRegion', fn ($r) => $r['Littoral'] === 2 && $r['Centre'] === 1 && $r['Sud'] === 0)
            ->assertViewHas('byCategory', fn ($c) => $c->sum() === 3);

        $this->actingAs($this->account('club-b'));
        Livewire::test(Dashboard::class)->assertViewIs('dashboard.club')
            ->assertViewHas('athletes', 2)->assertViewHas('revenue', 10000)->assertSee('Avalider')->assertDontSee('Apayer');

        $this->actingAs($this->account('coach'));
        Livewire::test(Dashboard::class)->assertViewIs('dashboard.personal')->assertSee('Ma carte');
    }

    public function test_payments_are_limited_to_the_club(): void
    {
        $this->actingAs($this->account('agent'));
        Livewire::test(Payments::class)->assertViewHas('totals', fn ($t) => $t['received'] === 45000 && $t['operators']['orange'] === 15000)
            ->call('filter', 'failed')->assertSee('Marc Échec')->assertDontSee('Bella Bravo')
            ->call('export')->assertFileDownloaded();
        $other = Payment::where('operator', 'mtn')->get()->first(fn ($p) => $p->payable->club->name === 'Club A');

        $this->actingAs($this->account('club-b'));
        Livewire::test(Payments::class)->assertViewHas('totals', fn ($t) => $t['received'] === 10000)
            ->assertSee('Bella Bravo')->assertDontSee('Aline')
            ->call('select', $other->id)->assertViewHas('selected', null)
            ->set('search', 'Aline')->assertSee('Aucun paiement ne correspond')
            ->set('search', '')->set('month', '2001-01')->assertSee('Aucun paiement ne correspond');
    }

    public function test_an_announcement_reaches_the_chosen_group_and_counts_each_reading_once(): void
    {
        Queue::fake();
        $this->actingAs($this->account('agent'));
        $region = Club::firstWhere('name', 'Club B')->region_id;
        Livewire::test(Announcements::class)->set('audiences', [])->call('send')->assertHasErrors(['audiences', 'title', 'body'])
            ->set(['audiences' => ['clubs', 'coaches'], 'region_id' => $region, 'title' => 'Stage régional', 'body' => 'Samedi à 9 h.', 'by_email' => true])
            ->assertViewHas('recipients', 1)->call('send')->assertHasNoErrors()->assertSet('title', '');
        Queue::assertCount(1);
        $this->assertSame(1, $this->account('club-b')->unreadNotifications()->where('data->title', 'Stage régional')->count());
        $this->assertSame(0, $this->account('club-a')->notifications()->where('data->title', 'Stage régional')->count());

        $manager = $this->account('club-b');
        $id = $manager->notifications()->where('data->title', 'Stage régional')->value('id');
        $this->actingAs($manager);
        Livewire::test(Notifications::class)->assertSee('Stage régional')->call('open', $id)->call('open', $id)->call('markAllRead')->assertSee('Tout est lu');
        $this->assertSame(1, Announcement::firstWhere('title', 'Stage régional')->read_count);
        Livewire::test(Announcements::class)->assertForbidden();

        $this->actingAs($this->account('club-a'));
        Livewire::test(Notifications::class)->call('open', $id)->assertNotFound();
        $this->assertNotEmpty((new AnnouncementNotification('T', "Un\nDeux"))->toMail($manager)->render());
    }

    public function test_licence_steps_alert_the_right_people(): void
    {
        $this->assertGreaterThan(0, $this->account('agent')->notifications()->where('data->title', 'Licence à valider')->count());
        $refusal = $this->account('club-a')->notifications()->where('data->title', 'Licence refusée')->sole();
        $this->assertStringStartsWith('/licences?licence=', $refusal->data['url']);
        $this->assertSame(0, $this->account('club-b')->notifications()->where('data->title', 'Licence refusée')->count());
        $this->actingAs($this->account('club-a'));
        Livewire::test(Notifications::class)->call('open', $refusal->id)->assertRedirect($refusal->data['url']);
    }

    public function test_the_journal_is_readable_and_filtered(): void
    {
        $this->actingAs($this->account('agent'));
        Livewire::test(Journal::class)->set('type', 'paiement')->assertSee('Paiement reçu')->assertDontSee('Licence validée')
            ->set('type', '')->set('search', 'licence validee')->assertSee('Licence validée')->assertSee('Aline')->assertDontSee('Paiement échoué')
            ->set('search', '')->set('days', '')->call('export')->assertFileDownloaded();
    }

    public function test_licences_and_clubs_filter_and_export(): void
    {
        $this->actingAs($this->account('agent'));
        Livewire::test(Licences::class)->set('region', Club::firstWhere('name', 'Club B')->region_id)
            ->assertSee('Bella Bravo')->assertDontSee('Aline')->assertViewHas('total', 2)
            ->call('export')->assertFileDownloaded();
        Livewire::test(Clubs::class)->call('export')->assertFileDownloaded();
    }

    public function test_exported_text_never_becomes_a_formula(): void
    {
        ob_start();
        CsvExport::download('t', ['Nom'], [['=1+1', -5]])->sendContent();
        $this->assertStringContainsString("'=1+1;-5", ob_get_clean());
    }

    public function test_codes_are_only_shown_on_a_development_machine(): void
    {
        DevMailbox::putCode('x', '123456');
        $this->assertNull(DevMailbox::code('x'));
        $this->app->detectEnvironment(fn () => 'local');
        DevMailbox::putCode('x', '123456');
        $this->assertSame('123456', DevMailbox::code('x'));
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertNull(DevMailbox::code('x'));
    }
}
