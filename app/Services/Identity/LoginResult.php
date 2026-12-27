<?php

namespace App\Services\Identity;

use App\Models\User;

final readonly class LoginResult
{
    /** Si $challengeId est renseigné, un code envoyé par e-mail est encore attendu. */
    public function __construct(public User $user, public ?string $challengeId = null) {}
}
