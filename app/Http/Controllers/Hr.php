<?php

namespace App\Http\Controllers;

use App\Communication\Flow;
use App\Offers\Offers;
use App\Offers\Schema as OfferSchema;
use App\Support\HrContacts;
use App\Support\HrLetter;
use App\Support\Portal;
use App\Support\Registry;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Hr
{
    public const PHASES = ['Candidate', 'Offer Accepted', 'Onboarding', 'Active', 'Offboarding', 'Departed'];

    public const TASKS = ['Open', 'In progress', 'Done'];

    public const ATTENDANCE = ['Present', 'Remote', 'Absent', 'Leave', 'Half day'];

    public const TABS = [
        'profile' => 'Profile',
        'documents' => 'Letters & NDA',
        'attendance' => 'Attendance',
        'tasks' => 'Tasks',
        'reviews' => 'Reviews',
        'lifecycle' => 'Onboarding & exit',
        'credentials' => 'Certificates',
    ];

    private function person(int $id): object
    {
        $p = DB::table('hr_people')->find($id);
        abort_unless($p, 404);
        $p->data = Crypt::decrypt($p->details);

        return $p;
    }

    public function save(Request $request, ?int $id = null)
    {
        if ($request->input('phase') === 'Offer Accepted' && (! $id || $this->person($id)->phase !== 'Offer Accepted')) {
            Portal::error('Only a recorded offer acceptance can set this stage.');
        }
        $validated = $request->validate([
            'contact_id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:150',
            'kind' => 'required|in:Intern,Employee',
            'email' => 'required|email:rfc|max:190',
            'phase' => ['required', Rule::in(self::PHASES)],
            'designation' => 'required|string|max:120',
            'unit' => 'required|string|max:100',
            'manager' => 'required|string|max:100',
            'start' => 'required|date_format:Y-m-d',
            'end' => 'nullable|date_format:Y-m-d|after_or_equal:start|required_if:phase,Departed',
            'revision' => $id ? 'required|integer|min:1' : 'nullable',
        ]);
        $validated['end'] ??= null;
        if ($validated['phase'] === 'Departed' && $validated['end'] > today()->toDateString()) {
            Portal::error('Use Offboarding until the final day has arrived.');
        }
        $details = collect($validated)->only(['email', 'designation', 'unit', 'manager', 'start', 'end'])->all();
        $payload = [
            'name' => $validated['name'],
            'kind' => $validated['kind'],
            'phase' => $validated['phase'],
            'details' => Crypt::encrypt($details),
            'email_key' => hash_hmac('sha256', strtolower($validated['email']), config('app.key')),
            'updated_at' => now(),
        ];
        try {
            $personId = DB::transaction(function () use ($id, $payload, $request, $validated) {
                if ($id) {
                    $person = DB::table('hr_people')->where('id', $id)->lockForUpdate()->firstOrFail();
                    if ((int) $person->revision !== (int) $validated['revision']) {
                        Portal::error('Another change was saved. Reload this profile before editing.');
                    }
                    DB::table('hr_people')->where('id', $id)->update($payload + ['revision' => $person->revision + 1]);
                    Portal::audit('Updated HR profile', 'Person '.$id.' / '.$person->phase.' to '.$validated['phase']);
                } else {
                    $id = DB::table('hr_people')->insertGetId($payload + ['owner' => $request->user()->id, 'created_at' => now()]);
                    Portal::audit('Created HR profile', 'Person '.$id);
                }

                if ($request->has('contact_id')) {
                    HrContacts::assign($id, $request->integer('contact_id') ?: null);
                }

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            Portal::error('This email is already assigned to a profile.');
        }

        if (! $id && $validated['phase'] === 'Candidate') {
            Flow::trigger('received', 'hr:'.$personId, [], 'candidate-'.$personId);
        }
        if ($validated['phase'] === 'Onboarding' && $validated['kind'] === 'Intern') {
            Flow::trigger('onboarding', 'hr:'.$personId, [], 'onboarding-'.$personId);
        }
        if ($validated['phase'] === 'Departed' && $validated['kind'] === 'Intern') {
            Flow::trigger('completion', 'hr:'.$personId, [], 'completion-'.$personId);
        }

        return redirect('/admin/hr/people/'.$personId)->with('ok', 'Private profile saved.');
    }

    public function profile(Request $request, int $id, string $tab = 'profile')
    {
        $p = $this->person($id);
        $docs = collect();
        $offers = collect();
        $entries = collect();
        if ($tab === 'documents') {
            Offers::expire();
            $q = DB::table('hr_documents')->where('person_id', $id);
            $offers = (clone $q)->where('kind', 'Offer')->whereIn('state', ['Prepared', 'Approved'])->orderByDesc('id')->get();
            $docs = $q->orderByDesc('id')->paginate(12);
            $refs = DB::table('hr_documents')->where('person_id', $id)->whereIn('id', $docs->pluck('related_id')->filter())->pluck('reference', 'id');
            foreach ($docs as $doc) {
                $doc->offer_ref = $refs[$doc->related_id] ?? null;
            }
        }
        if (in_array($tab, ['tasks', 'reviews', 'attendance', 'lifecycle'])) {
            $kinds = $tab === 'lifecycle' ? ['onboarding', 'offboarding'] : [$tab];
            $entries = DB::table('hr_entries')->where('person_id', $id)->whereIn('kind', $kinds)->orderByDesc('day')->orderByDesc('id')->paginate(20);
            foreach ($entries as $e) {
                $e->data = Crypt::decrypt($e->details);
            }
        }

        $contacts = $tab === 'profile' ? HrContacts::options() : [];
        $assigned = HrContacts::current($id);

        return view('hr.person', compact('p', 'tab', 'docs', 'offers', 'entries', 'contacts', 'assigned'));
    }

    public function entry(Request $request, int $id, string $kind)
    {
        $p = $this->person($id);
        $attendance = $kind === 'attendance';
        $review = $kind === 'reviews';
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', ...(($attendance || $review) ? ['before_or_equal:today'] : [])],
            'notes' => [($review ? 'required' : 'nullable'), 'string', 'max:2200'],
            'title' => [$attendance ? 'nullable' : 'required', 'string', 'max:160'],
            'state' => [
                'required',
                Rule::in($attendance ? self::ATTENDANCE : ($review ? ['1', '2', '3', '4', '5'] : self::TASKS)),
            ],
        ]);
        if ($attendance && ($data['day'] < $p->data['start'] || ($p->data['end'] && $data['day'] > $p->data['end']))) {
            Portal::error('Attendance must fall within the dates on this profile.');
        }
        $values = [
            'state' => $data['state'],
            'details' => Crypt::encrypt(['notes' => $data['notes'] ?? '', 'title' => $data['title'] ?? '']),
            'updated_at' => now(),
            'actor' => $request->user()->id,
        ];
        DB::transaction(function () use ($attendance, $kind, $id, $data, $values, $request) {
            $parent = DB::table('hr_people')->where('id', $id)->lockForUpdate()->firstOrFail();
            $record = $attendance ? DB::table('hr_entries')->where('person_id', $id)->where('attendance_day', $data['day'])->first() : null;
            if ($record) {
                if (! $request->boolean('correct')) {
                    Portal::error('Attendance is already recorded. Select the correction option to update it.');
                }
                DB::table('hr_entries')->where('id', $record->id)->update($values);
                Portal::audit('Corrected attendance', 'Entry '.$record->id.' / '.$record->state.' to '.$values['state']);
            } else {
                $eid = DB::table('hr_entries')->insertGetId($values + [
                    'person_id' => $parent->id,
                    'kind' => $kind,
                    'day' => $data['day'],
                    'attendance_day' => $attendance ? $data['day'] : null,
                    'created_at' => now(),
                ]);
                Portal::audit('Recorded HR '.$kind, 'Entry '.$eid);
            }
        });

        if ($p->kind === 'Intern' && in_array($kind, ['tasks', 'reviews'])) {
            Flow::trigger($kind === 'tasks' ? 'task' : 'feedback', 'hr:'.$id, $kind === 'tasks' ? ['task_name' => $data['title']] : []);
        }

        return back()->with('ok', 'Record saved.');
    }

    public function task(Request $request, int $id, int $entry)
    {
        $this->person($id);
        $request->validate(['state' => ['required', Rule::in(self::TASKS)]]);
        $q = DB::table('hr_entries')->where(['person_id' => $id, 'id' => $entry])->whereIn('kind', ['tasks', 'onboarding', 'offboarding']);
        abort_unless($q->exists(), 404);
        $q->update(['state' => $request->state, 'actor' => $request->user()->id, 'updated_at' => now()]);
        Portal::audit('Changed HR task status', 'Entry '.$entry.' / '.$request->state);

        return back()->with('ok', 'Task status updated.');
    }

    public function letter(Request $request, int $id, string $kind)
    {
        $p = $this->person($id);
        $offer = $kind === 'Offer';
        if ($offer) {
            $input = $request->only(['orientation', 'day', 'body', 'contact', 'deadline', 'compensation', 'arrangement']);
            $doc = Offers::draft($id, $input, $this->reference('Offer'));

            return redirect('/admin/hr/offers/'.$doc)->with('ok', 'Private draft saved. Review and approve it before sending.');
        }
        $input = $request->validate([
            'orientation' => 'required|in:portrait,landscape',
            'day' => 'required|date_format:Y-m-d|before_or_equal:today',
            'body' => 'required|string|max:350',
        ] + ['wishes' => 'required|string|max:170', 'confirm' => 'accepted']);
        if (! $offer && (! $p->data['end'] || $p->data['end'] > $input['day'])) {
            Portal::error('Set the confirmed final day on this profile before generating an experience letter.');
        }
        $ref = $this->reference($kind);
        $bytes = HrLetter::pdf($p, $p->data, $kind, $input, $ref);
        $this->archive($id, $kind, $ref, $bytes, $input['day'], 'Prepared');

        $doc = DB::table('hr_documents')->where('reference', $ref)->value('id');
        Flow::trigger('experience_letter', 'hr:'.$id, ['document_id' => $doc], 'letter-'.$doc);

        return redirect('/admin/hr/people/'.$id.'/documents')->with('ok', 'Private letter saved. Download the unsigned PDF below for signature.');
    }

    private function reference(string $kind): string
    {
        return Portal::settings()['prefix'].'-'.strtoupper(substr($kind, 0, 3)).'-'.strtoupper(bin2hex(random_bytes(6)));
    }

    private function archive(int $id, string $kind, string $ref, string $bytes, string $day, string $state, ?int $related = null): void
    {
        $path = 'hr/'.bin2hex(random_bytes(24)).'.enc';
        if (! Storage::disk('local')->put($path, Crypt::encryptString($bytes))) {
            Portal::error('Private storage is unavailable.');
        }
        try {
            DB::transaction(function () use ($id, $kind, $ref, $bytes, $day, $state, $path, $related) {
                if ($related) {
                    $offer = DB::table('hr_documents')->where(['person_id' => $id, 'id' => $related, 'kind' => 'Offer'])->lockForUpdate()->firstOrFail();
                    if (! in_array($offer->state, ['Prepared', 'Approved']) || $offer->day > $day) {
                        Portal::error('Choose an unanswered offer and a date on or after its letter date.');
                    }
                    if ($offer->state === 'Approved') {
                        $private = Offers::load($related, true);
                        if (Offers::expired($private)) {
                            Portal::error('The acceptance deadline has passed.');
                        }
                        Offers::state($private, $state, auth()->id(), 'Staff uploaded written evidence');
                    } else {
                        DB::table('hr_documents')->where('id', $related)->update(['state' => $state, 'updated_at' => now()]);
                    }
                    if ($state === 'Accepted') {
                        DB::table('hr_people')->where('id', $id)->where('phase', 'Candidate')->update(['phase' => 'Offer Accepted', 'revision' => DB::raw('revision+1'), 'updated_at' => now()]);
                    }
                }
                DB::table('hr_documents')->insert([
                    'person_id' => $id,
                    'kind' => $kind,
                    'reference' => $ref,
                    'day' => $day,
                    'state' => $state,
                    'path' => $path,
                    'digest' => hash('sha256', $bytes),
                    'actor' => auth()->id(),
                    'related_id' => $related,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                Portal::audit('Saved private HR document', 'Person '.$id.' / '.$ref);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    private function file(Request $request): string
    {
        $request->validate(['file' => 'required|file|mimes:pdf|extensions:pdf|max:4096']);
        $bytes = $request->file('file')->get();
        if (! str_starts_with($bytes, '%PDF-')) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF document.']);
        }

        return $bytes;
    }

    public function evidence(Request $request, int $id)
    {
        $this->person($id);
        $validated = $request->validate([
            'kind' => 'required|in:NDA,Agreement,Accepted,Declined',
            'day' => 'required|date_format:Y-m-d|before_or_equal:today',
            'related_id' => 'nullable|required_if:kind,Accepted,Declined|integer|min:1',
        ]);
        $response = in_array($validated['kind'], ['Accepted', 'Declined']);
        $kind = $response ? 'Response' : $validated['kind'];
        $this->archive($id, $kind, $this->reference($kind), $this->file($request), $validated['day'], $response ? $validated['kind'] : 'Recorded', $response ? (int) $validated['related_id'] : null);

        if ($validated['kind'] === 'Accepted') {
            Flow::trigger($this->person($id)->kind === 'Intern' ? 'intern_accept' : 'acceptance', 'hr:'.$id, [], 'acceptance-'.$validated['related_id']);
        }

        return back()->with('ok', 'Evidence saved privately.');
    }

    public function compare(Request $request, int $id)
    {
        $this->person($id);
        $bytes = $this->file($request);
        $match = DB::table('hr_documents')->where('person_id', $id)->where('digest', hash('sha256', $bytes))->latest('id')->value('reference');
        if (! $match && OfferSchema::ready()) {
            $match = DB::table('hr_offer_signatures as s')->join('hr_documents as d', 's.offer', '=', 'd.id')->where('d.person_id', $id)->where('s.digest', hash('sha256', $bytes))->value('d.reference');
        }
        Portal::audit('Checked private document', 'Person '.$id);

        return back()->with('ok', $match ? 'Exact file match for '.$match.'. This comparison checks the file contents only.' : 'No exact match in this profile. The supplied file was not saved.');
    }

    public function download(int $id, int $doc)
    {
        $this->person($id);
        $record = DB::table('hr_documents')->where(['person_id' => $id, 'id' => $doc])->firstOrFail();
        $encoded = Storage::disk('local')->get($record->path);
        abort_unless($encoded, 404);
        try {
            $bytes = Crypt::decryptString($encoded);
        } catch (DecryptException) {
            abort(409);
        }
        abort_unless(hash_equals($record->digest, hash('sha256', $bytes)), 409);
        Portal::audit('Downloaded private HR document', 'Person '.$id.' / '.$record->reference);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$record->reference.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function draft(Request $request, int $id)
    {
        $p = $this->person($id);
        $request->validate(['transfer' => 'accepted']);
        $intern = $p->kind === 'Intern';
        $code = $intern ? 'INT' : 'EXP';
        $type = DB::table('credential_types')->where('code', $code)->firstOrFail();
        Registry::roles($request->user(), $type->id);
        $prefill = [
            'type_id' => $type->id,
            'title' => $type->name,
            'name' => $p->name,
            'email' => $p->data['email'],
            'designation' => $p->data['designation'],
            'start' => $p->data['start'],
            'end' => $p->data['end'],
            'unit' => $p->data['unit'],
        ];
        Portal::audit('Opened credential wizard from HR', 'Person '.$id);

        return redirect('/admin/credentials/new')->with('hrPrefill', $prefill);
    }
}
