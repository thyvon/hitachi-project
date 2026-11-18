<?php

namespace App\Contracts;

use App\Models\User;

interface RevokesUserTokens
{
    public function revokeAllFor(User $user): void;
}
