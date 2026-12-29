<?php

namespace App\Livewire\Licences;

use App\Models\Licence;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Contrôle sur place par numéro, quand le QR code ne peut pas être scanné. */
#[Title('Vérifier une licence')]
class VerifyLicence extends Component
{
    public string $number = '';

    public ?string $checked = null;

    public function check(): void
    {
        $this->validate(['number' => ['required', 'string', 'max:20']], attributes: ['number' => __('numéro de licence')]);
        $this->checked = Str::upper(trim($this->number));
    }

    public function render(): View
    {
        $this->authorize('verify-licences');

        return view('licences.verify-form', [
            'licence' => $this->checked === null ? null : Licence::with(['season', 'club.region', 'athlete.grade', 'athlete.weightCategory', 'user'])
                ->firstWhere('number', $this->checked),
        ]);
    }
}
