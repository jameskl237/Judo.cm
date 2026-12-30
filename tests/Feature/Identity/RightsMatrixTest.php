<?php

namespace Tests\Feature\Identity;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\LicenceStatus;
use App\Enums\ReferenceList;
use App\Enums\Role;
use App\Enums\TransferStatus;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Contest;
use App\Models\ContestVideo;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Licence;
use App\Models\Season;
use App\Models\Transfer;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Athletes\AthleteService;
use App\Services\Athletes\TransferService;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Competition\RefereeService;
use App\Services\Competition\ScheduleService;
use App\Services\Events\AccreditationService;
use App\Services\Events\CategoryChangeService;
use App\Services\Events\DesignationService;
use App\Services\Events\EntryFeeService;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Events\WeighInService;
use App\Services\Federation\AnnouncementService;
use App\Services\Federation\ClubService;
use App\Services\Federation\LicenceService;
use App\Services\Federation\SettingsService;
use App\Services\Identity\AccountService;
use App\Services\Media\ContestVideoService;
use App\Services\Media\VideoStreamService;
use App\Services\Media\VideoUploadService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Qui modifie quoi : cahier des charges, chapitres 02 à 04, et conception, chapitre 10. */
class RightsMatrixTest extends TestCase
{
    use RefreshDatabase;

    private const FEDERATION = ['administrator', 'president', 'federation_agent'];

    private const WITH_CLUB = [...self::FEDERATION, 'club_manager'];

    private Club $club;

    private Club $otherClub;

