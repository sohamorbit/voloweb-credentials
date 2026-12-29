<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
        });
        Schema::create('permission_role', function (Blueprint $t) {
            $t->foreignId('permission_id')->constrained();
            $t->foreignId('role_id')->constrained();
            $t->primary(['role_id', 'permission_id']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('role_id')->nullable()->constrained();
            $t->boolean('active')->default(true);
            $t->text('mfa_secret')->nullable();
            $t->bigInteger('mfa_last')->default(0);
            $t->unsignedInteger('epoch')->default(1);
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->longText('value');
        });
        foreach (['departments', 'skills', 'projects', 'credential_types'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->string('name', 160)->unique();
                $t->text('description')->nullable();
                if ($table === 'credential_types') {
                    $t->string('code', 10)->unique();
                    $t->boolean('internship')->default(false);
                }$t->timestamps();
            });
        }
        Schema::create('recipients', function (Blueprint $t) {
            $t->id();
            $t->string('name')->index();
            $t->string('email')->nullable()->unique();
            $t->string('photo')->nullable();
            $t->string('reference')->nullable();
            $t->string('college')->nullable();
            $t->string('department')->nullable();
            $t->string('designation')->nullable();
            $t->timestamps();
        });
        Schema::create('authorized_signatures', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('designation');
            $t->string('image')->nullable();
            $t->json('categories');
            $t->boolean('active')->default(false);
            $t->timestamps();
        });
        Schema::create('certificate_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->unsignedInteger('width');
            $t->unsignedInteger('height');
            $t->string('background')->nullable();
            $t->string('paper', 7)->default('#ffffff');
            $t->timestamps();
        });
        Schema::create('template_elements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('template_id')->constrained('certificate_templates')->cascadeOnDelete();
            $t->integer('position');
            $t->json('properties');
            $t->unique(['template_id', 'position']);
        });
        Schema::create('number_sequences', function (Blueprint $t) {
            $t->string('prefix')->primary();
            $t->integer('last')->default(0);
        });
        Schema::create('credentials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recipient_id')->constrained();
            $t->foreignId('type_id')->constrained('credential_types');
            $t->foreignId('department_id')->nullable()->constrained();
            $t->foreignId('template_id')->constrained('certificate_templates');
            $t->foreignId('signature_id')->nullable()->constrained('authorized_signatures');
            $t->string('number', 55)->nullable()->unique();
            $t->boolean('pending')->default(true)->index();
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('version')->default(0);
            $t->json('draft');
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('credential_projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('credential_id')->constrained();
            $t->foreignId('project_id')->constrained();
            $t->json('details');
            $t->boolean('visible')->default(false);
            $t->unique(['credential_id', 'project_id']);
        });
        Schema::create('credential_skills', function (Blueprint $t) {
            $t->foreignId('credential_id')->constrained();
            $t->foreignId('skill_id')->constrained();
            $t->primary(['credential_id', 'skill_id']);
        });
        Schema::create('credential_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('credential_id')->constrained();
            $t->unsignedInteger('version');
            $t->unique(['credential_id', 'version']);
            $t->char('token', 64)->unique();
            $t->json('snapshot');
            $t->string('pdf');
            $t->char('sha256', 64);
            $t->string('png');
            $t->date('issue_date')->index();
            $t->date('expires')->nullable()->index();
            $t->string('state', 16)->default('valid')->index();
            $t->foreignId('issuer_id')->constrained('users');
            $t->timestamp('created_at')->index();
        });
        foreach (['verification_logs', 'revocation_logs', 'audit_logs', 'email_logs'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->foreignId('version_id')->nullable()->constrained('credential_versions');
                $t->foreignId('actor_id')->nullable()->constrained('users');
                $t->string('event')->index();
                $t->text('detail')->nullable();
                $t->timestamp('created_at')->index();
            });
        }
        Schema::create('email_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('subject');
            $t->text('body');
            $t->boolean('attach')->default(false);
            $t->timestamps();
        });
        Schema::create('issuance_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users');
            $t->foreignId('approver_id')->nullable()->constrained('users');
            $t->string('state')->index();
            $t->boolean('notify')->default(false);
            $t->timestamps();
        });
        Schema::create('batch_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('issuance_batches');
            $t->unsignedInteger('line');
            $t->json('data');
            $t->string('state')->index();
            $t->text('message')->nullable();
            $t->foreignId('credential_id')->nullable()->constrained();
            $t->unique(['batch_id', 'line']);
        });
        Schema::create('support_requests', function (Blueprint $t) {
            $t->id();
            $t->string('email');
            $t->string('number')->nullable();
            $t->text('message');
            $t->boolean('closed')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'support_requests',
            'batch_rows',
            'issuance_batches',
            'email_templates',
            'email_logs',
            'audit_logs',
            'revocation_logs',
            'verification_logs',
            'credential_versions',
            'credential_skills',
            'credential_projects',
            'credentials',
            'number_sequences',
            'template_elements',
            'certificate_templates',
            'authorized_signatures',
            'recipients',
            'credential_types',
            'projects',
            'departments',
            'skills',
            'settings',
        ] as $n) {
            Schema::dropIfExists($n);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('role_id');
            $t->dropColumn(['active', 'mfa_secret', 'mfa_last', 'epoch']);
        });
        foreach (['permission_role', 'permissions', 'roles'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
