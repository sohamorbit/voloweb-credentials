<?php

namespace App\Communication;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SchemaSetup
{
    public const TABLES = [
        'com_senders',
        'com_accounts',
        'com_templates',
        'com_signatures',
        'com_requests',
        'com_messages',
        'com_events',
        'com_steps',
    ];

    public static function ready(): bool
    {
        return DB::table('settings')->where('key', 'communication.schema')->value('value') === '1';
    }

    public static function install(): void
    {
        $make = function ($name, $columns) {
            if (! Schema::hasTable($name)) {
                Schema::create($name, function (Blueprint $t) use ($columns) {
                    $columns($t);
                    $t->timestamps();
                });
            }
        };
        $make('com_senders', function ($t) {
            $t->string('code', 32)->primary();
            $t->string('name', 120);
            $t->string('email', 190)->unique();
            $t->string('reply', 190);
            $t->string('account', 32)->default('global');
            $t->string('challenge')->nullable();
            $t->timestamp('expires')->nullable();
            $t->timestamp('verified')->nullable();
            $t->timestamp('tested')->nullable();
            $t->foreignId('authorized_by')->nullable()->constrained('users');
        });
        $make('com_accounts', function ($t) {
            $t->string('code', 32)->primary();
            $t->longText('secret');
            $t->string('state', 50)->default('Untested');
            $t->timestamp('checked')->nullable();
        });
        $make('com_templates', function ($t) {
            $t->string('code', 50)->primary();
            $t->string('category', 32)->index();
            $t->string('name', 120);
            $t->string('sender', 32);
            $t->string('subject');
            $t->text('body');
            $t->boolean('attach')->default(false);
            $t->boolean('automate')->default(false);
        });
        $make('com_signatures', function ($t) {
            $t->id();
            $t->string('sender', 32)->index();
            $t->string('label', 100);
            $t->text('body');
            $t->boolean('preferred')->default(false);
            $t->unique(['sender', 'label']);
        });
        $make('com_requests', function ($t) {
            $t->id();
            $t->string('organization', 160);
            $t->string('requester', 130);
            $t->string('email', 190);
            $t->string('holder', 150);
            $t->string('number', 55)->index();
            $t->string('kind', 40);
            $t->date('requested');
            $t->string('state', 35)->index();
            $t->text('notes')->nullable();
            $t->foreignId('actor')->constrained('users');
            $t->unsignedInteger('revision')->default(1);
        });
        $make('com_messages', function ($t) {
            $t->id();
            $t->uuid('nonce')->unique();
            $t->foreignId('actor')->constrained('users');
            $t->foreignId('approver')->nullable()->constrained('users');
            $t->string('category', 32)->index();
            $t->string('template', 50)->nullable();
            $t->string('sender', 32);
            $t->string('from_email', 190);
            $t->string('recipient', 190)->nullable();
            $t->string('subject')->nullable();
            $t->string('target', 80)->nullable()->index();
            $t->foreignId('request_id')->nullable()->constrained('com_requests');
            $t->foreignId('version_id')->nullable()->constrained('credential_versions');
            $t->unsignedBigInteger('document_id')->nullable();
            $t->longText('payload');
            $t->string('state', 20);
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('message_id')->nullable()->index();
            $t->string('error')->nullable();
            $t->dateTime('due')->nullable();
            $t->dateTime('sent')->nullable();
            $t->dateTime('claimed')->nullable();
            $t->char('fingerprint', 64)->nullable()->index();
            $t->index(['state', 'due']);
            $t->index(['actor', 'created_at']);
        });
        $make('com_events', function ($t) {
            $t->id();
            $t->foreignId('message_id')->nullable()->constrained('com_messages');
            $t->foreignId('actor')->nullable()->constrained('users');
            $t->string('event', 70);
            $t->string('detail')->nullable();
            $t->foreignId('request_id')->nullable()->constrained('com_requests');
        });
        $make('com_steps', function ($t) {
            $t->id();
            $t->string('target', 80)->index();
            $t->string('template', 50);
            $t->string('event_key', 100)->unique();
            $t->foreignId('actor')->constrained('users');
            $t->foreignId('message_id')->nullable()->constrained('com_messages');
            $t->string('result', 120);
        });
        $dates = ['created_at' => now(), 'updated_at' => now()];
        DB::transaction(function () use ($dates) {
            foreach (Library::SENDERS as $key => [$name,$address,$purpose,$signature]) {
                if (! DB::table('com_senders')->where('code', $key)->exists()) {
                    DB::table('com_senders')->insert(['code' => $key, 'name' => $name, 'email' => $address, 'reply' => $address] + $dates);
                }
                if (! DB::table('com_signatures')->where('sender', $key)->exists()) {
                    DB::table('com_signatures')->insert(['sender' => $key, 'label' => $name, 'body' => $signature, 'preferred' => true] + $dates);
                }
            }
            foreach (Library::templates() as $item) {
                DB::table('com_templates')->insertOrIgnore($item + $dates);
            }
            DB::table('settings')->updateOrInsert(['key' => 'communication.schema'], ['value' => '1']);
        });
    }

    public static function rollback(): void
    {
        if (! app()->environment('testing')) {
            throw new \LogicException('Restore a paired database and file backup to protect correspondence.');
        }
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('settings')->whereIn('key', ['module.communication', 'communication.schema', 'communication.preferences'])->delete();
    }
}
