<?php

namespace Tests\Feature\Academy;

use App\Enums\ContentState;
use App\Enums\Role;
use App\Livewire\Academy\ContentForm;
use App\Livewire\Academy\Contents;
use App\Livewire\Academy\ContentShow;
use App\Livewire\Academy\ManageContents;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\LearningContent;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\Academy\ContentFileService;
use App\Services\Academy\ContentService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** Contenus techniques : écrire et envoyer (ACA-01), trouver (ACA-02), valider (ACA-03). */
class LearningContentTest extends TestCase
{
    use RefreshDatabase;

    private const VIDEO = "\0\0\0\x18ftypisom\0\0\2\0isommp42";

    private const PDF = "%PDF-1.4\n%fin";

    private ContentService $contents;

    private User $expert;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(ReferenceDataSeeder::class);
        $this->contents = app(ContentService::class);
        $this->expert = User::factory()->role(Role::Expert)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create();
    }

    /** @param array<string, mixed> $input */
    private function write(array $input = [], ?User $author = null): LearningContent
    {
        return $this->contents->save($author ?? $this->expert, null, ['title' => 'Nage-no-kata', 'description' => 'Les quinze projections.', 'theme' => 'kata', ...$input]);
    }

    private function send(string $id, int $offset, string $bytes): TestResponse
    {
        return $this->call('POST', "/academie/envois/$id?offset=$offset", server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $bytes);
    }

    private function start(LearningContent $content, string $bytes): TestResponse
    {
        return $this->postJson("/academie/gestion/{$content->id}/fichier", ['name' => 'fichier', 'size' => strlen($bytes)]);
    }

    private function upload(LearningContent $content, string $bytes = self::VIDEO): LearningContent
    {
        $this->actingAs($content->author);
        $this->send($this->start($content, $bytes)->assertCreated()->json('data.id'), 0, $bytes)->assertOk();

        return $content->refresh();
    }

    /** @param array<string, mixed> $input */
    private function published(array $input = [], string $bytes = self::VIDEO): LearningContent
    {
        $content = $this->upload($this->write($input), $bytes);
        $this->contents->submit($this->expert, $content);
        $this->contents->publish($this->staff, $content);

        return $content->refresh();
    }

    public function test_an_expert_writes_a_content_and_the_staff_publishes_it(): void
    {
        $form = Livewire::actingAs($this->expert)->test(ContentForm::class)->call('save')->assertHasErrors(['title', 'description', 'theme'])
            ->set('title', 'Uchi-mata')->set('description', 'Entrée et chute.')->set('theme', 'standing')->call('save')->assertHasNoErrors();
        $content = LearningContent::sole();
        $form->assertRedirect("/academie/gestion/{$content->id}");
        Livewire::test(ContentForm::class, ['content' => $content])->call('submit')->assertHasErrors('content');

        // Le fichier arrive en deux morceaux ; l'envoi repris continue au même endroit.
        $id = $this->start($content, self::VIDEO)->json('data.id');
        $this->send($id, 0, substr(self::VIDEO, 0, 10))->assertJsonPath('data.received', 10)->assertJsonPath('data.video', null);
        $this->start($content, self::VIDEO)->assertJsonPath('data.id', $id)->assertJsonPath('data.received', 10);
        $this->send($id, 10, substr(self::VIDEO, 10))->assertJsonPath('data.video.url', route('academy.edit', $content));
        $this->assertSame(0, VideoUpload::count());

        Livewire::test(ContentForm::class, ['content' => $content->refresh()])->call('submit')->assertHasNoErrors()->assertRedirect('/academie/gestion?vue=mes-contenus');
        $this->assertSame('Contenu à valider', $this->staff->notifications()->sole()->data['title']);
        auth()->logout();
        $this->get("/academie/contenus/{$content->id}")->assertNotFound();
        $this->get($content->file_url)->assertNotFound();

        Livewire::actingAs($this->staff)->test(ManageContents::class)->assertSet('tab', 'a-valider')->assertSee('Uchi-mata');
        Livewire::test(ContentShow::class, ['content' => $content->id])->call('publish')->assertHasNoErrors()->assertSee('Retirer ce contenu');
        $this->assertSame('Contenu publié', $this->expert->notifications()->sole()->data['title']);
        $this->assertSame(['contenu.creation', 'contenu.fichier', 'contenu.soumission', 'contenu.publication'], AuditLog::where('action', 'like', 'contenu.%')->orderBy('id')->pluck('action')->all());

        auth()->logout();
        $this->get("/academie/contenus/{$content->id}")->assertOk()->assertSee('Uchi-mata')->assertSee('Copier le lien')->assertDontSee('Votre décision');
        $this->assertSame('isom', $this->get($content->file_url, ['Range' => 'bytes=8-11'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 8-11/'.strlen(self::VIDEO))->getContent());
        $this->get($content->file_url, ['Range' => 'bytes=9999-'])->assertStatus(416);
    }

    public function test_everyone_finds_contents_by_grade_theme_type_and_words(): void
    {
        [$first, $second] = Grade::whereIn('name', ['1er dan', '2e dan'])->orderBy('position')->get();
        $kata = $this->published(['grade_id' => $first->id]);
        $guide = $this->published(['title' => 'Préparer un cours', 'description' => 'Méthode', 'theme' => 'methodology'], self::PDF);
        $ground = $this->published(['title' => 'Kesa-gatame', 'theme' => 'ground', 'grade_id' => $second->id]);
        $this->write(['title' => 'Brouillon secret']);
        auth()->logout();

        $this->get('/academie')->assertOk()->assertSee($kata->title)->assertSee($guide->title)->assertSee($ground->title)->assertDontSee('Brouillon secret');
        // Sans grade, un contenu vaut pour tous.
        Livewire::test(Contents::class)->set('grade', $first->id)->assertSee($kata->title)->assertSee($guide->title)->assertDontSee($ground->title);
        Livewire::test(Contents::class)->set('theme', 'ground')->assertSee($ground->title)->assertDontSee($kata->title);
        Livewire::test(Contents::class)->set('type', 'document')->assertSee($guide->title)->assertDontSee($kata->title);
        Livewire::test(Contents::class)->set('search', 'quinze kata')->assertSee($kata->title)->assertDontSee($guide->title);
        $this->get("/academie/contenus/{$guide->id}")->assertSee('Ouvrir le document');
        $this->get($guide->file_url)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->getJson('/api/v1/contents?theme=kata')->assertJsonCount(1, 'data')->assertJsonPath('data.0.grade.name', '1er dan')->assertJsonPath('data.0.type', 'video');
        $this->getJson("/api/v1/contents/{$guide->id}")->assertJsonPath('data.grade', null)->assertJsonPath('data.type', 'document');
        $this->getJson('/api/v1/contents?theme=inconnu')->assertUnprocessable();
    }

    public function test_the_staff_sends_a_content_back_and_any_change_needs_a_new_approval(): void
    {
        $content = $this->published();
        Livewire::actingAs($this->staff)->test(ContentShow::class, ['content' => $content->id])->call('sendBack')->assertHasErrors('reason')
            ->set('reason', 'Le son est inaudible')->call('sendBack')->assertRedirect('/academie/gestion?vue=a-valider');
        $this->assertSame(ContentState::Returned, $content->refresh()->state);
        $this->actingAs($this->expert)->get("/academie/gestion/{$content->id}")->assertSee('Le son est inaudible');
        auth()->logout();
        $this->get("/academie/contenus/{$content->id}")->assertNotFound();

        $this->contents->submit($this->expert, $content);
        $this->contents->publish($this->staff, $content);
        // Rien de changé : il reste en ligne.
        $this->contents->save($this->expert, $content->refresh(), $content->only(['title', 'description', 'grade_id']) + ['theme' => 'kata']);
        $this->assertTrue($content->refresh()->isPublished());
        $this->contents->save($this->expert, $content, ['title' => 'Autre titre', 'description' => 'x', 'theme' => 'kata']);
        $this->assertSame(ContentState::Draft, $content->refresh()->state);

        $content = $this->published();
        $old = $content->file;
        $this->upload($content, self::PDF);
        $this->assertSame([ContentState::Draft, 'document'], [$content->state, $content->type->value]);
        Storage::disk('local')->assertMissing($old);
    }

    public function test_each_role_keeps_to_its_part(): void
    {
        $content = $this->write();
        foreach ([Role::FederationAgent, Role::Coach, Role::Athlete] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->get('/academie/gestion')->assertForbidden();
        }
        $other = User::factory()->role(Role::Expert)->create();
        $this->actingAs($other)->get("/academie/gestion/{$content->id}")->assertForbidden();
        $this->start($content, self::VIDEO)->assertForbidden();
        // Un brouillon n'est montré à personne d'autre.
        $this->actingAs($this->staff)->get("/academie/contenus/{$content->id}")->assertNotFound();

        $this->upload($content);
        $this->contents->submit($this->expert, $content);
        Livewire::actingAs($other)->test(ManageContents::class)->set('tab', 'a-valider')->assertDontSee($content->title);
        Livewire::actingAs($this->expert)->test(ContentShow::class, ['content' => $content->id])->assertDontSee('Valider et publier')->call('publish')->assertForbidden();

        // Le staff écrit aussi, mais ne valide pas son propre contenu.
        $own = $this->upload($this->write(author: $this->staff));
        $this->contents->submit($this->staff, $own);
        Livewire::actingAs($this->staff)->test(ContentShow::class, ['content' => $own->id])->call('publish')->assertForbidden();
        $this->contents->publish(User::factory()->role(Role::Administrator)->create(), $own);
        $this->assertTrue($own->refresh()->isPublished());
    }

    public function test_only_real_videos_and_pdfs_are_kept_and_a_deleted_content_leaves_no_file(): void
    {
        $content = $this->write();
        $this->actingAs($this->expert)->postJson("/academie/gestion/{$content->id}/fichier", ['name' => 'a.mp4', 'size' => ContentFileService::MAX_BYTES + 1])->assertJsonValidationErrors('size');
        $script = '<?php echo 1;';
        $this->send($this->start($content, $script)->json('data.id'), 0, $script)->assertJsonValidationErrors('file');
        $this->assertNull($content->refresh()->file);

        $this->upload($content);
        $this->start($content, self::PDF);
        Livewire::test(ContentForm::class, ['content' => $content])->call('delete')->assertRedirect();
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([0, 0], [LearningContent::count(), VideoUpload::count()]);
        $this->actingAs($this->staff)->get('/journal')->assertForbidden();
        $this->assertSame(['titre' => 'Nage-no-kata'], AuditLog::where('action', 'contenu.suppression')->sole()->details);
    }
}
