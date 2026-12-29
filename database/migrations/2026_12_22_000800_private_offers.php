<?php

use App\Offers\Schema as Offers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Offers::install();
    }
    public function down(): void
    {
        if (!app()->environment('testing')) {
            throw new LogicException('Restore a matched backup to preserve signed documents.');
        }
        foreach (Offers::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
