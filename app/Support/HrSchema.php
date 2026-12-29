<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class HrSchema
{
    private const COLUMNS = [
        'hr_people' => [
            'id',
            'name',
            'kind',
            'phase',
            'email_key',
            'details',
            'revision',
            'owner',
            'created_at',
            'updated_at',
        ],
        'hr_entries' => [
            'id',
            'person_id',
            'kind',
            'state',
            'day',
            'attendance_day',
            'details',
            'actor',
            'created_at',
            'updated_at',
        ],
        'hr_documents' => [
            'id',
            'person_id',
            'kind',
            'reference',
            'day',
            'state',
            'path',
            'digest',
            'related_id',
            'actor',
            'created_at',
            'updated_at',
        ],
    ];

    public static function installed(): bool
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasColumns($table, $columns)) {
                return false;
            }
        }

        return true;
    }

    public static function install(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (Schema::hasTable($table) && ! Schema::hasColumns($table, $columns)) {
                Portal::error('An existing HR table has a different structure. Check the database before continuing. No table was replaced.');
            }
        }
        if (! Schema::hasTable('hr_people')) {
            Schema::create('hr_people', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150)->index();
                $t->string('kind', 20);
                $t->string('phase', 25)->index();
                $t->char('email_key', 64)->unique();
                $t->longText('details');
                $t->unsignedInteger('revision')->default(1);
                $t->foreignId('owner')->constrained('users');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('hr_entries')) {
            Schema::create('hr_entries', function (Blueprint $t) {
                $t->id();
                $t->foreignId('person_id')->constrained('hr_people');
                $t->string('kind', 25);
                $t->string('state', 25);
                $t->date('day');
                $t->date('attendance_day')->nullable();
                $t->unique(['person_id', 'attendance_day']);
                $t->index(['person_id', 'kind', 'day']);
                $t->longText('details');
                $t->foreignId('actor')->constrained('users');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('hr_documents')) {
            Schema::create('hr_documents', function (Blueprint $t) {
                $t->id();
                $t->foreignId('person_id')->constrained('hr_people');
                $t->string('kind', 25);
                $t->string('reference', 40)->unique();
                $t->date('day');
                $t->string('state', 25);
                $t->string('path')->unique();
                $t->char('digest', 64)->index();
                $t->foreignId('related_id')->nullable()->constrained('hr_documents');
                $t->foreignId('actor')->constrained('users');
                $t->timestamps();
            });
        }
    }
}
