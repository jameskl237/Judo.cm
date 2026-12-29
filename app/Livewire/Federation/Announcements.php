<?php

namespace App\Livewire\Federation;

use App\Enums\Audience;
use App\Enums\ReferenceList;
use App\Models\Announcement;
use App\Services\Federation\AnnouncementService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Annonces')]
class Announcements extends Component
{
    use WithPagination;

    /** @var list<string> */
    public array $audiences = ['clubs'];

    public string $region_id = '';

    public string $title = '';

    public string $body = '';

    public bool $by_email = false;

    public function send(AnnouncementService $announcements): void
    {
        $this->resetErrorBag();
        $announcement = $announcements->send(Auth::user(), $this->only(['audiences', 'region_id', 'title', 'body', 'by_email']));
        $this->reset();
        $this->resetPage();
        session()->flash('status', __('Annonce envoyée à :recipients_count :choice', ['recipients_count' => $announcement->recipients_count, 'choice' => $announcement->recipients_count > 1 ? __('comptes.') : __('compte.')]));
    }

    public function render(AnnouncementService $announcements, SettingsService $settings): View
    {
        $this->authorize('send-announcements');
        $audiences = array_values(array_filter(array_map(Audience::tryFrom(...), array_filter($this->audiences, is_string(...)))));

        return view('federation.announcements', [
            'options' => Audience::cases(),
            'regions' => $settings->entries(ReferenceList::Regions, onlyActive: true),
            'recipients' => $audiences ? $announcements->recipients($audiences, $this->region_id ?: null)->count() : 0,
            'sent' => Announcement::with('region')->latest()->latest('id')->paginate(6),
            'maxBody' => AnnouncementService::MAX_BODY,
        ]);
    }
}
