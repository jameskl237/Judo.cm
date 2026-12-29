<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventType;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\User;
use App\Services\Events\CategoryChangeService;
use App\Services\Events\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    private const RELATIONS = ['competitionLevel', 'region', 'minGrade', 'categories'];

    public function __construct(private EventService $events) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(EventType::class)],
            'region' => ['nullable', 'string', 'max:5'],
            'category' => ['nullable', 'string', 'max:50'],
            'period' => ['nullable', Rule::in(['upcoming', 'past'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $period = $filters['period'] ?? null;

        return EventResource::collection(
            $this->events->visibleTo($this->user($request))->with(self::RELATIONS)
                ->search($filters['q'] ?? '')
                ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
                ->when($filters['region'] ?? null, fn ($query, $code) => $query->whereRelation('region', 'code', $code))
                ->when($filters['category'] ?? null, fn ($query, $name) => $query->whereRelation('categories', 'age_name', $name))
                ->when($period === 'upcoming', fn ($query) => $query->upcoming())
                ->when($period === 'past', fn ($query) => $query->where('ends_on', '<', Event::today()))
                ->orderBy('starts_on')->orderBy('id')->paginate($filters['per_page'] ?? 20)->withQueryString()
        );
    }

    public function show(Request $request, string $event): EventResource
    {
        return new EventResource($this->events->visibleTo($this->user($request))->with(self::RELATIONS)->findOrFail($event));
    }

    public function store(Request $request): JsonResponse
    {
        $event = $this->events->create($request->user(), $request->all());

        return (new EventResource($event->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /** status : « published » ou « cancelled », seul ; sinon les champs à modifier. */
    public function update(Request $request, Event $event): EventResource
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(['published', 'cancelled'])]])['status'] ?? null;
        $event = match ($status) {
            'published' => $this->events->publish($request->user(), $event),
            'cancelled' => $this->events->cancel($request->user(), $event, $request->string('reason')->toString()),
            default => $this->events->update($request->user(), $event, $request->all()),
        };

        return new EventResource($event->load(self::RELATIONS));
    }

    /** Réservé au président : accepted, et fee en FCFA. */
    public function categoryChange(Request $request, Event $event, CategoryChangeService $changes): EventResource
    {
        return new EventResource($changes->configure($request->user(), $event, $request->all())->load(self::RELATIONS));
    }

    private function user(Request $request): ?User
    {
        $user = $request->user('sanctum');

        return $user instanceof User ? $user : null;
    }
}
