<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVideo;
use App\Models\VideoUpload;
use App\Services\Media\PrivateFile;
use App\Services\Shop\ProductService;
use App\Services\Shop\ProductVideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Vidéos des produits : envoi par morceaux, lecture par tous ceux qui voient le produit. */
class ProductVideoController extends Controller
{
    public function __construct(private ProductVideoService $videos) {}

    /** name et size du fichier. received : où commencer, ou reprendre. */
    public function store(Request $request, Product $product): JsonResponse
    {
        $upload = $this->videos->start($request->user(), $product, $request->only(['name', 'size']));

        return response()->json(['data' => ['id' => $upload->id, 'received' => $upload->received(), 'chunk' => VideoUpload::CHUNK_BYTES]], 201);
    }

    /** Corps : les octets. offset : leur place dans le fichier. */
    public function append(Request $request, VideoUpload $upload): JsonResponse
    {
        ['offset' => $offset] = validator($request->query(), ['offset' => ['required', 'integer', 'min:0']])->validate();
        $done = $this->videos->append($request->user(), $upload, (int) $offset, $request->getContent());

        return response()->json(['data' => ['received' => $done ? $upload->size : $upload->received(), 'video' => $done ? ['url' => route('shop.edit', $upload->product_id)] : null]]);
    }

    public function show(Request $request, ProductVideo $video, ProductService $products): Response
    {
        $product = $products->visibleTo($request->user())->findOrFail($video->product_id);
        abort_unless(is_file($video->path()), 404);

        return PrivateFile::respond($request, $video->path(), 'produit', public: $product->visible);
    }
}
