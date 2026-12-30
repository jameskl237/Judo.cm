<?php

namespace App\Models;

use App\Enums\ContentState;
use App\Enums\ContentTheme;
use App\Enums\ContentType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Contenu technique d'un expert. Aucun champ en affectation de masse : tout passe par ContentService. */
class LearningContent extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['theme' => ContentTheme::class, 'type' => ContentType::class, 'state' => ContentState::class, 'submitted_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return HasMany<VideoUpload, $this> */
    public function uploads(): HasMany
    {
        return $this->hasMany(VideoUpload::class);
    }

    public function isPublished(): bool
    {
        return $this->state === ContentState::Published;
    }

    /** Fichier privé : LearningContentController vérifie qui le lit. */
    public function path(): string
    {
        return Storage::disk('local')->path((string) $this->file);
    }

    /** @param Builder<LearningContent> $query */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        foreach (array_filter(explode(' ', Str::squish($term)), fn (string $word): bool => $word !== '') as $word) {
            $query->whereAny(['title', 'description'], 'like', '%'.addcslashes($word, '%_\\').'%');
        }
    }

    /** @return Attribute<string, never> */
    protected function gradeLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->grade ? __($this->grade->name) : __('Tous les grades'));
    }

    /** Change avec le fichier : le navigateur ne montre jamais l'ancien. @return Attribute<?string, never> */
    protected function fileUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->file ? route('academy.file', ['content' => $this->id, 'v' => substr(md5($this->file), 0, 8)]) : null);
    }
}
