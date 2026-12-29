<?php

namespace App\Contracts;

use App\Models\User;

interface CredentialModule
{
    // release metadata
    public function info(): array;

    public function allowed(User $user): bool;

    public function installed(): bool;

    public function install(): void;

    // relative routes inside the protected group
    public function routes(): void;
}
