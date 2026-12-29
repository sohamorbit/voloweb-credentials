<?php

use App\Support\HrContacts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        HrContacts::install();
    }

    public function down(): void
    {
        if (! app()->environment('testing')) {
            throw new LogicException('Restore a matched backup to preserve private HR contacts.');
        }
        Schema::dropIfExists('hr_contact_assignments');
        Schema::dropIfExists('hr_contacts');
    }
};
