<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class HrPrivacy
{
    public static function reserved(?string $name): bool
    {
        return (bool) preg_match('~\b(offer|nda|non[\s-]*disclosure|agreement|acceptance|contract|pay[\s-]*slip|employee record|attendance|performance (?:review|evaluation)|onboarding|offboarding)\b~iu', $name ?? '');
    }

    public static function privateRecord(array $data, ?object $type = null): bool
    {
        $type ??= DB::table('credential_types')->find($data['type_id'] ?? 0);

        return ! $type || in_array(strtoupper($type->code), ['OFF', 'NDA'], true) || self::reserved($type->name) || self::reserved($data['title'] ?? null) || ($data['status'] ?? '') === 'Offered' || preg_match('/-(OFF|NDA)-/i', $data['number'] ?? '');
    }
}
