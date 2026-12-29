<?php

namespace App\Communication;

use Illuminate\Http\Request;

final class MailNavigation
{
    public static function tabs(Request $request, bool $canManage): array
    {
        $tabs = [
            '' => ['Overview', 'layout-dashboard'],
            '/history?state=sent' => ['Sent emails', 'send'],
            '/history?state=Draft' => ['Drafts', 'file-text'],
            '/history?state=scheduled' => ['Scheduled emails', 'clock-3'],
            '/history' => ['Delivery logs', 'list-filter'],
            '/workflows' => ['Workflows', 'arrow-right'],
        ];
        if ($canManage) {
            $tabs['/requests'] = ['Verification', 'shield-check'];
            $tabs['/settings/templates'] = ['Email templates', 'mail'];
        }

        $activePath = self::activePath($request);
        $links = [];
        foreach ($tabs as $path => [$label, $icon]) {
            $links[] = [
                'path' => $path,
                'label' => $label,
                'icon' => $icon,
                'active' => $path === $activePath,
            ];
        }

        return $links;
    }

    private static function activePath(Request $request): string
    {
        if ($request->is('*/history')) {
            $state = $request->input('state');

            return match ($state) {
                'sent', 'Draft', 'scheduled' => '/history?state='.$state,
                default => '/history',
            };
        }
        if ($request->is('*/requests/*')) {
            return '/requests';
        }

        return substr($request->path(), strlen(Hub::BASE));
    }
}
