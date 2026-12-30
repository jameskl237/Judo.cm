<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContentTheme;
use App\Enums\ContentType;
use App\Http\Controllers\Controller;
use App\Http\Resources\LearningContentResource;
use App\Services\Academy\ContentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class LearningContentController extends Controller
{
    /** GET /contents?grade=…&theme=…&type=…&q=… (ACA-02), public. */
    public function index(Request $request, ContentService $contents): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'grade' => ['nullable', 'string', 'max:26'], 'theme' => ['nullable', Rule::enum(ContentTheme::class)], 'type' => ['nullable', Rule::enum(ContentType::class)],
            'q' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return LearningContentResource::collection($contents->published($filters)->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function show(string $content, ContentService $contents): LearningContentResource
    {
        return new LearningContentResource($contents->published()->findOrFail($content));
    }
}
