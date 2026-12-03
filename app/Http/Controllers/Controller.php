<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    protected function currentUser(): ?User
    {
        /** @var ?User $user */
        $user = Auth::user();

        return $user;
    }

    protected function escapeLikeWildcard(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
