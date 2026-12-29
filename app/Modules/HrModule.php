<?php

namespace App\Modules;

use App\Contracts\CredentialModule;
use App\Models\User;
use App\Support\HrSchema;

final class HrModule implements CredentialModule
{
    public function info(): array
    {
        return [
            'key' => 'hr',
            'name' => 'HR workspace',
            'icon' => 'users',
            'version' => '1.2',
            'description' => 'Manage interns and employees from their first offer to their last day.',
            'access' => 'Super Admins and HR Managers',
            'features' => [
                ['users', 'All profiles', 'Find people, assign HR contacts and manage the HR team.'],
                [
                    'file-text',
                    'Private documents',
                    'Prepare A4 offer and experience letters. Save signed NDAs and offer responses.',
                ],
                ['calendar-days', 'Daily work', 'Record attendance, assign tasks and review performance.'],
                [
                    'award',
                    'Joining and leaving',
                    'Track onboarding and exit tasks. Send selected details for certificate review.',
                ],
            ],
            'storage' => 'HR stores private profiles, assignments and documents separately from public credential verification.',
        ];
    }

    public function allowed(User $user): bool
    {
        return $user->active && in_array($user->role?->name, ['Super Admin', 'HR Manager'], true);
    }

    public function installed(): bool
    {
        return HrSchema::installed();
    }

    public function install(): void
    {
        HrSchema::install();
    }

    public function routes(): void
    {
        require base_path('routes/hr.php');
    }
}