    /** @var array<string, User> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        [$this->club, $this->otherClub] = [Club::factory()->create(), Club::factory()->create()];

        foreach (Role::cases() as $role) {
            $clubId = in_array($role, [Role::ClubManager, Role::Coach], true) ? $this->club->id : null;
            $this->users[$role->value] = User::factory()->role($role, $clubId)->create();
        }
    }

    public function test_each_change_is_open_only_to_the_accounts_of_the_specification(): void
    {
        [$settings, $clubs, $accounts, $athletes] = [app(SettingsService::class), app(ClubService::class), app(AccountService::class), app(AthleteService::class)];
        [$transfers, $licences, $announcements] = [app(TransferService::class), app(LicenceService::class), app(AnnouncementService::class)];
        [$events, $entries] = [app(EventService::class), app(EntryService::class)];
        $season = Season::firstOrFail();
        $target = User::factory()->role(Role::Referee)->create();
        $federal = User::factory()->role(Role::President)->create();
        $athlete = Athlete::factory()->create(['club_id' => $this->club->id]);
        $athlete->forceFill(['user_id' => $this->users['athlete']->id])->save();
        $foreign = Athlete::factory()->create(['club_id' => $this->otherClub->id]);
        $licence = $this->licence($athlete, $season);
        $foreignLicence = $this->licence($foreign, $season);
        $transfer = (new Transfer)->forceFill([
            'athlete_id' => $athlete->id, 'from_club_id' => $this->club->id, 'to_club_id' => $this->otherClub->id,
            'status' => TransferStatus::Pending, 'requested_by_club' => true,
        ]);
        $transfer->save();
        $event = $this->event();
        $entry = $this->entry($event, $athlete);
        $foreignEntry = $this->entry($event, $foreign);
        $otherEvent = $this->event();
        $badges = app(AccreditationService::class);
        [$draws, $schedule, $referees, $calls, $desk] = [app(DrawService::class), app(ScheduleService::class), app(RefereeService::class), app(CallService::class), app(DeskService::class)];
        [$changes, $fees] = [app(CategoryChangeService::class), app(EntryFeeService::class)];
        [$designations, $weighIns] = [app(DesignationService::class), app(WeighInService::class)];
        $designated = $this->users['technical_staff']->roleAssignments()->create(['role' => 'technical_staff', 'scope_type' => 'event', 'scope_id' => $event->id]);
        $people = fn (Athlete $a): array => ['video_consent' => true, 'entries' => [['function' => 'athlete', 'athlete_id' => $a->id]]];
        $photo = fn () => UploadedFile::fake()->image('p.jpg');

        // action => [rôles autorisés, appel]
        $changes = [
            'ADM-02 inviter un compte' => [self::FEDERATION, fn ($u) => $accounts->invite($u, [], [])],
            'ADM-02 changer les rôles' => [self::FEDERATION, fn ($u) => $accounts->updateRoles($u, $target, ['coach'])],
            'ADM-02 toucher à un compte fédéral' => [['administrator'], fn ($u) => $accounts->updateRoles($u, $federal, ['coach'])],
            'ADM-02 donner un rôle fédéral' => [['administrator'], fn ($u) => $accounts->updateRoles($u, $target, ['president'])],
            'ADM-03 créer un club' => [self::FEDERATION, fn ($u) => $clubs->create($u, [])],
            'ADM-03 modifier un club' => [self::FEDERATION, fn ($u) => $clubs->update($u, $this->club, [])],
            'ADM-03 désactiver un club' => [self::FEDERATION, fn ($u) => $clubs->setActive($u, $this->club, false)],
            'ADM-04 désactiver un compte' => [self::FEDERATION, fn ($u) => $accounts->disable($u, $target)],
            'ADM-04 réinitialiser un accès' => [self::FEDERATION, fn ($u) => $accounts->resetAccess($u, $target)],
            'ADM-04 lier un compte à une fiche' => [self::FEDERATION, fn ($u) => $athletes->linkAccount($u, $athlete, '')],
            'ADM-05 demander une licence' => [self::WITH_CLUB, fn ($u) => $licences->request($u, ['function' => 'athlete', 'athlete_id' => $athlete->id])],
            'ADM-05 dans un autre club' => [self::FEDERATION, fn ($u) => $licences->request($u, ['function' => 'athlete', 'athlete_id' => $foreign->id])],
            'ADM-06 payer une licence' => [self::WITH_CLUB, fn ($u) => $licences->pay($u, $licence, [])],
            'ADM-06 dans un autre club' => [self::FEDERATION, fn ($u) => $licences->pay($u, $foreignLicence, [])],
            'ADM-07 valider une licence' => [self::FEDERATION, fn ($u) => $licences->approve($u, $licence)],
            'ADM-07 refuser une licence' => [self::FEDERATION, fn ($u) => $licences->refuse($u, $licence, 'x')],
            'ADM-07 présenter de nouveau' => [self::WITH_CLUB, fn ($u) => $licences->resubmit($u, $licence)],
            'ADM-09 dates de la saison' => [['administrator'], fn ($u) => $settings->updateSeason($u, $season, [])],
            'ADM-09 tarifs' => [['administrator'], fn ($u) => $settings->updateFees($u, $season, [])],
            'ADM-09 saison suivante' => [['administrator'], fn ($u) => $settings->prepareNextSeason($u)],
            'ADM-09 listes' => [['administrator'], fn ($u) => $settings->saveEntries($u, ReferenceList::Regions, [])],
            'ADM-11 envoyer une annonce' => [self::FEDERATION, fn ($u) => $announcements->send($u, [])],
            'ATH-01 créer un athlète' => [self::WITH_CLUB, fn ($u) => $athletes->create($u, $this->club, [])],
            'ATH-01 modifier un athlète' => [self::WITH_CLUB, fn ($u) => $athletes->update($u, $athlete, [])],
            'ATH-01 dans un autre club' => [self::FEDERATION, fn ($u) => $athletes->update($u, $foreign, [])],
            'ATH-02 demander un transfert' => [self::WITH_CLUB, fn ($u) => $transfers->request($u, $athlete, null)],
            'ATH-02 dans un autre club' => [self::FEDERATION, fn ($u) => $transfers->request($u, $foreign, null)],
            'ATH-02 valider un transfert' => [self::FEDERATION, fn ($u) => $transfers->approve($u, $transfer)],
            'ATH-02 refuser un transfert' => [self::FEDERATION, fn ($u) => $transfers->refuse($u, $transfer, 'x')],
            'EVT-01 créer un événement' => [self::FEDERATION, fn ($u) => $events->create($u, [])],
            'EVT-01 modifier un événement' => [self::FEDERATION, fn ($u) => $events->update($u, $event, [])],
            'EVT-01 publier un événement' => [self::FEDERATION, fn ($u) => $events->publish($u, $event)],
            'EVT-01 annuler un événement' => [self::FEDERATION, fn ($u) => $events->cancel($u, $event, 'x')],
            'EVT-03 engager un athlète' => [self::WITH_CLUB, fn ($u) => $entries->enter($u, $event, $people($athlete))],
            'EVT-03 dans un autre club' => [self::FEDERATION, fn ($u) => $entries->enter($u, $event, $people($foreign))],
            'EVT-05 désengager un athlète' => [self::WITH_CLUB, fn ($u) => $entries->withdraw($u, $entry)],
            'EVT-05 dans un autre club' => [self::FEDERATION, fn ($u) => $entries->withdraw($u, $foreignEntry)],
            'EVT-07 payer les engagements' => [self::WITH_CLUB, fn ($u) => $fees->pay($u, $event, $this->club->id, [])],
            'EVT-07 dans un autre club' => [self::FEDERATION, fn ($u) => $fees->pay($u, $event, $this->otherClub->id, [])],
            'EVT-08 valider un engagement' => [self::FEDERATION, fn ($u) => $entries->approve($u, $event, [$entry->id])],
            'EVT-08 refuser un engagement' => [self::FEDERATION, fn ($u) => $entries->refuse($u, $entry, 'x')],
            'EVT-08 publier la liste' => [self::FEDERATION, fn ($u) => $entries->publishList($u, $event)],
            'EVT-09 désigner' => [['administrator', 'president'], fn ($u) => $designations->designate($u, $event, [])],
            'EVT-09 retirer une désignation' => [['administrator', 'president'], fn ($u) => $designations->remove($u, $event, $designated->id)],
            'EVT-11 imprimer les badges' => [self::FEDERATION, fn ($u) => $badges->print($u, $event, [])],
            'EVT-11 demander les photos' => [self::FEDERATION, fn ($u) => $badges->remind($u, $event)],
            'Surclassement : accepter et fixer les frais' => [['administrator', 'president'], fn ($u) => $changes->configure($u, $event, [])],
            'Surclassement : payer les frais' => [self::WITH_CLUB, fn ($u) => $changes->pay($u, $this->weighIn($entry), [])],
            'Surclassement : payer pour un autre club' => [self::FEDERATION, fn ($u) => $changes->pay($u, $this->weighIn($foreignEntry), [])],
            'EVT-10 peser, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $weighIns->record($u, $entry, [])],
            'EVT-10 peser dans un autre événement' => [self::FEDERATION, fn ($u) => $weighIns->record($u, $this->entry($otherEvent, $athlete), [])],
            'CMP-01 régler les critères de tirage' => [self::FEDERATION, fn ($u) => $draws->configure($u, $event, [])],
            'CMP-04 effectuer un tirage' => [self::FEDERATION, fn ($u) => $draws->generate($u, $event, 'x')],
            'CMP-04 tirer les catégories restantes' => [self::FEDERATION, fn ($u) => $draws->generateMissing($u, $event)],
            'CMP-04 publier un tirage' => [self::FEDERATION, fn ($u) => $draws->publish($u, $this->draw($event))],
            'CMP-04 retirer un tirage publié' => [self::FEDERATION, fn ($u) => $draws->withdraw($u, $this->draw($event), 'x')],
            'CMP-06 régler les combats, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $schedule->configure($u, $event, [])],
            'CMP-06 dans un autre événement' => [self::FEDERATION, fn ($u) => $schedule->configure($u, $otherEvent, [])],
            'CMP-07 répartir les combats, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $schedule->plan($u, $event)],
            'CMP-07 dans un autre événement' => [self::FEDERATION, fn ($u) => $schedule->plan($u, $otherEvent)],
            'CMP-07 déplacer un combat, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $schedule->move($u, $this->contest($event), [])],
            'CMP-07 déplacer dans un autre événement' => [self::FEDERATION, fn ($u) => $schedule->move($u, $this->contest($otherEvent), [])],
            'CMP-08 affecter les arbitres, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $referees->complete($u, $event)],
            'CMP-08 dans un autre événement' => [self::FEDERATION, fn ($u) => $referees->complete($u, $otherEvent)],
            'CMP-08 choisir un arbitre, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $referees->assign($u, $this->contest($event), [])],
            'CMP-08 choisir dans un autre événement' => [self::FEDERATION, fn ($u) => $referees->assign($u, $this->contest($otherEvent), [])],
            'CMP-09 appeler un combat, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $calls->call($u, $this->contest($event))],
            'CMP-09 appeler dans un autre événement' => [self::FEDERATION, fn ($u) => $calls->call($u, $this->contest($otherEvent))],
            'CMP-09 annuler un appel, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $calls->cancel($u, $this->contest($event))],
            'CMP-09 annuler dans un autre événement' => [self::FEDERATION, fn ($u) => $calls->cancel($u, $this->contest($otherEvent))],
            'CMP-10 à 13 agir au pupitre, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $desk->act($u, $this->contest($event), [], null)],
            'CMP-10 à 13 dans un autre événement' => [self::FEDERATION, fn ($u) => $desk->act($u, $this->contest($otherEvent), [], null)],
            'CMP-13 confirmer un résultat, staff désigné' => [[...self::FEDERATION, 'technical_staff'], fn ($u) => $desk->confirm($u, $this->contest($event), null)],
            'CMP-13 confirmer dans un autre événement' => [self::FEDERATION, fn ($u) => $desk->confirm($u, $this->contest($otherEvent), null)],
            'VID-01 préparer un direct, staff désigné' => [['administrator', 'technical_staff'], fn ($u) => app(VideoStreamService::class)->open($u, $event, 0)],
            'VID-01 dans un autre événement' => [['administrator'], fn ($u) => app(VideoStreamService::class)->open($u, $otherEvent, 0)],
            'VID-05 découper sans attendre, staff désigné' => [['administrator', 'technical_staff'], fn ($u) => app(ContestVideoService::class)->cutNow($u, $event)],
            'VID-08 ajouter une vidéo, staff désigné' => [['administrator', 'technical_staff'], fn ($u) => app(VideoUploadService::class)->start($u, $this->contest($event), [])],
            'VID-08 dans un autre événement' => [['administrator'], fn ($u) => app(VideoUploadService::class)->start($u, $this->contest($otherEvent), [])],
            'VID-10 retirer une vidéo' => [self::FEDERATION, fn ($u) => app(ContestVideoService::class)->withdraw($u, new ContestVideo, '')],
            'VID-10 voir les vidéos retirées' => [self::FEDERATION, fn ($u) => app(ContestVideoService::class)->withdrawn($u)],
            'Conception 10 changer sa photo' => [[...self::WITH_CLUB, 'athlete'], fn ($u) => $athletes->updatePhoto($u, $athlete, $photo())],
            'Conception 10 photo d’un autre' => [self::FEDERATION, fn ($u) => $athletes->updatePhoto($u, $foreign, $photo())],
        ];

        foreach ($changes as $name => [$expected, $change]) {
            $allowed = [];
            foreach ($this->users as $role => $user) {
                if ($this->isAllowed(fn () => $change($user))) {
                    $allowed[] = $role;
                }
            }
            $this->assertEqualsCanonicalizing($expected, $allowed, $name);
        }
    }

    public function test_each_screen_opens_only_for_its_accounts(): void
    {
        $athlete = Athlete::factory()->create(['club_id' => $this->club->id]);
        $athlete->forceFill(['user_id' => $this->users['athlete']->id])->save();
        $event = $this->event();
        $this->users['technical_staff']->roleAssignments()->create(['role' => 'technical_staff', 'scope_type' => 'event', 'scope_id' => $event->id]);
        $screens = [
            '/evenements' => self::WITH_CLUB, "/evenements/{$event->id}" => self::WITH_CLUB, "/evenements/{$event->id}/engager" => self::WITH_CLUB,
            "/evenements/{$event->id}/designations" => self::FEDERATION, "/evenements/{$event->id}/accreditations" => self::FEDERATION, "/evenements/{$event->id}/pesee" => [...self::FEDERATION, 'technical_staff'],
            "/evenements/{$this->event()->id}/pesee" => self::FEDERATION, '/mes-designations' => ['technical_staff'], '/recherche' => array_keys($this->users),
            "/evenements/{$event->id}/tirages" => self::FEDERATION, "/calendrier/{$event->id}/tirages" => array_keys($this->users),
            "/calendrier/{$event->id}/passage" => array_keys($this->users), "/ecrans/{$event->id}/appel" => array_keys($this->users), "/tableau/{$event->id}/1" => array_keys($this->users),
            "/evenements/{$event->id}/combats" => [...self::FEDERATION, 'technical_staff'], "/evenements/{$this->event()->id}/combats" => self::FEDERATION,
            "/pupitre/{$event->id}/1" => [...self::FEDERATION, 'technical_staff'], "/pupitre/{$this->event()->id}/1" => self::FEDERATION,
            '/evenements/nouveau' => self::FEDERATION, "/evenements/{$event->id}/modifier" => self::FEDERATION,
            '/calendrier' => array_keys($this->users), "/calendrier/{$event->id}" => array_keys($this->users),
            '/comptes' => self::FEDERATION, '/comptes/inviter' => self::FEDERATION, '/clubs' => self::FEDERATION, '/clubs/nouveau' => self::FEDERATION,
            "/clubs/{$this->club->id}/modifier" => self::FEDERATION, '/annonces' => self::FEDERATION, '/journal' => self::FEDERATION, '/parametres' => self::FEDERATION,
            '/athletes' => self::WITH_CLUB, '/athletes/nouveau' => self::WITH_CLUB, "/athletes/{$athlete->id}/modifier" => self::WITH_CLUB,
            "/athletes/{$athlete->id}/transferer" => self::WITH_CLUB, '/athletes/transferts' => self::WITH_CLUB,
            '/licences' => self::WITH_CLUB, '/licences/nouvelle' => self::WITH_CLUB, '/paiements' => self::WITH_CLUB,
            '/licences/verifier' => [...self::WITH_CLUB, 'technical_staff'], '/ma-fiche' => ['athlete'],
            '/tableau-de-bord' => array_keys($this->users), '/mon-compte' => array_keys($this->users),
        ];

        foreach ($screens as $url => $expected) {
            foreach ($this->users as $role => $user) {
                $status = $this->actingAs($user)->get($url)->status();
                $this->assertSame(in_array($role, $expected, true) ? 200 : 403, $status, "$url · $role");
            }
        }
    }

    private function event(): Event
    {
        $event = (new Event)->forceFill([
            'type' => 'competition', 'title' => 'Coupe', 'region_id' => $this->club->region_id, 'city' => 'Douala',
            'starts_on' => today()->addMonth(), 'ends_on' => today()->addMonth(), 'entry_deadline' => today()->addWeek(),
            'status' => EventStatus::Published, 'published_at' => now(),
        ]);
        $event->save();

        return $event;
    }

    private function entry(Event $event, Athlete $athlete): Entry
    {
        $entry = (new Entry)->forceFill([
            'event_id' => $event->id, 'club_id' => $athlete->club_id, 'athlete_id' => $athlete->id,
            'function' => 'athlete', 'status' => EntryStatus::Pending, 'video_consented_at' => now(),
        ]);
        $entry->save();

        return $entry;
    }

    private function draw(Event $event): Draw
    {
        $weight = WeightCategory::firstOrFail();
        $category = (new EventCategory)->forceFill([
            'event_id' => $event->id, 'weight_category_id' => $weight->id, 'age_name' => 'Seniors', 'min_age' => 15, 'sex' => $weight->sex, 'limit_kg' => 73, 'is_over' => false, 'position' => 1,
        ]);
        $category->save();
        $draw = (new Draw)->forceFill([
            'event_id' => $event->id, 'event_category_id' => $category->id, 'format' => 'pool', 'status' => 'published', 'seed' => 'x',
            'settings' => [], 'entrants' => [], 'warnings' => [], 'drawn_by_id' => $this->users['president']->id,
        ]);
        $draw->save();

        return $draw;
    }

    private function contest(Event $event): Contest
    {
        $contest = (new Contest)->forceFill(['draw_id' => $this->draw($event)->id, 'number' => 1, 'phase' => 'pool', 'pool' => 'A', 'round' => 1, 'position' => 1, 'state' => 'pending']);
        $contest->save();

        return $contest;
    }

    private function weighIn(Entry $entry): WeighIn
    {
        $weighIn = (new WeighIn)->forceFill([
            'entry_id' => $entry->id, 'weighed_by_id' => $this->users['technical_staff']->id, 'weight_kg' => 76, 'decision' => 'moved_up', 'fee_amount' => 5000,
        ]);
        $weighIn->save();

        return $weighIn;
    }

    private function licence(Athlete $athlete, Season $season): Licence
    {
        $licence = (new Licence)->forceFill([
            'athlete_id' => $athlete->id, 'club_id' => $athlete->club_id, 'season_id' => $season->id,
            'function' => 'athlete', 'amount' => 5000, 'status' => LicenceStatus::Paid,
        ]);
        $licence->save();

        return $licence;
    }

    /** Une saisie refusée prouve que le droit, lui, était accordé. Tout est annulé après chaque essai. */
    private function isAllowed(callable $change): bool
    {
        DB::beginTransaction();

        try {
            $change();

            return true;
        } catch (ValidationException) {
            return true;
        } catch (AuthorizationException) {
            return false;
        } finally {
            DB::rollBack();
        }
    }
}
