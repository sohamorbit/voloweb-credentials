<?php

namespace App\Http\Controllers;

use App\Communication\Flow;
use App\Communication\Hub;
use App\Communication\Letter;
use App\Communication\Library;
use App\Communication\Postbox;
use App\Http\Requests\SaveMessageRequest;
use App\Models\Credential;
use App\Models\CredentialVersion;
use App\Support\HrPrivacy;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Communication
{
    public function overview()
    {
        $counts = Hub::messages()->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state');
        $rows = Hub::messages()->latest('id')->limit(7)->get();
        $senders = Hub::senders();
        $preferences = Hub::prefs();
        $worker = DB::table('settings')->where('key', 'communication.worker')->value('value');

        return view('communication.home', compact('counts', 'rows', 'senders', 'preferences', 'worker'));
    }

    public function history(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:150',
            'category' => ['nullable', Rule::in(Hub::categories())],
            'state' => 'nullable|string|max:25',
            'target' => 'nullable|regex:/^(hr|recipient):[0-9]+$/D',
            'sender' => 'nullable|string|max:32',
        ]);
        $rows = Hub::messages();
        foreach (['category', 'target', 'sender'] as $key) {
            if (! empty($filters[$key])) {
                $rows->where($key, $filters[$key]);
            }
        }
        if ($state = $filters['state'] ?? null) {
            if ($state === 'sent') {
                $rows->whereIn('state', Postbox::SENT);
            } elseif ($state === 'scheduled') {
                $rows->whereIn('state', ['Scheduled', 'Queued', 'Sending']);
            } else {
                $rows->where('state', $state);
            }
        }
        if ($search = $filters['q'] ?? null) {
            $rows->where(fn ($query) => $query->where('recipient', 'like', '%'.$search.'%')->orWhere('subject', 'like', '%'.$search.'%')->orWhere('message_id', 'like', '%'.$search.'%')->orWhere('from_email', 'like', '%'.$search.'%'));
        }
        $rows = $rows->latest('id')->paginate(20)->withQueryString();
        $events = DB::table('com_events')->when(! Hub::admin(), fn ($query) => $query->where('actor', auth()->id()))->latest('id')->limit(25)->get();

        return view('communication.history', compact('rows', 'events', 'filters'));
    }

    public function script()
    {
        return response()->file(resource_path('js/communication.js'), ['Content-Type' => 'application/javascript; charset=utf-8']);
    }

    private function profiles(): array
    {
        $people = [];
        if (auth()->user()->can('hr')) {
            foreach (DB::table('hr_people')->orderBy('name')->get(['id', 'name', 'kind', 'phase']) as $person) {
                $people['hr:'.$person->id] = $person->name.' · '.($person->phase === 'Candidate' ? 'Applicant' : $person->kind).' #'.$person->id;
            }
        }
        if (Hub::admin() || auth()->user()->allows('issue')) {
            foreach (DB::table('recipients')->whereNotNull('email')->orderBy('name')->get(['id', 'name']) as $person) {
                $people['recipient:'.$person->id] = $person->name.' · Recipient #'.$person->id;
            }
        }

        return $people;
    }

    public function compose(Request $request, ?int $id = null)
    {
        $draft = $id ? Hub::messages()->where('state', 'Draft')->where('id', $id)->firstOrFail() : null;
        $templates = Hub::templates();
        $senders = Hub::senders();
        $people = $this->profiles();
        $input = $draft ? Postbox::input($draft) : $request->validate([
            'category' => ['nullable', Rule::in(Hub::categories())],
            'template' => 'nullable|string|max:50',
            'target' => 'nullable|regex:/^(hr|recipient):[0-9]+$/D',
            'request_id' => 'nullable|integer',
            'version_id' => 'nullable|integer',
            'document_id' => 'nullable|integer',
        ]);
        $template = $templates->get($input['template'] ?? '');
        $preferences = Hub::prefs();
        $category = $template?->category ?? $input['category'] ?? Hub::categories()[0];
        $input += [
            'category' => $category,
            'sender' => $template?->sender ?? $preferences['routing'][$category],
            'subject' => $template?->subject ?? '',
            'body' => $template?->body ?? '',
            'attach' => $template?->attach ?? false,
            'nonce' => (string) Str::uuid(),
            'files' => [],
        ];
        if ($draft) {
            $input['revision'] = $draft->revision;
        }
        $input = array_replace($input, $request->old() ? Arr::except($request->old(), ['files', 'archive', 'verified', 'stamp']) : []);
        $input['body'] = Letter::clean(is_string($input['body'] ?? null) ? $input['body'] : '');
        $signatures = DB::table('com_signatures')->whereIn('sender', $senders->keys())->get(['id', 'label', 'sender', 'preferred']);
        $docs = auth()->user()->can('hr') ? DB::table('hr_documents')->where(fn ($query) => $query->where(['kind' => 'Offer', 'state' => 'Approved'])->orWhere(['kind' => 'Experience', 'state' => 'Prepared']))->latest('id')->get(['id', 'person_id', 'kind', 'reference']) : [];
        $versions = [];
        if (auth()->user()->allows('issue')) {
            foreach (CredentialVersion::with('credential')->where('state', '!=', 'superseded')->latest('id')->cursor() as $version) {
                if (HrPrivacy::privateRecord($version->snapshot)) {
                    continue;
                }
                $versions[$version->id] = $version->snapshot['number'].' · '.$version->snapshot['name'].' · '.$version->validity();
            }
        }
        $checks = Hub::admin() ? DB::table('com_requests')->where('state', '!=', 'Completed')->latest('id')->get(['id', 'number', 'organization', 'state']) : [];
        $form = url(Hub::BASE.'/compose'.($id ? '/'.$id : ''));

        return view('communication.compose', compact(
            'form',
            'draft',
            'input',
            'preferences',
            'templates',
            'people',
            'senders',
            'signatures',
            'docs',
            'versions',
            'checks'
        ));
    }

    public function save(SaveMessageRequest $request, ?int $id = null)
    {
        $draft = $id ? Hub::messages()->where('state', 'Draft')->where('id', $id)->firstOrFail() : null;
        $validated = $request->validated();
        $files = $draft ? Postbox::input($draft)['files'] : [];
        $validated['files'] = array_merge(array_intersect_key($files, array_flip($validated['keep'] ?? [])), Hub::upload($request->file('uploads', [])));
        Hub::check(count($validated['files']) <= 4 && array_sum(array_column($validated['files'], 'size')) <= 6291456, 'Attach up to four files with a combined size of 6 MB.');
        unset($validated['uploads'],$validated['keep']);
        $action = $validated['action'];
        unset($validated['action']);
        if ($action === 'test' && $draft) {
            unset($validated['approval'],$validated['revision']);
            $validated['nonce'] = (string) Str::uuid();
            $draft = null;
        }
        $messageId = Postbox::save($validated, $request->user(), $action, $draft);
        if ($action === 'draft') {
            return redirect(Hub::BASE.'/compose/'.$messageId)->with('ok', 'Draft saved.');
        }

        return redirect(Hub::BASE.'/messages/'.$messageId)->with('ok', match ($action) {
            'preview' => 'Preview saved as a draft. Review before sending.','schedule' => 'Scheduled for the selected time.',default => 'Review the SMTP status below.'
        });
    }

    public function read(int $id)
    {
        $record = Hub::messages()->where('id', $id)->firstOrFail();
        $input = Postbox::input($record);
        $mailPreview = $input['archive'] ?? null;
        $problem = null;
        if (! $mailPreview) {
            try {
                $mailPreview = Letter::build($input, auth()->user());
                $mailPreview['attachments'] = array_column($mailPreview['files'], 'name');
            } catch (ValidationException $e) {
                $problem = collect($e->errors())->flatten()->first();
            } catch (\Throwable) {
                $problem = 'A linked record or file is unavailable. Check the draft and its source.';
            }
        }
        $history = DB::table('com_events')->where('message_id', $id)->orderBy('id')->get();

        return view('communication.message', compact('record', 'input', 'mailPreview', 'history', 'problem'));
    }

    public function change(Request $request, int $id, string $action)
    {
        $message = Hub::messages()->where('id', $id)->firstOrFail();
        $data = $request->validate(['reference' => 'nullable|string|max:180', 'confirm' => 'accepted']);
        Postbox::transition($message, $action, $data['reference'] ?? null);

        return back()->with('ok', 'Delivery record updated.');
    }

    public function requests(?int $id = null)
    {
        $item = $id ? DB::table('com_requests')->where('id', $id)->firstOrFail() : null;
        $requests = DB::table('com_requests')->latest('id')->paginate(20);
        $events = $id ? DB::table('com_events')->where('request_id', $id)->orderBy('id')->get() : [];
        if ($item) {
            $item->notes = $item->notes ? Crypt::decryptString($item->notes) : '';
        }

        return view('communication.requests', compact('requests', 'item', 'events'));
    }

    public function requestSave(Request $request, ?int $id = null)
    {
        $requestData = $request->validate([
            'organization' => 'required|string|max:160',
            'requester' => 'required|string|max:130',
            'email' => 'required|email|max:190',
            'holder' => 'required|string|max:150',
            'kind' => ['required', Rule::in(Library::TYPES)],
            'number' => 'required|string|max:55',
            'requested' => 'required|date_format:Y-m-d|before_or_equal:today',
            'state' => ['required', Rule::in(Library::STATUSES)],
            'notes' => 'nullable|string|max:5000',
            'revision' => 'nullable|integer',
        ]);
        $requestData['number'] = strtoupper($requestData['number']);
        $requestData['actor'] = auth()->id();
        $requestData['notes'] = Crypt::encryptString($requestData['notes'] ?? '');
        $requestData['updated_at'] = now();
        if ($requestData['state'] === 'Verified') {
            $version = Credential::whereNumber($requestData['number'])->first()?->current;
            Hub::check($request->boolean('reviewed') && $version && $version->validity() === 'valid' && ! HrPrivacy::privateRecord($version->snapshot) && mb_strtolower($version->snapshot['name']) === mb_strtolower($requestData['holder']), 'Confirm consent and match a valid issued credential to its holder before recording Verified.');
        }
        $id = DB::transaction(function () use ($id, $requestData) {
            if ($id) {
                $existing = DB::table('com_requests')->lockForUpdate()->where('id', $id)->firstOrFail();
                Hub::check((int) $existing->revision === (int) ($requestData['revision'] ?? 0) && $existing->state !== 'Completed', 'Refresh the request. Closed decisions cannot be changed.');
                $requestData['revision'] = $existing->revision + 1;
                if (DB::table('com_messages')->where('request_id', $id)->exists()) {
                    foreach (['email', 'number', 'holder', 'organization', 'requester', 'kind', 'requested'] as $field) {
                        Hub::check($requestData[$field] === $existing->$field, 'Keep original details after correspondence starts. Open a new request for a different identity.');
                    }
                }
                DB::table('com_requests')->where('id', $id)->update($requestData);
            } else {
                Hub::check($requestData['state'] === 'Pending Review', 'Start the request in Pending Review.');
                $requestData['revision'] = 1;
                $id = DB::table('com_requests')->insertGetId($requestData + ['created_at' => now()]);
            }
            Hub::event('Verification · '.$requestData['state'], request: $id);

            return $id;
        });
        $code = match ($requestData['state']) {
            'Verified' => match ($requestData['kind']) {
                'Internship' => 'intern_verified','Employment' => 'employment_verified',default => 'verified'
            },'Unable to Verify' => 'invalid','Under Verification' => 'more_info',default => null
        };
        if ($code) {
            Flow::trigger($code, 'request:'.$id, ['request_id' => $id], $code.'-req-'.$id);
        }

        return redirect(Hub::BASE.'/requests/'.$id)->with('ok', 'Request saved. No response has been sent.');
    }

    public function flows(Request $request)
    {
        $people = array_filter($this->profiles(), fn ($key) => str_starts_with($key, 'hr:'), ARRAY_FILTER_USE_KEY);
        $steps = DB::table('com_steps')->when(! Hub::admin(), fn ($query) => $query->where('actor', auth()->id()))->latest('id')->limit(40)->get();

        return view('communication.workflows', compact('people', 'steps'));
    }

    public function step(Request $request)
    {
        $validated = $request->validate([
            'template' => [
                'required',
                Rule::in(Hub::templates()->whereIn('category', ['Recruitment', 'Internships', 'Employment'])->keys()->all()),
            ],
            'target' => 'required|regex:/^hr:[1-9][0-9]*$/D',
            'nonce' => 'required|uuid',
            'instructions' => 'nullable|string|max:2400',
            'interview_time' => 'nullable|string|max:150',
            'interview_location' => 'nullable|string|max:300',
            'task_name' => 'nullable|string|max:160',
        ]);
        Letter::hr((int) substr($validated['target'], 3), auth()->user());
        $messageId = Flow::trigger($validated['template'], $validated['target'], $validated, $validated['nonce'], auth()->user(), true);
        Hub::check($messageId, 'This workflow was already recorded or is unavailable.');

        return redirect(Hub::BASE.'/messages/'.$messageId);
    }
}
