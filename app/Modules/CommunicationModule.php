<?php

namespace App\Modules;

use App\Communication\SchemaSetup;
use App\Contracts\CredentialModule;
use App\Models\User;

final class CommunicationModule implements CredentialModule
{
    public function info(): array
    {
        return [
            'key' => 'communication',
            'name' => 'Communication Center',
            'icon' => 'mail',
            'version' => '1.0',
            'description' => 'Write, approve and track official email from your verified organization addresses.',
            'access' => 'Super Admins, authorized issuers and HR Managers within their roles',
            'features' => [
                [
                    'pen-line',
                    'Compose',
                    'Personalize messages, attach approved documents and preview before sending.',
                ],
                ['users', 'Correspondence', 'Track recruitment, internships, employment and credential messages.'],
                ['shield-check', 'Verification requests', 'Record decisions, review responses and keep a history.'],
                ['clock-3', 'Delivery', 'Schedule email, configure senders and monitor the database queue.'],
            ],
            'storage' => 'Uses private mail tables. Live delivery and automation start off. Set up and test the sending account first.',
        ];
    }

    public function allowed(User $user): bool
    {
        return $user->active && ($user->can('manage-modules') || ($user->role?->name === 'Authorized Issuer' && $user->allows('issue')) || ($user->role?->name === 'HR Manager' && $user->can('hr')));
    }

    public function installed(): bool
    {
        return SchemaSetup::ready();
    }

    public function install(): void
    {
        SchemaSetup::install();
    }

    public function routes(): void
    {
        require base_path('routes/communication.php');
    }
}
