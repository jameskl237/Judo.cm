<?php

namespace Tests\Feature\Academy;

use App\Enums\EntryStatus;
use App\Enums\EventType;
use App\Enums\ExamOutcome;
use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Enums\TrialResult;
use App\Livewire\Academy\CandidateForm;
use App\Livewire\Academy\CandidateShow;
use App\Livewire\Academy\ExamResults;
use App\Livewire\Academy\ExamShow;
use App\Livewire\Academy\ExamVideoShow;
use App\Models\Athlete;
use App\Models\Candidate;
use App\Models\CandidateDocument;
use App\Models\Club;
use App\Models\Diploma;
use App\Models\Entry;
use App\Models\Event;
use App\Models\ExamGrade;
use App\Models\ExamVideo;
use App\Models\Grade;
use App\Models\Licence;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Services\Academy\CandidateFileService;
use App\Services\Academy\CandidateService;
use App\Services\Academy\DiplomaService;
use App\Services\Academy\ExamResultService;
use App\Services\Academy\ExamService;
use App\Services\Events\Badge;
use App\Services\Events\DesignationService;
use App\Services\Events\EntryFeeService;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Passages de DAN : conditions (ACA-04), candidature et dossier (ACA-05). */
class DanExamTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n%fin";

    private User $agent;

    private User $staff;

    private User $manager;

    private User $member;

    private Club $club;

    private Athlete $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo('2027-01-10 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->club = Club::factory()->create(['name' => 'Club A']);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->member = User::factory()->role(Role::Athlete)->create();
        $this->athlete = $this->athlete('Ngo', ['user_id' => $this->member->id]);
    }

    /** @param array<string, mixed> $input */
    private function athlete(string $name, array $input = [], string $grade = '1er kyu', LicenceStatus $licence = LicenceStatus::Validated): Athlete
    {
        $athlete = Athlete::factory()->create(['club_id' => $this->club->id, 'last_name' => $name, 'birth_date' => '2000-06-01', 'grade_id' => $this->grade($grade)->id, ...$input]);
        (new Licence)->forceFill(['athlete_id' => $athlete->id, 'function' => 'athlete', 'club_id' => $athlete->club_id, 'season_id' => Season::sole()->id, 'amount' => 0, 'status' => $licence])->save();

        return $athlete;
    }

    private function grade(string $name): Grade
    {
        return Grade::firstWhere('name', $name);
    }

    private function event(?int $fee = null): Event
    {
        $service = app(EventService::class);

        return $service->publish($this->agent, $service->create($this->agent, [
            'type' => EventType::DanExam->value, 'title' => 'Passage de DAN 2027', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-14', 'entry_deadline' => '2027-02-28', 'entry_fee' => $fee, 'categories' => [],
        ]));
    }

    /** @param array<string, mixed> $input */
    private function open(Event $event, string $grade = '1er dan', array $input = []): ExamGrade
    {
        return app(ExamService::class)->configure($this->staff, $event, $this->grade($grade), ['min_age' => 15, 'min_months' => 12, 'documents' => "Pièce d'identité\nCertificat médical", 'trials' => 'Kata', ...$input]);
    }

    private function apply(Event $event, ?Athlete $athlete = null, ?User $actor = null, string $gradedOn = '2025-01-01'): Candidate
    {
        return app(CandidateService::class)->apply($actor ?? $this->manager, $event, ['athlete_id' => ($athlete ?? $this->athlete)->id, 'graded_on' => $gradedOn, 'video_consent' => true]);
    }

    private function send(string $id, string $bytes): TestResponse
    {
        return $this->call('POST', "/passages-de-dan/envois/$id?offset=0", server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $bytes);
    }

    private function upload(User $actor, Candidate $candidate, int $item, string $bytes = self::PDF): TestResponse
    {
        $id = $candidate->examGrade->documents()->values()[$item]->id;
        $start = $this->actingAs($actor)->postJson("/passages-de-dan/dossiers/{$candidate->id}/pieces/$id", ['name' => 'piece', 'size' => strlen($bytes)]);

        return $start->status() === 201 ? $this->send($start->json('data.id'), $bytes) : $start;
    }

    private function assertInvalid(string $key, callable $action, string $message = ''): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
            $this->assertStringContainsString($message, implode(' ', $e->errors()[$key]));

            return;
        }
        $this->fail("Une erreur sur $key était attendue");
    }

    public function test_the_staff_sets_the_conditions_and_they_lock_with_the_first_candidate(): void
    {
        $event = $this->event();
        $dan = $this->grade('1er dan');
        $page = Livewire::actingAs($this->staff)->test(ExamShow::class, ['event' => $event->id])->call('edit', $dan->id)->assertSet('min_age', '15')
            ->set('trials', '')->call('save')->assertHasErrors('trials')
            ->set('min_age', '18')->set('documents', "Pièce d'identité\n\n  pièce d'identité \nPhoto")->set('trials', "Kata\nCombat")->call('save')->assertHasNoErrors()->assertSee('18 ans');
        $exam = ExamGrade::sole();
        $this->assertSame([['Pièce d\'identité', 'Photo'], ['Kata', 'Combat']], [$exam->documents()->pluck('name')->all(), $exam->trials()->pluck('name')->all()]);
        // Le passage suivant reprend ces conditions.
        $this->assertSame(18, app(ExamService::class)->suggestion($dan)['min_age']);
        $this->get("/calendrier/{$event->id}")->assertOk()->assertSee('18 ans')->assertSee('Combat');

        foreach ([$this->manager, $this->agent, $this->member] as $user) {
            $this->assertThrows(fn () => app(ExamService::class)->configure($user, $event, $dan, []), AuthorizationException::class);
        }
        $this->assertInvalid('grade', fn () => $this->open($event, '1er kyu'));

        $this->apply($event);
        $this->assertInvalid('grade', fn () => $this->open($event));
        $page->call('close', $exam->id)->assertHasErrors('grade');
        $this->assertModelExists($exam);
        $second = $this->open($event, '2e dan');
        app(ExamService::class)->close($this->staff, $second);
        $this->assertModelMissing($second);
        Livewire::actingAs($this->manager)->test(ExamShow::class, ['event' => $event->id])->assertDontSee('Ouvrir un DAN')->call('edit', $dan->id)->assertForbidden();
    }

    public function test_the_rules_of_the_application(): void
    {
        $event = $this->event();
        $this->assertInvalid('athlete_id', fn () => $this->apply($event), '1er dan');
        $this->open($event, input: ['min_age' => 20]);
        // L'âge compte dans l'année du passage, l'ancienneté le jour du passage.
        $this->assertInvalid('athlete_id', fn () => $this->apply($event, $this->athlete('Jeune', ['birth_date' => '2008-01-01'])), 'âge minimum');
        $this->apply($event, $this->athlete('Vingt', ['birth_date' => '2007-12-31']));
        $this->assertInvalid('graded_on', fn () => $this->apply($event, gradedOn: '2026-03-15'), '12 mois');
        $this->assertInvalid('graded_on', fn () => $this->apply($event, gradedOn: '1999-01-01'));
        $this->assertInvalid('graded_on', fn () => $this->apply($event, gradedOn: '2027-01-11'));
        // On ne saute pas un DAN.
        $this->assertInvalid('athlete_id', fn () => $this->apply($event, $this->athlete('Haut', [], '1er dan')), '2e dan');
        $this->assertInvalid('athlete_id', fn () => $this->apply($event, $this->athlete('Sans', licence: LicenceStatus::Requested)), 'licence');

        $this->apply($event, gradedOn: '2026-03-14');
        $this->assertInvalid('athlete_id', fn () => $this->apply($event), 'déjà inscrit');
        $this->travelTo('2027-03-01 08:00');
        $this->assertThrows(fn () => $this->apply($event, $this->athlete('Tard')), ValidationException::class);
    }

    public function test_the_club_applies_and_the_file_must_be_complete(): void
    {
        $event = $this->event(15000);
        $this->open($event);
        $this->actingAs($this->manager)->get('/passages-de-dan')->assertOk()->assertSee('Passage de DAN 2027');
        $this->get("/evenements/{$event->id}/engager")->assertOk()->assertSee('Les candidats s’inscrivent avec leur dossier')->assertDontSee('Ngo');
        Livewire::test(CandidateForm::class, ['event' => $event->id])->assertSee('Ngo')->set('athlete_id', $this->athlete->id)->set('graded_on', '2025-01-01')
            ->call('submit')->assertHasErrors('video_consent')
            ->set('video_consent', true)->call('submit')->assertHasNoErrors()->assertRedirect(route('dan.candidate', Candidate::sole()));
        $candidate = Candidate::sole();
        $entry = $candidate->entry;
        $this->assertSame([EntryStatus::Unpaid, 15000], [$entry->status, $entry->fee_amount]);
        $this->get("/passages-de-dan/dossiers/{$candidate->id}")->assertOk()->assertSee('2 pièces manquent')->assertSee('Frais à payer');

        $payment = app(EntryFeeService::class)->pay($this->manager, $event, $this->club->id, ['operator' => 'mtn', 'phone' => '670000000'], null);
        app(PaymentService::class)->handleCallback(app(SimulatedGateway::class)->callback($payment, true));
        $this->upload($this->manager, $candidate, 0)->assertOk()->assertJsonPath('data.video.url', route('dan.candidate', $candidate));
        $approve = fn (): int => app(EntryService::class)->approve($this->agent, $event, [$entry->id]);
        $this->assertInvalid('entries', $approve, 'Certificat médical');
        $this->upload($this->manager, $candidate, 1)->assertOk();
        $this->assertSame(1, $approve());
        // Validé : le dossier ne bouge plus.
        $this->upload($this->manager, $candidate, 1)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->actingAs($this->staff)->get("/passages-de-dan/{$event->id}")->assertOk()->assertSee('Ngo')->assertSee('Dossier complet');
    }

    public function test_the_athlete_applies_alone_and_the_club_is_told(): void
    {
        $event = $this->event();
        $this->open($event);
        $neighbour = $this->athlete('Voisin');
        Livewire::actingAs($this->member)->test(CandidateForm::class, ['event' => $event->id])->assertSet('athlete_id', $this->athlete->id)->assertDontSee('Voisin')
            ->set('graded_on', '2025-01-01')->set('video_consent', true)->call('submit')->assertHasNoErrors();
        $this->assertContains('Candidature à un passage de DAN', $this->manager->notifications->pluck('data.title'));
        $candidate = Candidate::sole();
        $this->upload($this->member, $candidate, 0)->assertOk();
        $file = CandidateDocument::sole()->file;

        Livewire::test(CandidateShow::class, ['candidate' => $candidate->id])->call('withdraw')->assertHasNoErrors()->assertSee('Candidature retirée');
        $this->assertSame(EntryStatus::Withdrawn, Entry::sole()->status);
        $this->upload($this->member, $candidate, 1)->assertUnprocessable();
        // Réinscrit : les pièces sont toujours là.
        $this->assertTrue($this->apply($event)->is($candidate));
        Storage::disk('local')->assertExists($file);
        $this->assertThrows(fn () => $this->apply($event, $neighbour, $this->member), AuthorizationException::class);
    }

    public function test_the_staff_builds_the_jury(): void
    {
        $event = $this->event();
        $this->open($event);
        $service = app(DesignationService::class);
        $expert = User::factory()->role(Role::Expert)->create(['last_name' => 'Kano']);
        $president = User::factory()->role(Role::President)->create();
        $input = ['role' => 'expert', 'user_id' => $expert->id];
        foreach ([$president, $this->agent, $this->manager, $expert] as $user) {
            $this->assertThrows(fn () => $service->designate($user, $event, $input), AuthorizationException::class);
        }
        // Le staff choisit le jury, pas les arbitres.
        $this->assertThrows(fn () => $service->designate($this->staff, $event, ['role' => 'referee', 'user_id' => $expert->id]), AuthorizationException::class);
        $this->assertInvalid('user_id', fn () => $service->designate($this->staff, $event, ['role' => 'expert', 'user_id' => $this->manager->id]));

        $page = Livewire::actingAs($this->staff)->test(ExamShow::class, ['event' => $event->id])->call('addJuror')->assertHasErrors('user_id')
            ->set('user_id', $expert->id)->set('position', 'Président du jury')->call('addJuror')->assertHasNoErrors()->assertSee('Jury · 1');
        $this->assertSame(['Vous êtes désigné'], $expert->notifications->pluck('data.title')->all());
        $this->assertInvalid('user_id', fn () => $service->designate($this->staff, $event, $input));
        $this->actingAs($expert->fresh())->get('/mes-designations')->assertOk()->assertSee('Passage de DAN 2027')->assertSee('Président du jury');
        $this->actingAs($president)->get("/evenements/{$event->id}/designations")->assertOk()->assertSee('Kano')->assertDontSee('value="expert"', false);
        $this->actingAs($this->manager)->get("/passages-de-dan/{$event->id}")->assertOk()->assertDontSee('Kano');
        // Siéger n'ouvre pas les dossiers des candidats.
        $candidate = $this->apply($event);
        $this->actingAs($expert->fresh())->get("/passages-de-dan/dossiers/{$candidate->id}")->assertForbidden();

        Livewire::actingAs($this->staff);
        $page->call('removeJuror', $event->designations()->sole()->id)->assertHasNoErrors()->assertSee('Jury · 0');
        $this->assertContains('Désignation retirée', $expert->notifications()->get()->pluck('data.title'));
    }

    public function test_nobody_sits_on_the_jury_of_their_own_exam(): void
    {
        $event = $this->event();
        $this->open($event);
        $service = app(DesignationService::class);
        $this->member->roleAssignments()->create(['role' => Role::Expert, 'scope_type' => ScopeType::Federation]);
        $input = ['role' => 'expert', 'user_id' => $this->member->id];
        $juror = $service->designate($this->staff, $event, $input);
        app()->setLocale('en');
        $this->assertSame('Jury member', Badge::fromDesignation($juror->load('user'), $event)->detail);
        app()->setLocale('fr');
        $this->assertInvalid('athlete_id', fn () => $this->apply($event), 'jury');
        $service->remove($this->staff, $event, $juror->id);
        $this->apply($event);
        $this->assertInvalid('user_id', fn () => $service->designate($this->staff, $event, $input), 'candidate');
    }

    /** Un candidat au dossier complet, validé par le staff. */
    private function ready(Event $event, Athlete $athlete): Candidate
    {
        $candidate = $this->apply($event, $athlete);
        foreach ($candidate->examGrade->documents() as $index => $item) {
            $this->upload($this->manager, $candidate, $index)->assertOk();
        }
        app(EntryService::class)->approve($this->staff, $event, [$candidate->entry_id]);

        return $candidate;
    }

    public function test_the_staff_approves_or_refuses_the_candidates_only(): void
    {
        $event = $this->event();
        $this->open($event);
        $candidate = $this->apply($event);
        $page = Livewire::actingAs($this->staff)->test(CandidateShow::class, ['candidate' => $candidate->id])->assertDontSee('Valider le dossier')
            ->call('approve')->assertHasErrors('entries');
        $this->upload($this->manager, $candidate, 0);
        $this->upload($this->manager, $candidate, 1);
        Livewire::actingAs($this->manager)->test(CandidateShow::class, ['candidate' => $candidate->id])->assertDontSee('Décision')->call('approve')->assertForbidden();
        $this->actingAs($this->staff);
        $page->call('$refresh')->assertSee('Valider le dossier')->call('approve')->assertHasNoErrors()->assertSee('Dossier validé.');
        $this->assertContains('Dossier validé', $this->member->notifications->pluck('data.title'));
        $page->call('refuse')->assertHasErrors('reason')->set('reason', 'Certificat expiré')->call('refuse')->assertHasNoErrors()->assertSee('Certificat expiré');
        $this->assertSame(EntryStatus::Withdrawn, $candidate->entry->fresh()->status);

        // Les coachs et arbitres engagés restent à la fédération.
        $coach = User::factory()->role(Role::Coach, $this->club->id)->create();
        $entry = (new Entry)->forceFill(['event_id' => $event->id, 'club_id' => $this->club->id, 'user_id' => $coach->id, 'function' => 'coach', 'status' => EntryStatus::Pending, 'video_consented_at' => now()]);
        $entry->save();
        $this->assertThrows(fn () => app(EntryService::class)->approve($this->staff, $event, [$entry->id]), AuthorizationException::class);
    }

    public function test_the_results_give_the_list_of_the_admitted(): void
    {
        $event = $this->event();
        $exam = $this->open($event, input: ['trials' => "Kata\nCombat"]);
        [$good, $bad, $away] = [$this->ready($event, $this->athlete), $this->ready($event, $this->athlete('Recale')), $this->ready($event, $this->athlete('Parti'))];
        [$kata, $fight] = $exam->fresh()->trials()->all();
        $service = app(ExamResultService::class);
        $this->assertInvalid('results', fn () => $service->mark($this->staff, $good, $kata, TrialResult::Passed), 'jour du passage');

        $this->travelTo('2027-03-14 09:00');
        foreach ([$this->manager, $this->agent, $this->member] as $user) {
            $this->assertThrows(fn () => $service->mark($user, $good, $kata, TrialResult::Passed), AuthorizationException::class);
            $this->actingAs($user)->get("/passages-de-dan/{$event->id}/resultats")->assertForbidden();
        }
        $page = Livewire::actingAs($this->staff)->test(ExamResults::class, ['event' => $event->id])->assertSee('Encore 3 candidats')
            ->call('mark', $good->id, $kata->id, 'passed')->call('mark', $good->id, $fight->id, 'passed')->assertHasNoErrors()->assertSee('Encore 2 candidats')
            ->call('publish', $exam->id)->assertHasErrors('results');
        $page->call('mark', $bad->id, $kata->id, 'passed')->call('mark', $bad->id, $fight->id, 'failed')
            ->call('mark', $away->id, $kata->id, 'absent')->call('mark', $away->id, $fight->id, 'absent');
        $this->assertSame([ExamOutcome::Admitted, ExamOutcome::Rejected, ExamOutcome::Absent], array_map(fn (Candidate $candidate) => $candidate->fresh()->outcome(), [$good, $bad, $away]));
        $this->assertInvalid('entries', fn () => app(EntryService::class)->refuse($this->staff, $good->entry, 'Erreur'));

        // Rien ne se voit avant la publication.
        $this->actingAs($this->manager)->get("/passages-de-dan/dossiers/{$bad->id}")->assertOk()->assertDontSee('Non admis');
        $this->get("/calendrier/{$event->id}")->assertDontSee('Ngo');
        $this->actingAs($this->staff);
        $page->call('publish', $exam->id)->assertHasNoErrors()->assertSee('Admis publiés')->call('mark', $bad->id, $fight->id, 'passed')->assertHasErrors('results');
        $this->assertContains('Vous êtes admis au 1er dan', $this->member->notifications()->get()->pluck('data.title'));
        $this->assertContains('Passage de DAN 2027 · admis : 1 sur 3', $this->manager->notifications()->get()->pluck('data.body'));
        $this->actingAs($this->manager)->get("/passages-de-dan/dossiers/{$bad->id}")->assertOk()->assertSee('Non admis');
        auth()->logout();
        $this->get("/calendrier/{$event->id}")->assertOk()->assertSee('Admis')->assertSee('Ngo')->assertDontSee('Recale')->assertDontSee('Parti');

        // Le lendemain, une erreur se corrige encore.
        $this->travelTo('2027-03-15 09:00');
        $this->actingAs($this->staff)->get('/passages-de-dan')->assertOk()->assertSee('Passages terminés')->assertSee('Passage de DAN 2027');
        $page->call('unpublish', $exam->id);
        $this->get("/calendrier/{$event->id}")->assertDontSee('Ngo');
        $page->call('mark', $bad->id, $fight->id, 'passed')->call('publish', $exam->id)->assertHasNoErrors();
        $this->get("/calendrier/{$event->id}")->assertSee('Ngo')->assertSee('Recale');
    }

    public function test_the_admitted_receive_their_diploma_and_their_grade(): void
    {
        $event = $this->event();
        $exam = $this->open($event);
        $trial = $exam->fresh()->trials()->first();
        [$first, $second] = [$this->ready($event, $this->athlete), $this->ready($event, $this->athlete('Recale'))];
        $service = app(ExamResultService::class);
        $this->travelTo('2027-03-14 09:00');
        $service->mark($this->staff, $first, $trial, TrialResult::Passed);
        $service->mark($this->staff, $second, $trial, TrialResult::Failed);
        $this->assertSame('1er kyu', $this->athlete->fresh()->grade->name);
        $service->publish($this->staff, $exam);

        $diploma = Diploma::sole();
        $this->assertSame(['DAN-2027-00001', $first->id], [$diploma->number, $diploma->candidate_id]);
        $this->assertSame(['1er dan', '1er kyu'], [$this->athlete->fresh()->grade->name, $second->entry->athlete->fresh()->grade->name]);
        foreach ([$this->member, $this->manager, $this->staff, $this->agent] as $user) {
            $this->actingAs($user)->get("/diplomes/{$diploma->id}")->assertOk()->assertSee('Ngo')->assertSee('DAN-2027-00001')->assertSee('1er dan');
        }
        $this->actingAs($this->staff)->get("/diplomes/passage/{$exam->id}")->assertOk()->assertSee('Ngo')->assertDontSee('Recale');
        $this->actingAs($this->manager)->get("/diplomes/passage/{$exam->id}")->assertForbidden();
        $this->get("/passages-de-dan/dossiers/{$first->id}")->assertSee('Voir le diplôme');
        $this->actingAs(User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create())->get("/diplomes/{$diploma->id}")->assertNotFound();

        // Le QR code s'ouvre sans compte, et une adresse modifiée ne prouve rien.
        auth()->logout();
        $url = app(DiplomaService::class)->verificationUrl($diploma);
        $this->get($url)->assertOk()->assertSee('Diplôme authentique')->assertSee('Ngo');
        $this->get("/diplomes/verifier/{$diploma->id}")->assertNotFound()->assertSee('Diplôme non reconnu')->assertDontSee('Ngo');

        // Une correction suspend le diplôme et rend l'ancien grade.
        $service->unpublish($this->staff, $exam);
        $this->assertSame('1er kyu', $this->athlete->fresh()->grade->name);
        $this->get($url)->assertOk()->assertSee('Diplôme retiré')->assertDontSee('Ngo');
        $this->actingAs($this->staff)->get("/diplomes/{$diploma->id}")->assertNotFound();
        $service->mark($this->staff, $second, $trial, TrialResult::Passed);
        $service->publish($this->staff, $exam);
        $this->assertEqualsCanonicalizing(['DAN-2027-00001', 'DAN-2027-00002'], Diploma::whereNull('revoked_at')->pluck('number')->all());
        $this->assertSame('DAN-2027-00001', $first->diploma()->sole()->number);
        $this->assertSame('1er dan', $second->entry->athlete->fresh()->grade->name);

        // Un athlète monté depuis garde son nouveau grade.
        $this->athlete->fresh()->update(['grade_id' => $this->grade('2e dan')->id]);
        $service->unpublish($this->staff, $exam);
        $this->assertSame('2e dan', $this->athlete->fresh()->grade->name);
    }

    public function test_the_videos_of_the_exam_are_public_for_the_admitted_only(): void
    {
        $event = $this->event();
        $exam = $this->open($event);
        $trial = $exam->fresh()->trials()->first();
        [$good, $bad] = [$this->ready($event, $this->athlete), $this->ready($event, $this->athlete('Recale'))];
        $bytes = "\0\0\0\x18ftypisom\0\0\2\0isommp42";
        $film = function (User $user, string $target, string $content) use ($event): TestResponse {
            $start = $this->actingAs($user)->postJson("/passages-de-dan/{$event->id}/videos/$target", ['name' => $target, 'size' => strlen($content)]);

            return $start->status() !== 201 ? $start : $this->call('POST', "/passages-de-dan/videos/envois/{$start->json('data.id')}?offset=0", server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $content);
        };
        $film($this->staff, 'passage', $bytes)->assertJsonValidationErrors('file');
        $this->travelTo('2027-03-14 09:00');
        $film($this->manager, 'passage', $bytes)->assertForbidden();
        $film($this->staff, 'passage', self::PDF)->assertJsonValidationErrors('file');
        $film($this->staff, "{$good->id}-{$exam->documents()->first()->id}", $bytes)->assertNotFound();
        foreach (['passage', "{$good->id}-{$trial->id}", $bad->id] as $target) {
            $film($this->staff, $target, $bytes)->assertOk()->assertJsonPath('data.video.url', route('dan.videos', $event));
        }
        [$whole, $first, $second] = ExamVideo::orderBy('id')->get()->all();
        $this->get("/passages-de-dan/{$event->id}/videos")->assertOk()->assertSee('Vidéos · 3')->assertSee('Dossier seulement');

        $sees = function (?User $user, array $expected) use ($whole, $first, $second): void {
            $user ? $this->actingAs($user) : auth()->logout();
            foreach ([$whole, $first, $second] as $index => $video) {
                $this->get("/videos-de-passage/{$video->id}")->assertStatus($expected[$index]);
                $this->get("/videos-de-passage/{$video->id}/fichier", ['Range' => 'bytes=0-3'])->assertStatus($expected[$index] === 200 ? 206 : 404);
            }
        };
        // Avant la publication, seuls le dossier et le staff montrent un candidat.
        $sees(null, [200, 404, 404]);
        $sees($this->member, [200, 200, 404]);
        $sees($this->manager, [200, 200, 200]);
        $results = app(ExamResultService::class);
        $results->mark($this->staff, $good, $trial, TrialResult::Passed);
        $results->mark($this->staff, $bad, $trial, TrialResult::Failed);
        $results->publish($this->staff, $exam);
        $sees(null, [200, 200, 404]);
        $this->get("/calendrier/{$event->id}")->assertSee('Vidéos du passage')->assertSee('Ngo · 1er dan · Kata')->assertDontSee('Recale');

        Livewire::actingAs($this->manager)->test(ExamVideoShow::class, ['video' => $first->id])->call('delete')->assertForbidden();
        Livewire::actingAs($this->agent)->test(ExamVideoShow::class, ['video' => $first->id])->call('delete')->assertRedirect(route('calendar.show', $event));
        $this->assertModelMissing($first);
        Storage::disk('local')->assertMissing($first->file);
    }

    public function test_the_documents_are_checked_and_private(): void
    {
        $event = $this->event();
        $this->open($event);
        $candidate = $this->apply($event);
        $url = "/passages-de-dan/dossiers/{$candidate->id}/pieces/";
        $item = $candidate->examGrade->documents()->first();
        $this->upload($this->manager, $candidate, 0, '<html><script>1</script></html>')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson($url.$item->id, ['name' => 'gros', 'size' => CandidateFileService::MAX_BYTES + 1])->assertJsonValidationErrors('size');
        $this->postJson($url.$candidate->examGrade->trials()->first()->id, ['name' => 'x', 'size' => 5])->assertNotFound();
        $this->upload($this->manager, $candidate, 0)->assertOk();
        $old = CandidateDocument::sole()->file;
        $this->upload($this->manager, $candidate, 0, self::PDF.'2')->assertOk();
        $document = CandidateDocument::sole();
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($document->file);
        $upload = $this->postJson($url.$item->id, ['name' => 'x', 'size' => 5])->assertCreated()->json('data.id');

        foreach ([$this->manager, $this->member, $this->staff, $this->agent] as $user) {
            $this->actingAs($user)->get("/passages-de-dan/pieces/{$document->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $stranger = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        $other = User::factory()->role(Role::Athlete)->create();
        $this->athlete('Voisin', ['user_id' => $other->id]);
        foreach ([$stranger, $other] as $user) {
            $this->actingAs($user)->get("/passages-de-dan/pieces/{$document->id}")->assertNotFound();
            $this->get("/passages-de-dan/dossiers/{$candidate->id}")->assertNotFound();
            $this->upload($user, $candidate, 1)->assertForbidden();
            $this->send($upload, 'abc')->assertForbidden();
        }
        // Le staff lit les pièces, il ne les dépose pas.
        $this->upload($this->staff, $candidate, 1)->assertForbidden();
        auth()->logout();
        $this->get("/passages-de-dan/pieces/{$document->id}")->assertRedirect('/connexion');
    }
}
