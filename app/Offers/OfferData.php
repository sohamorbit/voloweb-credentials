<?php

namespace App\Offers;

use App\Support\Portal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

final class OfferData
{
    public static function capture(object $person, array $profile, array $input, string $ref, int $version): array
    {
        $settings = Portal::settings();
        $authorized = DB::table('authorized_signatures')->where('id', $settings['signature_id'])->first();
        $org = [
            'signer_id' => $authorized?->id,
            'signer' => $authorized?->name,
            'position' => $authorized?->designation,
            'signer_asset' => $authorized?->image,
            'address' => $settings['address'],
            'email' => $settings['support'],
            'organization' => $settings['organization'],
            'logo' => $settings['logo'],
        ];
        $v = Validator::make([
            'name' => $person->name,
            'kind' => $person->kind,
            'profile' => $profile,
            'letter' => $input,
            'org' => $org,
        ], [
            'name' => 'required|string|max:150',
            'kind' => 'required|in:Intern,Employee',
            'profile.email' => 'required|email|max:190',
            'profile.designation' => 'required|string|max:120',
            'profile.unit' => 'required|string|max:100',
            'profile.manager' => 'required|string|max:100',
            'profile.start' => 'required|date_format:Y-m-d',
            'profile.end' => 'nullable|date_format:Y-m-d|after_or_equal:profile.start',
            'letter.day' => 'required|date_format:Y-m-d|before_or_equal:today',
            'letter.deadline' => 'required|date_format:Y-m-d|after_or_equal:letter.day',
            'letter.orientation' => 'required|in:landscape,portrait',
            'letter.contact' => 'required|email|max:190',
            'letter.arrangement' => 'required|string|max:3500',
            'letter.compensation' => 'required|string|max:3500',
            'letter.body' => 'required|string|max:7000',
            'org.signer_id' => 'nullable|integer',
            'org.signer' => 'nullable|string|max:100',
            'org.position' => 'nullable|string|max:100',
            'org.signer_asset' => 'nullable|string',
            'org.address' => 'required|string|max:500',
            'org.email' => 'required|email|max:190',
            'org.organization' => 'required|string|max:100',
            'org.logo' => 'nullable|string',
        ], [
            'org.address.required' => 'Add the registered business address in Settings → Organization.',
            'org.email.*' => 'Enter the official support email in Settings → Organization.',
        ])->validate();
        foreach (array_merge([$person->name], $v['profile'], $v['letter'], array_diff_key($org, ['logo' => 1])) as $field) {
            if (is_string($field) && (! preg_match('/[^\s\p{C}]/u', $field) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]|\{\{.*?\}\}/u', $field))) {
                Portal::error('Check the offer for empty fields or unresolved placeholders.');
            }
        }

        return $v + [
            'terms' => OfferPdf::TERMS,
            'completion' => OfferPdf::COMPLETION,
            'reference' => $ref,
            'version' => $version,
        ];
    }

    public static function signature(): object
    {
        $sign = DB::table('authorized_signatures')->where('id', Portal::settings()['signature_id'])->lockForUpdate()->first();
        $category = DB::table('credential_types')->where('code', 'OFF')->value('id');
        $categories = json_decode($sign?->categories ?? '[]', true);
        if (! $sign?->active || ! $category || ! is_array($categories) || ! in_array((int) $category, $categories, true)
            || trim((string) $sign->name) === '' || trim((string) $sign->designation) === '' || ! preg_match('~^uploads/[a-f0-9]{48}\.png$~D', $sign->image ?? '')) {
            Portal::error('Select an active signatory in Settings. Add their name, designation and signature image and authorize them for Offer Letter.');
        }
        $path = Portal::asset($sign->image);
        $dir = realpath(Storage::disk('local')->path('uploads'));
        $info = ! is_link($path) && is_file($path) && is_readable($path) && $dir && dirname(realpath($path)) === $dir ? @getimagesize($path) : false;
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] * $info[1] > 9000000 || ! ($im = @imagecreatefrompng($path))) {
            Portal::error('The authorized signature is missing or unreadable. Upload it again in Authorized signatures.');
        }
        $sample = imagecreatetruecolor(360, 144);
        imagefill($sample, 0, 0, 0xFFFFFF);
        imagecopyresampled($sample, $im, 0, 0, 0, 0, 360, 144, $info[0], $info[1]);
        $ink = 0;
        for ($y = 0; $y < 144; $y++) {
            for ($x = 0; $x < 360; $x++) {
                $rgb = imagecolorat($sample, $x, $y);
                if ((($rgb >> 16) & 255) + (($rgb >> 8) & 255) + ($rgb & 255) < 675) {
                    $ink++;
                }
            }
        }
        if ($ink < 20 || $ink > 50000) {
            Portal::error('Use a visible dark signature on a white or transparent background.');
        }

        return $sign;
    }
}
