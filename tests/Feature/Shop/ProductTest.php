<?php

namespace Tests\Feature\Shop;

use App\Enums\Role;
use App\Livewire\Shop\Catalogue;
use App\Livewire\Shop\ProductForm;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Shop\ProductService;
use App\Services\Shop\ProductVideoService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Catalogue de la boutique : produits, tailles, couleurs, prix et photos (BOU-01). */
class ProductTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(ReferenceDataSeeder::class);
        $this->president = User::factory()->role(Role::President)->create();
    }

    /** @param array<string, mixed> $input */
    private function product(array $input = []): Product
    {
        return app(ProductService::class)->save($this->president, null, [
            'name' => 'Judogi de compétition', 'kind' => 'judogi', 'visible' => true,
            'rows' => [['size' => '160', 'color' => 'Blanc', 'price' => 25000, 'available' => true], ['size' => '170', 'color' => 'Blanc', 'price' => 27000, 'available' => true]], ...$input,
        ]);
    }

    public function test_the_president_adds_a_product_with_its_sizes_colours_and_photos(): void
    {
        $form = Livewire::actingAs($this->president)->test(ProductForm::class)->call('save')->assertHasErrors(['name', 'kind', 'rows.0.price'])
            ->set('name', 'Judogi')->set('kind', 'judogi')
            ->call('fillRows')->assertHasErrors('price')
            ->set('sizes', '150, 160 ,, 150')->set('colors', 'Blanc, Bleu')->set('price', '20000')->call('fillRows')->assertCount('rows', 4)
            ->set('rows.3.price', '22000')->set('rows.1.available', false)
            ->set('photo', UploadedFile::fake()->create('notice.pdf', 10, 'application/pdf'))->assertHasErrors('photo')->assertCount('added', 0)
            ->set('photo', UploadedFile::fake()->image('face.jpg'))->assertCount('added', 1)->assertSet('photo', null)
            ->set('photo', UploadedFile::fake()->image('dos.png'))->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $form->assertRedirect(route('shop.show', $product));

        $this->assertSame(['150 · Blanc', '160 · Blanc', '150 · Bleu', '160 · Bleu'], $product->variants->pluck('label')->all());
        $this->assertSame('à partir de '.number_format(20000, 0, ',', ' ').' FCFA', $product->price_label);
        $this->assertCount(2, $product->photos);
        Storage::disk('local')->assertExists($product->photos);
        $this->assertSame('boutique.produit_cree', AuditLog::latest('id')->first()->action);
        $this->get("/boutique/{$product->id}")->assertOk()->assertSee('150 · Bleu')->assertSee('Épuisé');
    }

    public function test_a_change_keeps_the_remaining_lines_and_erases_the_removed_photos(): void
    {
        $product = app(ProductService::class)->save($this->president, $this->product(), $this->product()->only(['name']) + [
            'kind' => 'judogi', 'visible' => true, 'rows' => Product::first()->variants->map->only(['id', 'size', 'color', 'price', 'available'])->all(),
        ], [], [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]);
        [$first, $second] = $product->variants->all();
        [$old, $keep] = $product->photos;

        Livewire::actingAs($this->president)->test(ProductForm::class, ['product' => $product])
            ->call('removePhoto', 'kept', 0)->call('removeRow', 0)->set('rows.0.price', '30000')
            ->call('addRow')->set('rows.1.size', '170')->set('rows.1.color', 'BLANC')->set('rows.1.price', '1')->call('save')->assertHasErrors('rows.1.size')
            ->set('rows.1.size', '180')->call('save')->assertHasNoErrors();

        $product->refresh();
        $this->assertSame([$keep], $product->photos);
        Storage::disk('local')->assertMissing($old);
        $this->assertModelMissing($first);
        $this->assertSame(30000, $second->fresh()->price);
        $this->assertSame(['170 · Blanc : 30000 FCFA', '180 · BLANC : 1 FCFA', '160 · Blanc : 25000 FCFA (retiré)'], AuditLog::where('action', 'boutique.produit_modifie')->latest('id')->first()->details['lignes']);
    }

    public function test_a_foreign_line_or_photo_is_never_taken_over(): void
    {
        $other = $this->product();
        $product = app(ProductService::class)->save($this->president, null, ['name' => 'Ceinture', 'kind' => 'belt', 'visible' => true,
            'rows' => [['id' => $other->variants[0]->id, 'size' => '', 'color' => 'Noire', 'price' => 5000, 'available' => true]]], ['products/ailleurs.jpg']);

        $this->assertSame([], $product->photos);
        $this->assertSame($other->id, $other->variants[0]->fresh()->product_id);
        $this->assertSame(3, ProductVariant::count());

        $this->expectException(ValidationException::class);
        $this->product(['rows' => []]);
    }

    public function test_everyone_reads_the_shop_but_only_the_president_changes_it(): void
    {
        $product = $this->product();
        $hidden = $this->product(['name' => 'Ancien modèle', 'visible' => false]);
        $this->get('/boutique')->assertOk()->assertSee($product->name)->assertDontSee('Ancien modèle');
        $this->get("/boutique/{$product->id}")->assertOk();
        $this->get("/boutique/{$hidden->id}")->assertNotFound();
        $this->get('/boutique/nouveau')->assertRedirect('/connexion');

        foreach ([Role::FederationAgent, Role::ClubManager, Role::Athlete, Role::Buyer] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->get('/boutique')->assertOk()->assertSee($product->name)->assertDontSee('Ancien modèle')->assertDontSee('Nouveau produit');
            $this->get("/boutique/{$hidden->id}")->assertNotFound();
            $this->get('/boutique/nouveau')->assertForbidden();
            $this->get("/boutique/{$product->id}/modifier")->assertForbidden();
        }
        $this->actingAs($this->president)->get('/boutique')->assertSee('Ancien modèle')->assertSee('Masqué');
        Livewire::test(Catalogue::class)->set('search', 'compétition judogi')->assertSee($product->name)->assertDontSee('Ancien modèle')
            ->set('kind', 'belt')->assertSee('Aucun produit ne correspond.');

        $this->expectException(AuthorizationException::class);
        app(ProductService::class)->save($user, $product, []);
    }

    public function test_the_president_adds_and_deletes_the_videos_of_a_product(): void
    {
        $product = $this->product();
        $bytes = "\0\0\0\x18ftypisom\0\0\2\0isommp42";
        $film = function (User $user, string $content) use ($product): TestResponse {
            $start = $this->actingAs($user)->postJson("/boutique/{$product->id}/videos", ['name' => 'demo.mp4', 'size' => strlen($content)]);

            return $start->status() !== 201 ? $start : $this->call('POST', "/boutique/videos/envois/{$start->json('data.id')}?offset=0", server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $content);
        };
        $film(User::factory()->role(Role::Buyer)->create(), $bytes)->assertForbidden();
        $film($this->president, "%PDF-1.4\n%fin")->assertJsonValidationErrors('file');
        for ($i = 0; $i < ProductVideoService::MAX_VIDEOS; $i++) {
            $film($this->president, $bytes)->assertOk()->assertJsonPath('data.video.url', route('shop.edit', $product));
        }
        $film($this->president, $bytes)->assertJsonValidationErrors('file');

        $video = $product->videos()->first();
        auth()->logout();
        $this->get("/boutique/{$product->id}")->assertOk()->assertSee('Vidéo 3');
        $this->get("/boutique/videos/{$video->id}/fichier", ['Range' => 'bytes=0-3'])->assertStatus(206);
        $product->forceFill(['visible' => false])->save();
        $this->get("/boutique/videos/{$video->id}/fichier")->assertNotFound();

        Livewire::actingAs($this->president)->test(ProductForm::class, ['product' => $product])->call('deleteVideo', $video->id);
        $this->assertModelMissing($video);
        Storage::disk('local')->assertMissing($video->file);
    }
}
