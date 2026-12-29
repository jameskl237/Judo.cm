<?php

namespace Tests\Feature\Identity;

use App\Enums\Language;
use App\Enums\Role;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Français, anglais et japonais, au choix sur chaque page (NF-11). */
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_a_visitor_changes_the_language_and_returns_to_the_same_page(): void
    {
        $this->get('/calendrier?q=yaounde')->assertOk()->assertSee('<html lang="fr"', false)->assertSee('Calendrier')
            ->assertSee('value="/calendrier?q=yaounde"', false)->assertSee('日本語')->assertSee('English');

        $this->post('/langue', ['language' => 'ja', 'back' => '/calendrier?q=yaounde'])
            ->assertRedirect(url('/calendrier?q=yaounde'))->assertCookie(Language::COOKIE, 'ja');

        $this->withCookie(Language::COOKIE, 'ja')->get('/calendrier')->assertSee('<html lang="ja"', false)->assertSee('カレンダー');
        $this->withCookie(Language::COOKIE, 'en')->get('/calendrier')->assertSee('<html lang="en"', false)->assertSee('Calendar');
        // Un cookie inconnu ne casse rien.
        $this->withCookie(Language::COOKIE, 'xx')->get('/calendrier')->assertOk()->assertSee('<html lang="fr"', false);
    }

    public function test_the_choice_follows_the_account_and_the_device_wins(): void
    {
        $user = User::factory()->role(Role::FederationAgent)->create();

        $this->actingAs($user)->post('/langue', ['language' => 'en', 'back' => '/menu'])->assertRedirect(url('/menu'));
        $this->assertSame('en', $user->refresh()->locale);
        $this->assertSame('en', $user->preferredLocale());

        // Un autre appareil, sans cookie, prend la langue du compte.
        $this->actingAs($user)->get('/menu')->assertSee('<html lang="en"', false);
        $this->actingAs($user)->withCookie(Language::COOKIE, 'ja')->get('/menu')->assertSee('<html lang="ja"', false);
    }

    #[DataProvider('foreignAddresses')]
    public function test_the_return_address_stays_on_this_site(string $back): void
    {
        $this->post('/langue', ['language' => 'en', 'back' => $back])->assertRedirect(url('/'));
    }

    /** @return array<string, array{string}> */
    public static function foreignAddresses(): array
    {
        return ['complète' => ['https://exemple.test/'], 'sans protocole' => ['//exemple.test'], 'barre inversée' => ['/\\exemple.test'], 'script' => ['javascript:alert(1)']];
    }

    public function test_an_unknown_language_is_refused(): void
    {
        $this->from('/calendrier')->post('/langue', ['language' => 'de'])->assertSessionHasErrors('language')->assertCookieMissing(Language::COOKIE);
    }

    public function test_a_notification_is_read_in_the_language_of_its_reader(): void
    {
        $user = User::factory()->create();
        app()->setLocale('ja');
        $user->notify(new InAppNotification(Phrase::of('Vous êtes désigné'), Phrase::of(':event · :date · :role', [
            'event' => 'Open de Douala', 'date' => [now()->setDate(2027, 3, 14), now()->setDate(2027, 3, 15)], 'role' => Phrase::label(Role::Referee),
        ]), 'calendar', '/mes-designations'));
        app()->setLocale('fr');

        // Le texte gardé reste en français, pour l'application mobile.
        $this->assertSame('Vous êtes désigné', $user->notifications()->sole()->data['title']);
        $this->actingAs($user);
        $this->get('/notifications')->assertSee('Open de Douala · 14–15 mars 2027 · Arbitre');
        $this->withCookie(Language::COOKIE, 'en')->get('/notifications')->assertSee('You have been appointed')->assertSee('Open de Douala · 14–15 March 2027 · Referee');
        $this->withCookie(Language::COOKIE, 'ja')->get('/notifications')->assertSee('指名されました')->assertSee('Open de Douala · 2027年3月14日～15日 · 審判');
    }

    public function test_errors_are_translated(): void
    {
        $this->assertSame('The name field is required.', __('validation.required', ['attribute' => 'name'], 'en'));
        foreach (['en', 'ja'] as $language) {
            $this->assertSame($this->names(require lang_path('fr/validation.php')), $this->names(require lang_path("$language/validation.php")), $language);
            $this->withCookie(Language::COOKIE, $language)->get('/page-absente')->assertNotFound()->assertDontSee('introuvable');
        }
    }

    /** Un texte ajouté sans sa traduction fait échouer ce test : l'écrire dans lang/en.json et lang/ja.json. */
    public function test_every_text_is_translated(): void
    {
        $texts = [];
        foreach (Finder::create()->files()->in([app_path(), resource_path('views'), base_path('routes')])->name('*.php') as $file) {
            $code = str_ends_with($file->getFilename(), '.blade.php') ? Blade::compileString($file->getContents()) : $file->getContents();
            preg_match_all('/(?:(?<![\w>:$])__|Phrase::of|#\[Title)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")\s*[,)]/u', $code, $found, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
            foreach ($found as $match) {
                $texts[stripslashes($match[1] ?? $match[2])] = $file->getRelativePathname();
            }
        }
        $this->assertGreaterThan(1000, count($texts));

        foreach (['en', 'ja'] as $language) {
            $translations = json_decode(file_get_contents(lang_path("$language.json")), true, flags: JSON_THROW_ON_ERROR);
            $missing = array_diff_key($texts, $translations);
            $this->assertSame([], $missing, "Textes sans traduction ($language)");
            $this->assertNotContains('', $translations);
        }
    }

    /** @param array<string, mixed> $lines @return list<string> */
    private function names(array $lines): array
    {
        $names = array_keys(collect($lines)->except('attributes')->dot()->all() + array_flip(array_map(fn (string $name): string => "attributes $name", array_keys($lines['attributes']))));
        sort($names);

        return $names;
    }
}
