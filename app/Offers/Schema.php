<?php

namespace App\Offers;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema as Tables;

final class Schema
{
    public const TABLES = ['hr_offer_copies', 'hr_offer_signatures', 'hr_offer_events', 'hr_offers'];

    public static function ready(): bool
    {
        foreach (self::TABLES as $t) {
            if (! Tables::hasTable($t)) {
                return false;
            }
        }

        return true;
    }

    public static function install(): void
    {
        if (! Tables::hasTable('hr_offers')) {
            Tables::create('hr_offers', function (Blueprint $t) {
                $t->foreignId('id')->primary()->constrained('hr_documents');
                $t->unsignedInteger('version');
                $t->longText('snapshot');
                $t->text('placement')->nullable();
                $t->foreignId('approver')->nullable()->constrained('users');
                $t->string('sender')->nullable();
                $t->string('mailbox')->nullable();
                $t->char('token_hash', 64)->nullable()->unique();
                $t->timestamp('expires')->nullable()->index();
                $t->unsignedInteger('generation')->default(0);
                $t->string('otp')->nullable();
                $t->timestamp('otp_until')->nullable();
                $t->char('challenge', 64)->nullable();
                $t->unsignedSmallInteger('attempts')->default(0);
            });
        }
        if (! Tables::hasTable('hr_offer_events')) {
            Tables::create('hr_offer_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('offer')->constrained('hr_offers');
                $t->index(['offer', 'id']);
                $t->string('event');
                $t->foreignId('actor')->nullable()->constrained('users');
                $t->text('detail')->nullable();
                $t->timestamp('created_at');
            });
        }
        if (! Tables::hasTable('hr_offer_signatures')) {
            Tables::create('hr_offer_signatures', function (Blueprint $t) {
                $t->foreignId('offer')->primary()->constrained('hr_offers');
                $t->longText('sealed');
                $t->char('digest', 64);
                $t->text('consent');
                $t->timestamp('signed_at');
            });
        }
        if (! Tables::hasTable('hr_offer_copies')) {
            Tables::create('hr_offer_copies', function (Blueprint $t) {
                $t->id();
                $t->foreignId('offer')->constrained('hr_offer_signatures', 'offer');
                $t->string('party', 15);
                $t->unique(['offer', 'party']);
                $t->string('state', 20)->index();
                $t->unsignedSmallInteger('attempts')->default(0);
                $t->timestamp('updated_at');
            });
        }
    }
}
