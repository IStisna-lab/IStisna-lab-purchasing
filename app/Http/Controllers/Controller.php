<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function escapeLikeWildcard(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
