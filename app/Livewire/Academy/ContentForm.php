<?php

namespace App\Livewire\Academy;

use App\Enums\ContentTheme;
use App\Enums\ReferenceList;
use App\Models\Grade;
use App\Models\LearningContent;
use App\Services\Academy\ContentService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Écrire un contenu, envoyer son fichier (resources/js/upload.js), puis le donner à valider (ACA-01, ACA-03). */
class ContentForm extends Component
{
    private const FIELDS = ['title', 'description', 'theme', 'grade_id'];

    #[Locked]
    public ?string $contentId = null;

    public string $title = '';

    public string $description = '';

    public string $theme = '';

    public string $grade_id = '';

    public function mount(ContentService $contents, ?LearningContent $content = null): void
    {
        if ($content?->exists) {
            $contents->authorizeAuthor(Auth::user(), $content);
            $this->contentId = $content->id;
            $this->fill(['title' => $content->title, 'description' => $content->description, 'theme' => $content->theme->value, 'grade_id' => (string) $content->grade_id]);
        }
    }

    public function save(ContentService $contents): void
    {
        $this->store($contents);
        session()->flash('status', __('Contenu enregistré.'));
        $this->redirectRoute('academy.edit', $this->contentId);
    }

    /** Enregistre aussi ce qui vient d'être écrit. */
    public function submit(ContentService $contents): void
    {
        $contents->submit(Auth::user(), $this->store($contents));
        session()->flash('status', __('Contenu envoyé au staff technique. Vous serez prévenu de sa décision.'));
        $this->redirectRoute('academy.manage', ['vue' => 'mes-contenus']);
    }

    public function delete(ContentService $contents): void
    {
        $contents->delete(Auth::user(), LearningContent::findOrFail($this->contentId));
        session()->flash('status', __('Contenu supprimé.'));
        $this->redirectRoute('academy.manage', ['vue' => 'mes-contenus']);
    }

    public function render(SettingsService $settings): View
    {
        $content = $this->contentId ? LearningContent::findOrFail($this->contentId) : null;

        return view('academy.content-form', [
            'content' => $content,
            'themes' => ContentTheme::cases(),
            'grades' => $settings->entries(ReferenceList::Grades)->filter(fn (Grade $grade): bool => $grade->active || $grade->id === $content?->grade_id),
        ])->title($content ? __('Modifier le contenu') : __('Nouveau contenu'));
    }

    private function store(ContentService $contents): LearningContent
    {
        $this->resetErrorBag();
        $content = $contents->save(Auth::user(), $this->contentId ? LearningContent::findOrFail($this->contentId) : null, $this->only(self::FIELDS));
        $this->contentId = $content->id;

        return $content;
    }
}
