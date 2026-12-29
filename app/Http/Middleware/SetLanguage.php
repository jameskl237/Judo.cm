<?php

namespace App\Http\Middleware;

use App\Enums\Language;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Langue de la page : le choix fait sur cet appareil, sinon celui du compte, sinon le français. */
class SetLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $cookie = $request->cookie(Language::COOKIE);
        $language = (is_string($cookie) ? Language::tryFrom($cookie) : null)
            ?? Language::tryFrom((string) $request->user()?->locale)
            ?? Language::French;
        app()->setLocale($language->value);

        return $next($request);
    }
}
