<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HrContacts
{
    public const ROLES = ['HR Manager', 'Super Admin'];

    private const TABLES = [
        'hr_contacts' => ['id', 'name', 'user_id', 'active', 'details', 'revision', 'created_at', 'updated_at'],
        'hr_contact_assignments' => ['person_id', 'contact_id'],
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('hr_contacts') && Schema::hasTable('hr_contact_assignments');
    }

    public static function install(): void
    {
        Cache::lock('hr-profile-setup', 60)->block(5, function () {
            foreach (self::TABLES as $table => $columns) {
                if (Schema::hasTable($table) && ! Schema::hasColumns($table, $columns)) {
                    Portal::error('The HR profile tables do not match this version. Check the database before proceeding.');
                }
            }
            if (! Schema::hasTable('hr_contacts')) {
                Schema::create('hr_contacts', function (Blueprint $t) {
                    $t->id();
                    $t->string('name', 150)->index();
                    $t->foreignId('user_id')->nullable()->unique()->constrained('users');
                    $t->boolean('active')->default(true);
                    $t->longText('details');
                    $t->unsignedInteger('revision')->default(1);
                    $t->timestamps();
                });
            }
            if (! Schema::hasTable('hr_contact_assignments')) {
                Schema::create('hr_contact_assignments', function (Blueprint $t) {
                    $t->foreignId('person_id')->primary()->constrained('hr_people');
                    $t->foreignId('contact_id')->index()->constrained('hr_contacts');
                });
            }
        });
    }

    public static function accounts()
    {
        return DB::table('users as u')->join('roles as r', 'u.role_id', '=', 'r.id')
            ->whereIn('r.name', self::ROLES)->where('u.active', true);
    }

    public static function available()
    {
        return DB::table('hr_contacts as h')->where('h.active', true)
            ->where(fn ($q) => $q->whereNull('h.user_id')->orWhereIn('h.user_id', self::accounts()->select('u.id')));
    }

    public static function options(): array
    {
        return self::ready() ? self::available()->orderBy('name')->pluck('name', 'id')->all() : [];
    }

    public static function current(int $person): ?object
    {
        if (! self::ready()) {
            return null;
        }

        return DB::table('hr_contact_assignments as a')->join('hr_contacts as h', 'h.id', '=', 'a.contact_id')
            ->where('a.person_id', $person)->first(['h.id', 'h.name']);
    }

    public static function assign(int $person, ?int $contact): void
    {
        if (! self::ready()) {
            if ($contact !== null) {
                Portal::error('Ask a Super Admin to enable HR profiles first.');
            }

            return;
        }
        $q = DB::table('hr_contact_assignments')->where('person_id', $person);
        $old = (clone $q)->lockForUpdate()->value('contact_id');
        if ($contact === $old) {
            return;
        }
        if ($contact === null) {
            $q->delete();
        } else {
            if (! self::available()->where('h.id', $contact)->lockForUpdate()->first()) {
                Portal::error('Choose an active HR contact.');
            }
            DB::table('hr_contact_assignments')->updateOrInsert(['person_id' => $person], ['contact_id' => $contact]);
        }
        Portal::audit('Changed HR contact', 'Person '.$person.' / '.($old ?? 'none').' to '.($contact ?? 'none'));
    }
}
