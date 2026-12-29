<?php

use App\Support\Designs;
use App\Support\Portal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $design = Designs::founder();
            $previous = DB::table('certificate_templates')->where('name', $design['name'])->where('background', Designs::LEGACY_ART)->lockForUpdate()->first();
            // Existing customized designs and all archived certificates remain intact.
            if (! $previous) {
                return;
            }
            $layers = Portal::layout($previous->id)['elements'];
            foreach ($layers as &$layer) {
                ksort($layer);
            }
            if (hash('sha256', json_encode($layers)) !== '562de48dcca6a76529725f91570575eb8c6b7c5a0baf381989c94f9c134a7d3a' || $previous->width != 297 || $previous->height != 210 || $previous->paper !== '#ffffff') {
                if (! DB::table('certificate_templates')->where('background', Designs::FOUNDER_ART)->exists()) {
                    $design['name'] .= ' · QR';
                    $layers = $design['elements'];
                    unset($design['elements']);
                    $id = DB::table('certificate_templates')->insertGetId($design + ['created_at' => now(), 'updated_at' => now()]);
                    Portal::elements($id, $layers);
                }

                return;
            }
            DB::table('certificate_templates')->where('id', $previous->id)->update(['background' => Designs::FOUNDER_ART, 'updated_at' => now()]);
            Portal::elements($previous->id, $design['elements']);
            Portal::audit('Updated founder artwork and QR layout', 'Template '.$previous->id);
        });
    }

    public function down(): void
    {
        // Keep saved designs in use. Restore the paired backup to revert artwork.
    }
};
