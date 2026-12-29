<?php

namespace App\Contracts;

use App\Models\User;

interface CredentialModule
{
    /** Metadata is supplied by the reviewed application release. */
    public function info(): array;

    public function allowed(User $user): bool;

    public function installed(): bool;

    public function install(): void;

    /** Register relative URLs inside the authenticated, guarded group. */
    public function routes(): void;
}
