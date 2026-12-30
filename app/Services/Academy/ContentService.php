<?php

namespace App\Services\Academy;

use App\Enums\ContentState;
use App\Enums\ContentTheme;
use App\Models\LearningContent;
use App\Models\User;
use App\Models\VideoUpload;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Contenus techniques (ACA-01 à ACA-03) : l'auteur écrit et envoie, le staff technique valide, le public lit.
 * Rien ne change en ligne sans validation : modifier un contenu publié le retire jusqu'à la suivante.
 */
class ContentService
{
    public function __construct(private AccessService $access, private AuditLogger $audit, private NotificationService $notifications) {}

    /**
     * Contenus publics, du plus récent au plus ancien. Un grade montre aussi ce qui vaut pour tous les grades.
     *
     * @param  array{grade?: ?string, theme?: ?string, type?: ?string, q?: ?string}  $filters
     * @return Builder<LearningContent>
     */
    public function published(array $filters = []): Builder
    {
        return LearningContent::with(['author', 'grade'])->where('state', ContentState::Published)
            ->when($filters['grade'] ?? null, fn (Builder $query, string $id) => $query->where(fn (Builder $query) => $query->where('grade_id', $id)->orWhereNull('grade_id')))
            ->when($filters['theme'] ?? null, fn (Builder $query, string $theme) => $query->where('theme', $theme))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->search((string) ($filters['q'] ?? ''))->latest('published_at')->latest('id');
    }

    /** @return Builder<LearningContent> */
    public function own(User $actor): Builder
    {
        $this->authorizeWriting($actor);

        return LearningContent::with(['author', 'grade'])->where('author_id', $actor->id)->latest('updated_at')->latest('id');
    }

    /** Du plus ancien au plus récent, sans les siens. @return Builder<LearningContent> */
    public function toReview(User $actor): Builder
    {
        $this->authorizeReview($actor);

        return LearningContent::with(['author', 'grade'])->where('state', ContentState::Submitted)->whereNot('author_id', $actor->id)->oldest('submitted_at')->oldest('id');
    }

    /** Publié, il est à tous ; sinon à son auteur et à ceux qui valident. Un brouillon reste à son auteur. */
    public function canSee(?User $user, LearningContent $content): bool
    {
        return $content->isPublished() || ($user !== null && $this->access->canWriteContents($user)
            && ($content->author_id === $user->id || ($content->state === ContentState::Submitted && $this->access->canReviewContents($user))));
    }

    public function canReview(?User $user, LearningContent $content): bool
    {
        return $user !== null && $content->author_id !== $user->id && $this->access->canReviewContents($user);
    }

