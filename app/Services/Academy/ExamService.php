<?php

namespace App\Services\Academy;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\ExamItemKind;
use App\Models\Event;
use App\Models\ExamGrade;
use App\Models\Grade;
use App\Models\User;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Canevas d'un passage de DAN (ACA-04) : les DAN ouverts, leurs pièces, leurs épreuves et leurs conditions. */
class ExamService
{
    /** Âge et mois dans le grade précédent, du 1er au 8e dan. Provisoires : la fédération doit les confirmer. */
    private const DEFAULTS = [[15, 12], [17, 24], [20, 36], [24, 48], [29, 60], [35, 72], [42, 84], [50, 96]];

    private const DOCUMENTS = ['Pièce d\'identité', 'Certificat médical', 'Justificatif du grade actuel'];

    private const TRIALS = ['Kata', 'Techniques debout', 'Techniques au sol'];

    public function __construct(private AccessService $access, private AuditLogger $audit) {}

    /** Passages publiés, le prochain d'abord. @return Builder<Event> */
    public function exams(): Builder
    {
        return Event::public()->where(['type' => EventType::DanExam, 'status' => EventStatus::Published])->orderBy('starts_on')->orderBy('id');
    }

    /** Du plus petit au plus grand DAN. @return Collection<int, ExamGrade> */
    public function grades(Event $event): Collection
    {
        return ExamGrade::with(['grade', 'items', 'event'])->withCount('candidates')->where('event_id', $event->id)->get()->sortBy('grade.position')->values();
    }

    /** Les DAN de la liste des grades, réglée par l'administrateur. @return Collection<int, Grade> */
    public function dans(): Collection
    {
        return Grade::where('active', true)->where('name', 'like', '% dan')->orderBy('position')->get();
    }

    /** Conditions proposées : celles du dernier passage pour ce DAN, sinon des valeurs provisoires. @return array{min_age: int, min_months: int, documents: list<string>, trials: list<string>} */
    public function suggestion(Grade $grade): array
    {
        if ($last = ExamGrade::with('items')->where('grade_id', $grade->id)->latest('id')->first()) {
            return ['min_age' => $last->min_age, 'min_months' => $last->min_months, 'documents' => $last->documents()->pluck('name')->all(), 'trials' => $last->trials()->pluck('name')->all()];
        }

        $rank = (int) $this->dans()->search(fn (Grade $dan): bool => $dan->is($grade));
        [$age, $months] = self::DEFAULTS[min($rank, count(self::DEFAULTS) - 1)];

        return ['min_age' => $age, 'min_months' => $months, 'documents' => self::DOCUMENTS, 'trials' => self::TRIALS];
    }

    /**
     * Ouvre un DAN ou change ses conditions, tant que personne n'y est inscrit.
     *
     * @param  array<string, mixed>  $input  min_age, min_months, documents et trials, un par ligne ou en liste
     */
    public function configure(User $actor, Event $event, Grade $grade, array $input): ExamGrade
    {
        $this->authorize($actor);
        $names = fn (mixed $value): array => collect(is_array($value) ? $value : preg_split('/\R/', (string) $value))
            ->map(fn (mixed $name): string => Str::squish((string) $name))->filter()->unique(fn (string $name): string => Str::lower($name))->values()->all();
        $data = Validator::make([...$input, 'documents' => $names($input['documents'] ?? []), 'trials' => $names($input['trials'] ?? [])], [
            'min_age' => ['required', 'integer', 'between:5,99'], 'min_months' => ['required', 'integer', 'between:0,240'],
            'documents' => ['array', 'max:15'], 'documents.*' => ['string', 'max:100'], 'trials' => ['required', 'array', 'max:15'], 'trials.*' => ['string', 'max:100'],
        ], ['trials.required' => __('Indiquez au moins une épreuve.')], [
            'min_age' => __('âge minimum'), 'min_months' => __('ancienneté'), 'documents' => __('pièces'), 'documents.*' => __('pièce'), 'trials' => __('épreuves'), 'trials.*' => __('épreuve'),
        ])->validate();

        return DB::transaction(function () use ($actor, $event, $grade, $data): ExamGrade {
            $event = $this->lock($event);

            if (! $this->dans()->contains($grade)) {
                throw ValidationException::withMessages(['grade' => __('Ce grade ne se passe pas dans un passage de DAN.')]);
            }

            $exam = ExamGrade::where(['event_id' => $event->id, 'grade_id' => $grade->id])->first() ?? (new ExamGrade)->forceFill(['event_id' => $event->id, 'grade_id' => $grade->id]);
            $this->assertUnused($exam);
            $exam->forceFill(['min_age' => $data['min_age'], 'min_months' => $data['min_months']])->save();
            $exam->items()->delete();

            foreach ([[ExamItemKind::Document, $data['documents']], [ExamItemKind::Trial, $data['trials']]] as [$kind, $list]) {
                foreach ($list as $position => $name) {
                    $exam->items()->make()->forceFill(['kind' => $kind, 'name' => $name, 'position' => $position])->save();
                }
            }

            $this->audit->record('passage.conditions', $actor, $event, ['dan' => $grade->name, ...$data]);

            return $exam;
        });
    }

    public function close(User $actor, ExamGrade $exam): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $exam) {
            $event = $this->lock($exam->event);
            $this->assertUnused($exam);
            $exam->delete();
            $this->audit->record('passage.fermeture', $actor, $event, ['dan' => $exam->grade->name]);
        });
    }

    private function lock(Event $event): Event
    {
        $event = Event::lockForUpdate()->findOrFail($event->id);

        if ($event->type !== EventType::DanExam || $event->status !== EventStatus::Published || $event->isOver()) {
            throw ValidationException::withMessages(['grade' => __('Ce passage n\'est pas publié, ou il est annulé ou terminé.')]);
        }

        return $event;
    }

    /** Les règles ne changent plus pour ceux qui ont déjà un dossier, même retiré. */
    private function assertUnused(ExamGrade $exam): void
    {
        if ($exam->exists && $exam->candidates()->exists()) {
            throw ValidationException::withMessages(['grade' => __('Un candidat a déjà un dossier pour ce DAN : ses conditions ne changent plus.')]);
        }
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageExams($actor), AuthorizationException::class, __('Seul le staff technique règle un passage de DAN.'));
    }
}
