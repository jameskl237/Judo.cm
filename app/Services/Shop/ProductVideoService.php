<?php

namespace App\Services\Shop;

use App\Models\Product;
use App\Models\ProductVideo;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Media\VideoUploadService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Vidéos d'un produit, envoyées par morceaux par ceux qui gèrent la boutique (BOU-01). */
class ProductVideoService
{
    public const MAX_VIDEOS = 3;

    public function __construct(private AccessService $access, private AuditLogger $audit) {}

    /**
     * Commence un envoi, ou reprend celui du même fichier.
     *
     * @param  array<string, mixed>  $input  name et size, en octets
     */
    public function start(User $actor, Product $product, array $input): VideoUpload
    {
        $this->authorize($actor);
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1', 'max:'.VideoUploadService::MAX_BYTES],
        ], ['size.max' => __('La vidéo dépasse :size Mo. Raccourcissez-la ou baissez sa qualité.', ['size' => intdiv(VideoUploadService::MAX_BYTES, 1024 * 1024)])], ['name' => __('nom du fichier'), 'size' => __('taille du fichier')])->validate();
        $this->assertRoom($product);

        $key = ['product_id' => $product->id, 'user_id' => $actor->id, 'name' => $data['name'], 'size' => (int) $data['size']];
        $upload = VideoUpload::where($key)->first() ?? (new VideoUpload)->forceFill($key);
        $upload->save();

        return $upload;
    }

    /** @return bool vrai une fois le dernier morceau reçu : la vidéo est en ligne */
    public function append(User $actor, VideoUpload $upload, int $offset, string $bytes): bool
    {
        abort_if($upload->product_id === null, 404);
        $this->authorize($actor);
        throw_unless($upload->user_id === $actor->id, AuthorizationException::class, __('Cet envoi appartient à un autre compte.'));

        if ($upload->isTooLarge($offset, $bytes)) {
            $this->refuse(__('Ce morceau est trop grand.'));
        }

        return DB::transaction(function () use ($actor, $upload, $offset, $bytes): bool {
            $upload = VideoUpload::lockForUpdate()->findOrFail($upload->id);

            if (! $upload->receive($offset, $bytes)) {
                return false;
            }

            $product = Product::lockForUpdate()->findOrFail($upload->product_id);
            $this->assertRoom($product);
            (new ProductVideo)->forceFill(['product_id' => $product->id, 'file' => $upload->storeVideo('product-videos')])->save();
            $this->audit->record('boutique.video', $actor, $product);
            $upload->discard();

            return true;
        });
    }

    public function delete(User $actor, ProductVideo $video): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $video) {
            $this->audit->record('boutique.video_supprimee', $actor, $video->product);
            $video->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($video->file));
        });
    }

    private function assertRoom(Product $product): void
    {
        if ($product->videos()->count() >= self::MAX_VIDEOS) {
            $this->refuse(__(':count vidéos au plus par produit.', ['count' => self::MAX_VIDEOS]));
        }
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageShop($actor), AuthorizationException::class, __('Le catalogue est géré par le président de la fédération.'));
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
