<?php

use App\Communication\SchemaSetup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore(['key' => 'module.communication', 'value' => '0']);
        SchemaSetup::install();
    }

    public function down(): void
    {
        SchemaSetup::rollback();
    }
};
