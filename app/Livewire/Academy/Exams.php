<?php

namespace App\Livewire\Academy;

use App\Models\Event;
use App\Services\Academy\ExamService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Les prochains passages de DAN, pour le staff, les clubs et les athlètes. */
#[Title('Passages de DAN')]
class Exams extends Component
{
    public function render(ExamService $exams): View
    {
        $this->authorize('view-exams');

        return view('academy.exams', [
            'exams' => $exams->exams()->upcoming()->get()->map(fn (Event $event): array => ['event' => $event, 'grades' => $exams->grades($event)]),
        ]);
    }
}
