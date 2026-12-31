<?php

namespace App\Livewire\Federation;

use App\Livewire\SuggestsSearch;
use App\Models\AuditLog;
use App\Services\Federation\CsvExport;
use App\Services\Identity\AuditJournal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Title('Journal des actions')]
class Journal extends Component
{
    use SuggestsSearch;
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $type = '';

    #[Url(as: 'jours')]
    public string $days = '7';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function export(AuditJournal $journal): StreamedResponse
    {
        $rows = $this->filtered($journal)->lazy(500)->chunk(500)->flatMap(function ($logs) use ($journal) {
            $logs = $logs->collect()->values();
            $subjects = $journal->subjects($logs);

            return $logs->map(fn (AuditLog $log): array => [
                $log->created_at->tz('Africa/Douala')->format(__('d/m/Y H:i:s')), $log->actor->full_name ?? __('Système'), AuditJournal::label($log),
                $subjects[$log->id] ?? '', AuditJournal::type($log), $log->ip_address,
            ]);
        });

        return CsvExport::download('journal', [__('Date'), __('Acteur'), __('Action'), __('Objet'), __('Type'), __('Adresse IP')], $rows);
    }

    public function render(AuditJournal $journal): View
    {
        $logs = $this->filtered($journal)->paginate(20);

        return view('federation.journal', [
            'suggestions' => $this->suggestions(),
            'logs' => $logs,
            'subjects' => $journal->subjects($logs->getCollection()),
            'types' => array_map(__(...), AuditJournal::TYPES),
        ]);
    }

    /** @return Builder<AuditLog> */
    private function filtered(AuditJournal $journal): Builder
    {
        $this->authorize('view-audit');

        return $journal->search($this->search, $this->type, ctype_digit($this->days) ? min((int) $this->days, 3650) : null);
    }

    protected function suggest(string $term): iterable
    {
        return app(AuditJournal::class)->suggestions($this->filtered(app(AuditJournal::class)), $term);
    }
}
