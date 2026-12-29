<?php

namespace App\Http\Controllers;

use App\Enums\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/** Changement de langue depuis n'importe quelle page. */
class LanguageController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['language' => ['required', Rule::enum(Language::class)], 'back' => ['nullable', 'string', 'max:2000']]);
        Cookie::queue(Language::COOKIE, $data['language'], 365 * 24 * 60);
        // Les e-mails et les autres appareils suivent aussi ce choix.
        $request->user()?->forceFill(['locale' => $data['language']])->save();
        $back = $data['back'] ?? '/';

        // Seulement une adresse de ce site.
        return redirect(preg_match('~^/(?![/\\\\])[^\\\\\s]*$~', $back) ? url($back) : url('/'));
    }
}
