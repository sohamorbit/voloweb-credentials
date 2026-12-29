<?php

namespace App\Communication;

use App\Models\Credential;
use App\Models\CredentialVersion;
use App\Models\User;
use App\Support\HrPrivacy;
use App\Support\Portal;
use App\Support\Renderer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class Letter
{
    public static function clean(string $body): string
    {
        // Rebuild a tiny formatting vocabulary. Neither attributes nor active content survive.
        $out = '';
        foreach (preg_split('~(<[^>]*>)~u', $body, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if (preg_match('~^<(/?)(b|i|u|strong|em|p|div|br|ol|ul|li|blockquote|s)(?:\s[^>]*)?/?>$~iD', $part, $m)) {
                $out .= '<'.$m[1].strtolower($m[2]).'>';
            } elseif (! preg_match('~^<[^>]+>$~D', $part)) {
                $out .= e(html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        return trim($out);
    }

    public static function variables(string $value): void
    {
        preg_match_all('/{{([a-z_]+)}}/', $value, $all);
        $unknown = array_diff($all[1], explode(' ', Library::VARS));
        Hub::check(! $unknown, 'Unsupported variable. Choose a variable from the list.');
        self::resolved(preg_replace('/{{[a-z_]+}}/', '', $value));
    }

    public static function resolved(string $text): void
    {
        Hub::check(! preg_match('/{{|}}|\{\s*[a-z_]+\s*\}|\[\s*(?:insert|enter|name|date|time|placeholder)\b/i', $text), 'Remove unresolved placeholders before sending.');
    }

    public static function template(string $code, array $values = []): array
    {
        $t = DB::table('com_templates')->where('code', $code)->first();
        Hub::check($t, 'Choose an available template.');

        return $values + [
            'template' => $t->code,
            'category' => $t->category,
            'sender' => $t->sender,
            'subject' => $t->subject,
            'body' => $t->body,
            'attach' => (bool) $t->attach,
            'files' => [],
        ];
    }

    public static function hr(int $id, User $actor): object
    {
        Hub::check($actor->can('hr'), 'This HR profile is unavailable.');
        $person = DB::table('hr_people')->find($id);
        Hub::check($person, 'Select an existing HR profile.');
        $person->data = Crypt::decrypt($person->details);

        return $person;
    }

    private static function verify(array $i, object $req): ?CredentialVersion
    {
        $code = $i['template'] ?? '';
        Hub::check(in_array($code, Library::PROOFS, true) && $req->state !== 'Completed', 'Choose a response template for an open verification request.');
        $v = Credential::whereNumber($req->number)->first()?->current;
        if ($code === 'more_info') {
            return null;
        }
        if ($code === 'invalid') {
            Hub::check(! $v && in_array($req->state, ['Unable to Verify', 'Rejected']), 'An invalid ID response requires an unmatched ID and a recorded negative decision.');

            return null;
        }
        Hub::check($v && ! HrPrivacy::privateRecord($v->snapshot) && mb_strtolower(trim($v->snapshot['name'])) === mb_strtolower(trim($req->holder)), 'The supplied details do not match an approved credential.');
        if ($code === 'verify_revoked') {
            Hub::check($v->validity() === 'revoked' && in_array($req->state, ['Rejected', 'Unable to Verify']), 'A revoked response requires a revoked credential and a negative decision.');
        } else {
            Hub::check($v->validity() === 'valid' && $req->state === 'Verified', 'Record a verified decision for a current, valid certificate first.');
            $type = DB::table('credential_types')->find($v->snapshot['type_id']);
            if ($code === 'employment_verified') {
                Hub::check($req->kind === 'Employment' && $type->code === 'EXP', 'This requires an approved employment certificate.');
            }
            if ($code === 'intern_verified') {
                Hub::check($req->kind === 'Internship' && $type->internship, 'This requires an approved internship credential.');
            }
            if ($code === 'verified') {
                Hub::check(in_array($req->kind, ['Certificate', 'Background']), 'Use the response matching this request.');
            }
        }

        return $v;
    }

    public static function build(array $i, User $actor): array
    {
        $prefs = Hub::prefs();
        $cat = $i['category'];
        $code = $i['template'] ?? '';
        Hub::check($actor->active && in_array($cat, Hub::categories($actor), true), 'Your role cannot send this category.');
        $sender = Hub::senders($actor)->get($i['sender']);
        Hub::check($sender, 'Select a sender authorized for your role.');
        if ($code) {
            Hub::check(DB::table('com_templates')->where(['code' => $code, 'category' => $cat])->exists(), 'The template and category must match.');
        }
        Hub::check($code !== 'founder' || (Hub::admin($actor) && $sender->code === 'founder'), 'Founder correspondence requires the founder identity and a Super Admin.');
        $target = $i['target'] ?? '';
        $files = $i['files'] ?? [];
        if ($cat === 'Internships' && ! empty($target)) {
            Hub::check(str_starts_with($target, 'hr:') && self::hr((int) substr($target, 3), $actor)->kind === 'Intern', 'Choose an intern profile.');
        }
        $cc = Hub::copies($i['cc'] ?? '');
        $bcc = Hub::copies($i['bcc'] ?? '');
        $name = $i['name'] ?? '';
        $email = $i['to'] ?? '';
        $vars = array_intersect_key($i, array_flip(['instructions', 'interview_time', 'interview_location', 'task_name']));
        $source = [];
        $v = null;
        $person = null;
        $req = null;
        $doc = null;
        $card = [];
        $linked = function ($address, $full) use (&$email, &$name) {
            Hub::check(! $email || strcasecmp($email, $address) === 0, 'The address differs from the linked record. Reselect the recipient.');
            $email = $address;
            $name = $full;
        };
        if ($cat === 'Verification') {
            Hub::check(Hub::admin($actor) && ! empty($i['request_id']) && ! $target, 'Select a recorded verification request.');
            $req = DB::table('com_requests')->find($i['request_id']);
            Hub::check($req, 'Check the verification request.');
            $linked($req->email, $req->requester);
            $vars['holder_name'] = $req->holder;
            $vars['certificate_id'] = $req->number;
            $v = self::verify($i, $req);
            $source['request'] = $req->revision;
        } elseif ($cat === 'Credentials') {
            Hub::check(in_array($code, Library::ISSUED, true) && ! empty($i['version_id']), 'Select an approved certificate and a credential template.');
            $v = CredentialVersion::find($i['version_id']);
            Hub::check($v && ! HrPrivacy::privateRecord($v->snapshot) && $v->credential->current?->is($v), 'Only the latest approved version can be sent.');
            $expected = match ($code) {
                'revoked' => 'revoked','expired' => 'expired',default => 'valid'
            };
            Hub::check($v->validity() === $expected, 'The certificate status has changed. Choose the correct status template.');
            $type = DB::table('credential_types')->find($v->snapshot['type_id']);
            $types = [
                'intern_issued' => ['INT', 'IEX', 'IND'],
                'experience_issued' => ['IEX', 'EXP'],
                'training_issued' => ['TRN', 'IND'],
                'achievement_issued' => ['ACH'],
                'lor_issued' => ['LOR'],
            ];
            if (isset($types[$code])) {
                Hub::check(in_array($type->code, $types[$code]), 'Choose the matching certificate type or the general issued template.');
            }
            if (in_array($code, ['reissued', 'corrected'])) {
                Hub::check($v->version > 1, 'No approved replacement exists.');
            }
            Hub::check(! $target || $target === 'recipient:'.$v->credential->recipient_id, 'Choose the matching certificate recipient.');
            $linked($v->snapshot['email'] ?? '', $v->snapshot['name']);
            $vars += array_intersect_key($v->snapshot, array_flip(['designation', 'department']));
            $source['version'] = $v->id;
            $vars += [
                'joining_date' => $v->snapshot['start'] ?? null,
                'start_date' => $v->snapshot['start'] ?? null,
                'end_date' => $v->snapshot['end'] ?? null,
                'internship_duration' => Portal::formatDuration($v->snapshot['start'] ?? null, $v->snapshot['end'] ?? null),
            ];
        } elseif ($target) {
            [$kind,$id] = array_pad(explode(':', $target, 2), 2, null);
            if ($kind === 'hr') {
                $person = self::hr((int) $id, $actor);
                $linked($person->data['email'], $person->name);
                $d = $person->data;
                $vars += [
                    'designation' => $d['designation'],
                    'department' => $d['unit'],
                    'joining_date' => $d['start'],
                    'start_date' => $d['start'],
                    'end_date' => $d['end'],
                    'internship_duration' => Portal::formatDuration($d['start'], $d['end']),
                ];
                $source['person'] = $person->revision;
                if (preg_match('/\{\{hr_(?:name|designation)\}\}/', ($i['subject'] ?? '').($i['body'] ?? ''))) {
                    $assigned = \App\Support\HrContacts::current($person->id);
                    Hub::check($assigned, 'Assign an HR contact to this profile first.');
                    $contact = \App\Support\HrContacts::available()->where('h.id', $assigned->id)->first();
                    Hub::check($contact, 'Select an active HR contact on this profile.');
                    $vars['hr_name'] = $contact->name;
                    $vars['hr_designation'] = Crypt::decrypt($contact->details)['designation'];
                    $source['contact'] = [$contact->id, $contact->revision];
                }
            } else {
                Hub::check($kind === 'recipient' && Hub::admin($actor), 'Choose an authorized profile.');
                $r = DB::table('recipients')->find($id);
                Hub::check($r && $r->email, 'This recipient has no contact address.');
                $linked($r->email, $r->name);
                $vars += ['designation' => $r->designation, 'department' => $r->department];
            }
        }
        Hub::check(empty($i['request_id']) || $req, 'Remove the unrelated verification request.');
        Hub::check(empty($i['version_id']) || $cat === 'Credentials', 'Remove the unrelated certificate.');
        if ($v) {
            $d = $v->snapshot;
            $vars += [
                'certificate_id' => $d['number'],
                'certificate_title' => $d['title'],
                'issue_date' => $d['issue_date'],
                'verification_url' => $v->link(),
            ];
            $source['validity'] = $v->validity();
            if ($cat === 'Credentials') {
                $valid = $v->validity() === 'valid';
                $params = [
                    'startTask' => 'CERTIFICATION_NAME',
                    'name' => $d['title'],
                    'organizationName' => $d['organization'],
                    'issueYear' => $v->issue_date->year,
                    'issueMonth' => $v->issue_date->month,
                    'certId' => $d['number'],
                    'certUrl' => $v->link(),
                ];
                if ($v->expires) {
                    $params += ['expirationYear' => $v->expires->year, 'expirationMonth' => $v->expires->month];
                }
                $card = [
                    'name' => $name,
                    'title' => $d['title'],
                    'id' => $d['number'],
                    'date' => $d['issue_date'],
                    'url' => $v->link(),
                    'status' => $v->validity(),
                    'download' => $valid && Portal::settings()['downloads'],
                    'linkedin' => $valid ? 'https://www.linkedin.com/profile/add?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '',
                ];
                if (! empty($i['attach'])) {
                    Hub::check($valid && $prefs['pdf'], 'Certificate PDF attachments must be enabled and the credential must be valid.');
                    $bytes = Storage::disk('local')->get($v->pdf);
                    Hub::check($bytes && hash_equals($v->sha256, hash('sha256', $bytes)), 'The issued PDF is missing or no longer matches the approved copy.');
                    $files[] = Hub::file($bytes, Renderer::filename($d));
                }
            }
        }
        Hub::check(empty($i['attach']) || $cat === 'Credentials', 'Select an issued certificate before including its PDF.');
        if (! empty($i['document_id'])) {
            Hub::check($person, 'Select the HR profile that owns this document.');
            Hub::check(in_array($code, ['intern_offer', 'employment_offer', 'experience_letter'], true), 'Choose an offer or experience letter template to attach an HR document.');
            $doc = DB::table('hr_documents')->where('person_id', $person->id)->whereIn('kind', ['Offer', 'Experience'])->find($i['document_id']);
            Hub::check($doc && $doc->state === ($doc->kind === 'Offer' ? 'Approved' : 'Prepared'), 'Choose an approved offer or an experience letter belonging to this person.');
            if ($doc->state === 'Approved') {
                $approved = \App\Offers\Offers::load($doc->id);
                Hub::check(!\App\Offers\Offers::expired($approved) && $approved->data['profile']['email'] === $person->data['email'] && $person->name === $approved->data['name'], 'The offer expired or the recipient changed.');
            }
            $bytes = Crypt::decryptString(Storage::disk('local')->get($doc->path));
            Hub::check(hash_equals($doc->digest, hash('sha256', $bytes)), 'Document integrity check failed.');
            $f = Hub::file($bytes, $doc->reference.'.pdf');
            $vars['document_id'] = $doc->reference;
            if ($doc->kind === 'Offer') {
                $f['cid'] = $doc->reference.'@credentials.invalid';
                $vars['offer_letter_url'] = 'cid:'.$f['cid'];
            }
            $files[] = $f;
        }
        if (in_array($code, ['intern_offer', 'employment_offer', 'experience_letter'])) {
            Hub::check($doc && $doc->kind === ($code === 'experience_letter' ? 'Experience' : 'Offer') && ($code === 'experience_letter' || $person->kind === ($code === 'intern_offer' ? 'Intern' : 'Employee')), 'Select the matching HR profile and generated letter first.');
        }
        if ($code === 'completion') {
            Hub::check($person && $person->kind === 'Intern' && ! empty($person->data['end']) && $person->data['end'] <= today()->toDateString(), 'Confirm the intern and completed dates before sending.');
        }
        if (in_array($code, ['acceptance', 'intern_accept'])) {
            Hub::check($person && DB::table('hr_documents')->where(['person_id' => $person->id, 'kind' => 'Offer'])->whereIn('state', ['Accepted', 'Signed'])->exists(), 'Record an accepted offer on this profile first.');
        }
        Hub::check(empty($i['files']) || ($prefs['files'] && ! in_array($cat, ['Credentials', 'Verification'])), 'Uploaded attachments are disabled for this message. Use the official document picker.');
        Hub::check(array_sum(array_column($files, 'size')) <= 6291456, 'Keep total attachments within 6 MB.');
        $email = Hub::addr($email);
        $all = [$email, ...$cc, ...$bcc];
        Hub::check(count($all) <= 5 && count(array_unique($all)) === count($all), 'Use up to five different addresses.');
        Hub::check(count($all) === 1 || ($prefs['copies'] && Hub::admin($actor) && ! $doc && ! $v && ! $req && ! $files), 'Copies require permission and a message without private documents or verification records.');
        $query = DB::table('com_signatures')->where('sender', $sender->code);
        $sig = empty($i['signature']) ? $query->where('preferred', true)->first() : $query->find($i['signature']);
        Hub::check($sig, 'Choose a signature for this sender.');
        $vars += [
            'recipient_name' => $name,
            'recipient_email' => $email,
            'company_name' => $prefs['company_name'],
            'company_address' => $prefs['company_address'],
            'founder_name' => $prefs['founder_name'],
            'sender_signature' => $sig->body,
            'website_url' => $prefs['website_url'],
        ];
        $replace = function ($text, $html) use ($vars) {
            self::variables($text);
            $text = preg_replace_callback('/{{([a-z_]+)}}/', function ($m) use ($vars, $html) {
                $value = trim((string) ($vars[$m[1]] ?? ''));
                Hub::check($value !== '', 'Fill in '.str_replace('_', ' ', $m[1]).' before sending.');
                if ($html && $m[1] === 'offer_letter_url') {
                    return '<a href="'.e($value).'">Attached offer letter</a>';
                }

                return $html ? self::field($m[1], $value) : $value;
            }, $text);
            self::resolved(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));

            return $text;
        };
        $subject = $replace($i['subject'] ?? '', false);
        $body = $replace(self::clean($i['body'] ?? ''), true);
        Hub::check(trim(strip_tags($body)) !== '' && trim($subject) !== '' && mb_strlen($subject) <= 240 && ! preg_match('/[\r\n]/', $subject), 'Enter a subject up to 240 characters and a message.');
        $signature = str_contains($i['body'], '{{sender_signature}}') ? '' : $sig->body;
        $out = self::brand($prefs, $sender, $subject, nl2br($body, false), $signature, $card, $sender->code === 'founder', ['section' => $cat]);
        self::resolved($out['plain']);
        $out += ['to' => $email, 'cc' => $cc, 'bcc' => $bcc, 'files' => $files, 'sender' => $sender];
        $out['stamp'] = hash('sha256', serialize([
            $source,
            $sender->email,
            $sender->reply,
            $sender->account,
            (string) $sender->verified,
            $email,
            $cc,
            $bcc,
            $subject,
            $out['html'],
            $out['images'],
            array_column($files, 'hash'),
        ]));

        return $out;
    }

    /** Only fixed template field names can add presentation to an escaped value. */
    public static function field(string $key, string $value): string
    {
        $safe = e($value);
        if (in_array($key, [
            'interview_time',
            'joining_date',
            'start_date',
            'end_date',
            'task_name',
            'designation',
            'document_id',
            'certificate_id',
        ], true)) {
            return '<strong style="color:#30294a">'.$safe.'</strong>';
        }

        return $safe;
    }

    public static function brand(array $p, object $sender, string $subject, string $body, string $signature, array $card, bool $founder, array $context = []): array
    {
        $images = [];
        foreach (['logo' => $p['logo'] ?: null, 'signature' => $founder ? $p['signature_image'] : null] as $name => $path) {
            if ($name === 'signature' && ! $path) {
                continue;
            }
            $src = Portal::asset($path);
            if (is_file($src)) {
                $images[$name] = base64_encode(file_get_contents($src));
            }
        }
        $html = view('communication.email', compact('p', 'sender', 'subject', 'body', 'signature', 'card', 'images', 'founder', 'context'))->render();
        // Compose the text alternative separately. It never includes layout CSS, preheaders or hidden HTML.
        $text = static fn (string $copy): string => trim(html_entity_decode(strip_tags(
            preg_replace('~<br\s*/?>\r?\n?|</(?:p|div|td|li)>~i', "\n", $copy)
        ), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $parts = [$context['heading'] ?? $subject, $text($body)];
        $mode = $context['mode'] ?? null;
        if ($mode === 'invitation' || $mode === 'signed') {
            $parts[] = $context['role']."\nReference  ".$context['reference'];
            if ($mode === 'invitation') {
                $parts[] = "Review your offer\n".$context['url']."\nLink expires ".$context['expiry'];
                $parts[] = 'Keep this link private. If you did not expect this offer, reply to this email.';
            } else {
                $parts[] = 'Signed PDF attached';
            }
        }
        if ($mode === 'otp' || $mode === 'mailbox') {
            $parts[] = ($mode === 'mailbox' ? 'Confirm your address using code ' : 'Verification code  ').$context['code'];
            $parts[] = 'This code expires in 10 minutes. Keep it private. Ignore this email if you did not request it.';
        }
        if ($card) {
            $parts[] = trim(implode("\n", [
                $card['title'],
                $card['name'],
                'Credential ID  '.$card['id'],
                $card['date'] ? 'Issued on '.$card['date'] : '',
                ucfirst($card['status']),
                $card['url'],
            ]));
            if ($card['url'] && $card['status'] === 'valid') {
                if ($card['download']) {
                    $parts[] = "Download PDF\n".$card['url'].'/download';
                }
                if ($card['linkedin']) {
                    $parts[] = "Add to LinkedIn\n".$card['linkedin'];
                }
            }
        }
        $parts[] = $signature;
        $parts[] = implode("\n", array_filter([
            $p['company_name'],
            $p['support'] ?? null,
            $p['phone'] ?? null,
            $p['website_url'] ?? null,
            $p['company_address'] ?? null,
            $p['udyam'] ?? null,
            $p['footer'] ?? null,
        ]));
        $plain = implode("\n\n", array_filter($parts, 'strlen'));

        return compact('html', 'plain', 'subject', 'images');
    }
}
