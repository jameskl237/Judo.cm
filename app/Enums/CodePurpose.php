<?php

namespace App\Enums;

enum CodePurpose: string
{
    case Login = 'login';
    case PasswordReset = 'password_reset';
}
