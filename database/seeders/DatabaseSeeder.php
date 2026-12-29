<?php

namespace Database\Seeders;

use App\Support\Designs;
use App\Support\Portal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $roles = [
                'Super Admin' => 'view prepare people issue design manage audit export batch sign revoke inbox',
                'HR Manager' => 'view prepare people batch',
                'Certificate Designer' => 'design',
                'Authorized Issuer' => 'view prepare people issue batch revoke export',
                'Auditor' => 'view audit',
            ];
            foreach ($roles as $name => $list) {
                $id = $this->record('roles', $name);
                foreach (explode(' ', $list) as $p) {
                    DB::table('permission_role')->insertOrIgnore(['role_id' => $id, 'permission_id' => $this->record('permissions', $p)]);
                }
            }
            foreach ([
                'INT' => 'Internship Completion Certificate',
                'IEX' => 'Internship Experience Certificate',
                'EXP' => 'Employment Experience Certificate',
                'TRN' => 'Training Completion Certificate',
                'LOR' => 'Letter of Recommendation',
                'APP' => 'Employee Appreciation Certificate',
                'PRJ' => 'Project Completion Certificate',
                'ACH' => 'Achievement Certificate',
                'IND' => 'Industrial Training Certificate',
                'OFF' => 'Offer Letter',
                'CUS' => 'Custom Certificate',
            ] as $code => $name) {
                $types[$code] = $this->record('credential_types', $name, ['code' => $code, 'internship' => in_array($code, ['INT', 'IEX', 'IND'])]);
            }
            foreach (Designs::defaults() as $item) {
                $els = $item['elements'];
                unset($item['elements']);
                $id = $this->record('certificate_templates', $item['name'], $item);
                if (! DB::table('template_elements')->where('template_id', $id)->exists()) {
                    Portal::elements($id, $els);
                }
            }
            foreach ([
                'issued' => 'Your {title} has been issued. You can verify it using the link below.',
                'reissued' => 'A corrected version of {title} has been issued. The previous copy is no longer valid.',
                'revoked' => 'Your credential {number} has been revoked. Contact our team if you need help.',
                'internship' => 'Congratulations on completing your internship. Your {title} is ready.',
                'verification' => 'Use the link below to check the current status of {number}.',
            ] as $name => $body) {
                $this->record('email_templates', $name, [
                    'subject' => '{organization} · {title} · '.ucfirst($name),
                    'body' => "Hello {name},\n\n".$body,
                    'attach' => in_array($name, ['issued', 'reissued', 'internship']),
                ]);
            }
            DB::table('settings')->insertOrIgnore([
                'key' => 'portal',
                'value' => json_encode(['template_id' => DB::table('certificate_templates')->min('id'), 'signature_id' => null]),
            ]);
            DB::table('settings')->insertOrIgnore(['key' => 'community_initialized', 'value' => '1']);
        });
    }

    private function record($table, $name, $data = [])
    {
        return DB::table($table)->where('name', $name)->value('id') ?? DB::table($table)->insertGetId(['name' => $name] + $data);
    }
}
