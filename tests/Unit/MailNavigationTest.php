<?php

namespace Tests\Unit;

use App\Communication\MailNavigation;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

final class MailNavigationTest extends TestCase
{
    public function test_request_detail_and_role_specific_tabs(): void
    {
        $request = Request::create('/admin/communication/requests/25');
        $tabs = MailNavigation::tabs($request, true);
        self::assertSame(['Verification'], array_column(array_filter($tabs, fn ($tab) => $tab['active']), 'label'));
        $labels = array_column(MailNavigation::tabs($request, false), 'label');
        self::assertNotContains('Verification', $labels);
        self::assertNotContains('Email templates', $labels);
    }

    public function test_history_filters_have_one_selected_tab(): void
    {
        foreach ([
            'Draft' => 'Drafts',
            'sent' => 'Sent emails',
            'scheduled' => 'Scheduled emails',
            'Failed' => 'Delivery logs',
        ] as $state => $label) {
            $request = Request::create('/admin/communication/history', 'GET', ['state' => $state]);
            $tabs = MailNavigation::tabs($request, true);
            self::assertSame([$label], array_column(array_filter($tabs, fn ($tab) => $tab['active']), 'label'));
        }
    }
}
