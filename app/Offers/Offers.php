<?php

namespace App\Offers;

use App\Support\Portal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class Offers
{
    public const OPEN = ['Sent', 'Viewed'];

    public const CONSENT = 'I have read this offer and its terms. I accept them and agree to sign this document electronically using the signature I drew. I understand that the issuing organization will record my acceptance and send a signed copy to me and the issuing team.';

    public const ELECTRONIC_CONSENT = 'I have read and accept this offer and its terms. I adopt the signature shown above as my electronic signature. I agree that the issuing organization will record my acceptance and send a signed copy to me and the issuing team.';

    public static function event(int $id, string $event, ?int $actor = null, ?string $detail = null): void
    {
        DB::table('hr_offer_events')->insert([
            'offer' => $id,
            'event' => $event,
            'actor' => $actor,
            'detail' => $detail,
            'created_at' => now('UTC'),
        ]);
        Portal::audit('Private offer · '.$event, 'Document '.$id, null, $actor);
    }

    public static function load(int $id, bool $lock = false): object
    {
        $q = DB::table('hr_offers as o')->join('hr_documents as d', 'd.id', '=', 'o.id')->where('o.id', $id)->where('d.kind', 'Offer')
            ->select('o.*', 'd.person_id', 'd.reference', 'd.path', 'd.digest', 'd.state', 'd.day');
        $o = $q->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        // PDO may return integer columns as strings on shared hosts.
        foreach (['id', 'person_id', 'version', 'generation', 'attempts', 'approver'] as $key) {
            if (isset($o->$key)) {
                $o->$key = (int) $o->$key;
            }
        }
        $o->data = Crypt::decrypt($o->snapshot);
        if ($o->data['reference'] !== $o->reference || (int) $o->version !== $o->data['version']) {
            abort(409);
        }

        return $o;
    }

    public static function state(object $o, string $to, ?int $actor = null, ?string $detail = null): void
    {
        DB::table('hr_documents')->where('id', $o->id)->update(['state' => $to, 'updated_at' => now()]);
        if (in_array($to, ['Accepted', 'Cancelled', 'Expired', 'Declined', 'Signed'])) {
            DB::table('hr_offers')->where('id', $o->id)->update(['token_hash' => null, 'otp' => null, 'otp_until' => null, 'challenge' => null]);
        }
        $o->state = $to;
        self::event($o->id, $to, $actor, $detail);
    }

    public static function deadline(object $o): CarbonImmutable
    {
        return CarbonImmutable::parse($o->data['letter']['deadline'], Portal::settings()['timezone'])->endOfDay()->utc();
    }

    public static function expired(object $o): bool
    {
        return self::deadline($o)->isPast() || ($o->expires && CarbonImmutable::parse($o->expires, 'UTC')->isPast());
    }

    public static function expire(?int $id = null): void
    {
        if (! Schema::ready()) {
            return;
        }
        $ids = DB::table('hr_offers as o')->join('hr_documents as d', 'd.id', '=', 'o.id')
            ->when($id, fn ($q) => $q->where('o.id', $id))->whereIn('d.state', ['Approved', ...self::OPEN])
            ->where('o.expires', '<=', now('UTC'))->limit(60)->pluck('o.id');
        foreach ($ids as $item) {
            DB::transaction(function () use ($item) {
                $o = self::load($item, true);
                if (in_array($o->state, ['Approved', ...self::OPEN]) && self::expired($o)) {
                    self::state($o, 'Expired');
                }
            });
        }
    }

    private static function saveFile(string $bytes): string
    {
        $path = 'hr/'.bin2hex(random_bytes(24)).'.enc';
        if (! Storage::disk('local')->put($path, Crypt::encryptString($bytes))) {
            Portal::error('Unable to store the private PDF.');
        }

        return $path;
    }

    public static function draft(int $person, array $input, string $reference, ?int $replaces = null, ?string $digest = null): int
    {
        if (! Schema::ready()) {
            Portal::error('Ask a Super Admin to enable private signing in HR.');
        }
        $file = null;
        try {
            DB::transaction(function () use ($person, $input, $reference, $replaces, $digest, &$file) {
                $source = $replaces === null ? null : self::load($replaces, true);
                if ($source) {
                    abort_unless(auth()->user()?->allows('sign'), 403);
                    if ($source->person_id !== $person || ! in_array($source->state, ['Approved', 'Expired'], true)
                        || ! $source->approver || $source->generation !== 0 || $source->token_hash !== null
                        || ! hash_equals($source->digest, (string) $digest)
                        || DB::table('hr_offer_signatures')->where('offer', $source->id)->exists()) {
                        Portal::error('Only an unchanged, approved offer with no prior invitation can be replaced. Refresh the offer.');
                    }
                    self::bytes($source);
                    self::samePerson($source);
                }
                $p = DB::table('hr_people')->lockForUpdate()->find($person);
                $version = DB::table('hr_documents')->where(['person_id' => $person, 'kind' => 'Offer'])->count() + 1;
                $d = OfferData::capture($p, Crypt::decrypt($p->details), $input, $reference, $version);
                [$bytes] = (new OfferPdf($d))->render();
                $file = self::saveFile($bytes);
                $id = DB::table('hr_documents')->insertGetId([
                    'person_id' => $person,
                    'kind' => 'Offer',
                    'reference' => $reference,
                    'day' => $input['day'],
                    'state' => 'Draft',
                    'path' => $file,
                    'digest' => hash('sha256', $bytes),
                    'actor' => auth()->id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('hr_offers')->insert(['id' => $id, 'version' => $version, 'snapshot' => Crypt::encrypt($d)]);
                if ($source) {
                    self::state($source, 'Cancelled', auth()->id(), 'Replaced by private draft '.$reference);
                }
                self::event($id, 'Draft', auth()->id(), $source ? 'Replaces '.$source->reference : null);
            });
        } catch (\Throwable $e) {
            if ($file) {
                Storage::disk('local')->delete($file);
            }throw $e;
        }

        return (int) DB::table('hr_documents')->where('reference', $reference)->value('id');
    }

    public static function samePerson(object $o): void
    {
        $p = DB::table('hr_people')->lockForUpdate()->find($o->person_id);
        if ($p->name !== $o->data['name'] || $p->kind !== $o->data['kind'] || Crypt::decrypt($p->details)['email'] !== $o->data['profile']['email']) {
            Portal::error('The profile identity changed. Cancel this offer and prepare a new one.');
        }
    }

    public static function revise(object $o, array $input, int $actor): void
    {
        abort_unless($o->state === 'Draft' && ! $o->approver && ! $o->generation, 409);
        $person = DB::table('hr_people')->lockForUpdate()->find($o->person_id);
        self::samePerson($o);
        $data = OfferData::capture($person, Crypt::decrypt($person->details), $input, $o->reference, $o->version);
        [$pdf] = (new OfferPdf($data))->render();
        $path = self::saveFile($pdf);
        $digest = hash('sha256', $pdf);
        try {
            DB::table('hr_documents')->where('id', $o->id)->update(['day' => $input['day'], 'path' => $path, 'digest' => $digest, 'updated_at' => now()]);
            DB::table('hr_offers')->where('id', $o->id)->update(['snapshot' => Crypt::encrypt($data)]);
            self::event($o->id, 'Draft updated', $actor, 'Previous draft SHA-256 '.$o->digest.' / New SHA-256 '.$digest);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        DB::afterCommit(fn () => Storage::disk('local')->delete($o->path));
    }

    public static function approve(object $o, int $actor): void
    {
        if ($o->state !== 'Draft' || self::deadline($o)->isPast()) {
            Portal::error('Approve a current draft with an open acceptance deadline.');
        }
        $p = DB::table('hr_people')->lockForUpdate()->find($o->person_id);
        $d = OfferData::capture($p, Crypt::decrypt($p->details), $o->data['letter'], $o->reference, $o->version);
        if ($d !== $o->data) {
            Portal::error('The profile or organization changed. Edit and save this draft, then review the updated PDF before approving.');
        }
        $sign = OfferData::signature();
        [$bytes,$box] = (new OfferPdf($d, $sign))->render();
        $file = self::saveFile($bytes);
        $digest = hash('sha256', $bytes);
        DB::table('hr_documents')->where('id', $o->id)->update(['path' => $file, 'digest' => $digest]);
        DB::table('hr_offers')->where('id', $o->id)->update([
            'placement' => json_encode($box),
            'approver' => $actor,
            'expires' => self::deadline($o)->toDateTimeString(),
        ]);
        self::state($o, 'Approved', $actor, 'Authorized signature #'.$sign->id.' · SHA-256 '.$digest);
        DB::afterCommit(fn () => Storage::disk('local')->delete($o->path));
    }

    public static function bytes(object $o, bool $final = false): string
    {
        if (! $final) {
            $enc = Storage::disk('local')->get($o->path);
            abort_unless($enc, 409);
            $bytes = Crypt::decryptString($enc);
            abort_unless(hash_equals($o->digest, hash('sha256', $bytes)), 409);

            return $bytes;
        }

        // MySQL drivers on shared hosts can return incomplete large TEXT fields.
        // Read the existing authenticated envelope intact, without rewriting a signed row.
        $stage = 'record';
        try {
            $query = fn () => DB::table('hr_offer_signatures')->useWritePdo()->where('offer', $o->id);
            $record = $query()->selectRaw('digest, consent, length(sealed) as byte_count')->first();
            if (! $record || ! $record->byte_count) {
                throw new \UnexpectedValueException();
            }
            $stage = 'receipt';
            $receipt = Crypt::decrypt($record->consent);
            if (($receipt['reference'] ?? null) !== $o->reference ||
                (int) ($receipt['version'] ?? 0) !== $o->version ||
                ! hash_equals($o->digest, (string) ($receipt['approved_sha256'] ?? '')) ||
                ! hash_equals($record->digest, (string) ($receipt['signed_sha256'] ?? ''))) {
                throw new \UnexpectedValueException();
            }
            $length = (int) $record->byte_count;
            $stage = 'read';
            $envelope = '';
            // The Laravel encrypted value is ASCII. SQL substr positions begin at 1.
            for ($offset = 0; $offset < $length; $offset += 61440) {
                $size = min(61440, $length - $offset);
                $row = $query()->where('digest', $record->digest)
                    ->selectRaw('substr(sealed, ?, ?) as fragment', [$offset + 1, $size])->first();
                if (! is_string($row?->fragment) || strlen($row->fragment) !== $size) {
                    throw new \UnexpectedValueException();
                }
                $envelope .= $row->fragment;
            }
            $stage = 'decrypt';
            $bytes = Crypt::decryptString($envelope);
            unset($envelope);
            $stage = 'integrity';
            if (! str_starts_with($bytes, '%PDF-') || ! hash_equals($record->digest, hash('sha256', $bytes))) {
                throw new \UnexpectedValueException();
            }

            return $bytes;
        } catch (\Throwable $failure) {
            $incident = strtoupper(bin2hex(random_bytes(5)));
            logger()->error('Signed offer PDF unavailable', [
                'reference' => $incident,
                'stage' => $stage,
                'exception' => $failure::class,
                'stored_bytes' => $length ?? null,
                'source' => basename($failure->getFile()).':'.$failure->getLine(),
                'driver_code' => $failure instanceof QueryException ? ($failure->errorInfo[1] ?? null) : null,
            ]);
            $reason = match ($stage) {
                'record' => 'Signed PDF storage could not be read.',
                'receipt' => 'The acceptance record does not match this offer.',
                'read' => 'The database did not return the complete signed PDF.',
                'decrypt' => 'The saved file could not be decrypted ('.number_format($length).' stored bytes). Keep the acceptance record and check the original database backup.',
                default => 'The signed PDF failed its integrity check.',
            };
            throw ValidationException::withMessages(['signed_pdf' => $reason.' Reference '.$incident.'.']);
        }
    }

    public static function download(object $o, bool $signed = false)
    {
        $name = $o->reference.($signed ? '-signed' : '').'.pdf';

        return response(self::bytes($o, $signed), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function finalize(object $o, CandidateSignature $signature, array $verified): void
    {
        $now = CarbonImmutable::now('UTC');
        $local = $now->setTimezone(Portal::settings()['timezone']);
        $box = json_decode((string) $o->placement, true);
        foreach (['page', 'x', 'y', 'date'] as $coordinate) {
            if (! is_numeric($box[$coordinate] ?? null) || $box[$coordinate] <= 0) {
                Portal::error('The approved PDF has no valid acceptance area. Please contact HR to review this offer.');
            }
        }
        $signed = Stamp::sign(self::bytes($o), $box, $signature, $local->format('d M Y'));
        $hash = hash('sha256', $signed);
        $receipt = [
            'name' => $o->data['name'],
            'email' => $o->data['profile']['email'],
            'reference' => $o->reference,
            'version' => $o->version,
            'generation' => $o->generation,
            'verified_at' => $verified['at'],
            'approved_sha256' => $o->digest,
            'signed_sha256' => $hash,
            'accepted_at' => $local->toIso8601String(),
            'timezone' => $local->timezoneName,
        ] + $signature->evidence();
        self::state($o, 'Accepted', null, 'Email verified · electronic consent recorded');
        DB::table('hr_offer_signatures')->insert([
            'offer' => $o->id,
            'sealed' => Crypt::encryptString($signed),
            'digest' => $hash,
            'consent' => Crypt::encrypt($receipt),
            'signed_at' => $now,
        ]);
        // Verify the real stored copy before committing acceptance or queuing either email.
        self::bytes($o, true);
        DB::table('hr_people')->where('id', $o->person_id)->whereIn('phase', ['Candidate', 'Offer Accepted'])->update(['phase' => 'Offer Accepted', 'revision' => DB::raw('revision+1'), 'updated_at' => now()]);
        self::state($o, 'Signed', null, 'SHA-256 '.$hash);
        foreach (['candidate', 'issuer'] as $party) {
            DB::table('hr_offer_copies')->insert(['offer' => $o->id, 'party' => $party, 'state' => 'Queued', 'updated_at' => $now]);
        }
    }
}
