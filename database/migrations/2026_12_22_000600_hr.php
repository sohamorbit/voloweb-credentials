<?php

use App\Support\HrSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        HrSchema::install();
    }

    public function down(): void
    {
        $tables = ['hr_documents', 'hr_entries', 'hr_people'];
        if (! app()->environment('testing')) {
            foreach ($tables as $table) {
                if (Schema::hasTable($table) && DB::table($table)->exists()) {
                    throw new LogicException('HR contains private records. Restore the matched application and database backup instead.');
                }
            }
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