    /** @param array<string, mixed> $input title, description, theme et grade_id, vide pour tous les grades */
    public function save(User $actor, ?LearningContent $content, array $input): LearningContent
    {
        $content ? $this->authorizeAuthor($actor, $content) : $this->authorizeWriting($actor);
        $input = array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : $value, $input);
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:150'], 'description' => ['required', 'string', 'max:5000'], 'theme' => ['required', Rule::enum(ContentTheme::class)],
            'grade_id' => ['nullable', 'string', Rule::exists('grades', 'id')->where(fn ($query) => $query->where('active', true)->when($content?->grade_id, fn ($query, string $id) => $query->orWhere('id', $id)))],
        ], [], ['title' => __('titre'), 'description' => __('description'), 'theme' => __('thème'), 'grade_id' => __('grade')])->validate();

        return DB::transaction(function () use ($actor, $content, $data): LearningContent {
            $new = $content === null;
            $content = $new ? (new LearningContent)->forceFill(['author_id' => $actor->id, 'state' => ContentState::Draft]) : LearningContent::lockForUpdate()->findOrFail($content->id);
            $content->forceFill(['title' => trim($data['title']), 'description' => trim($data['description']), 'theme' => $data['theme'], 'grade_id' => $data['grade_id'] ?? null]);

            if ($content->isDirty()) {
                $this->backToDraft($content);
                $content->save();
                $this->audit->record($new ? 'contenu.creation' : 'contenu.modification', $actor, $content);
            }

            return $content;
        });
    }

    public function submit(User $actor, LearningContent $content): void
    {
        $this->authorizeAuthor($actor, $content);

        DB::transaction(function () use ($actor, $content) {
            $content = LearningContent::lockForUpdate()->findOrFail($content->id);

            if (! in_array($content->state, [ContentState::Draft, ContentState::Returned], true)) {
                $this->refuse(__('Ce contenu est déjà envoyé.'));
            }

            if ($content->file === null) {
                $this->refuse(__('Envoyez d\'abord la vidéo ou le document.'));
            }

            $content->forceFill(['state' => ContentState::Submitted, 'submitted_at' => now(), 'return_reason' => null])->save();
            $this->audit->record('contenu.soumission', $actor, $content);
            $this->notifications->toContentReviewers(new InAppNotification(
                Phrase::of('Contenu à valider'), Phrase::of('« :title », de :name.', ['title' => $content->title, 'name' => $actor->full_name]), 'book', route('academy.show', $content, absolute: false),
            ), $actor);
        });
    }

    public function publish(User $actor, LearningContent $content): void
    {
        $this->review($actor, $content, [ContentState::Submitted], function (LearningContent $content) use ($actor) {
            $content->forceFill(['state' => ContentState::Published, 'published_at' => now(), 'reviewed_by_id' => $actor->id])->save();
            $this->audit->record('contenu.publication', $actor, $content);
            $content->author->notify(new InAppNotification(
                Phrase::of('Contenu publié'), Phrase::of('« :title » est en ligne.', ['title' => $content->title]), 'book', route('academy.show', $content, absolute: false),
            ));
        });
    }

    /** Avant ou après la publication : le contenu n'est plus visible du public. */
    public function sendBack(User $actor, LearningContent $content, ?string $reason): void
    {
        $this->authorizeReviewOf($actor, $content);
        ['reason' => $reason] = Validator::make(['reason' => trim((string) $reason)], ['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => __('motif')])->validate();

        $this->review($actor, $content, [ContentState::Submitted, ContentState::Published], function (LearningContent $content) use ($actor, $reason) {
            $content->forceFill(['state' => ContentState::Returned, 'published_at' => null, 'return_reason' => $reason, 'reviewed_by_id' => $actor->id])->save();
            $this->audit->record('contenu.renvoi', $actor, $content, ['raison' => $reason]);
            $content->author->notify(new InAppNotification(
                Phrase::of('Contenu à corriger'), Phrase::of('« :title » : :reason', ['title' => $content->title, 'reason' => $reason]), 'book', route('academy.edit', $content, absolute: false),
            ));
        });
    }

    public function delete(User $actor, LearningContent $content): void
    {
        $this->authorizeAuthor($actor, $content);

        DB::transaction(function () use ($actor, $content) {
            $content = LearningContent::lockForUpdate()->findOrFail($content->id);
            $content->uploads()->get()->each(fn (VideoUpload $upload) => $upload->discard());
            $this->audit->record('contenu.suppression', $actor, null, ['titre' => $content->title]);
            $content->delete();

            if ($content->file !== null) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($content->file));
            }
        });
    }

    /** Un contenu changé doit être validé de nouveau. */
    public function backToDraft(LearningContent $content): void
    {
        $content->forceFill(['state' => ContentState::Draft, 'published_at' => null, 'submitted_at' => null]);
    }

    public function authorizeAuthor(User $actor, LearningContent $content): void
    {
        $this->authorizeWriting($actor);
        throw_unless($content->author_id === $actor->id, AuthorizationException::class, __('Seul son auteur modifie ce contenu.'));
    }

    /** @param list<ContentState> $from */
    private function review(User $actor, LearningContent $content, array $from, callable $decide): void
    {
        $this->authorizeReviewOf($actor, $content);

        DB::transaction(function () use ($content, $from, $decide) {
            $content = LearningContent::with('author')->lockForUpdate()->findOrFail($content->id);

            if (! in_array($content->state, $from, true)) {
                $this->refuse(__('Ce contenu a changé entre-temps. Rechargez la page.'));
            }

            $decide($content);
        });
    }

    private function authorizeWriting(User $actor): void
    {
        throw_unless($this->access->canWriteContents($actor), AuthorizationException::class, __('Seuls les experts et le staff technique publient des contenus.'));
    }

    private function authorizeReview(User $actor): void
    {
        throw_unless($this->access->canReviewContents($actor), AuthorizationException::class, __('Seul le staff technique valide un contenu.'));
    }

    private function authorizeReviewOf(User $actor, LearningContent $content): void
    {
        $this->authorizeReview($actor);
        throw_if($content->author_id === $actor->id, AuthorizationException::class, __('Une autre personne doit valider votre contenu.'));
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['content' => $message]);
    }
}
