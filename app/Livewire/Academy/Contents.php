<?php

namespace App\Livewire\Academy;

use App\Enums\ContentTheme;
use App\Enums\ContentType;
use App\Enums\ReferenceList;
use App\Services\Academy\ContentService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Contenus techniques par grade, thème et type (ACA-02), ouverts à tous. */
#[Layout('layouts.public')]
#[Title('Académie')]
class Contents extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $grade = '';

    #[Url]
    public string $theme = '';

    #[Url]
    public string $type = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(ContentService $contents, SettingsService $settings): View
    {
        return view('academy.contents', [
            'contents' => $contents->published(['grade' => $this->grade, 'theme' => $this->theme, 'type' => $this->type, 'q' => $this->search])->paginate(12),
            'grades' => $settings->entries(ReferenceList::Grades, onlyActive: true),
            'themes' => ContentTheme::cases(),
            'types' => ContentType::cases(),
            'filtered' => $this->search !== '' || $this->grade !== '' || $this->theme !== '' || $this->type !== '',
        ]);
    }
}
