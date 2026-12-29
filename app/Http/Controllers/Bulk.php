<?php

namespace App\Http\Controllers;

use App\Communication\Flow;
use App\Models\Credential;
use App\Models\Recipient;
use App\Models\User;
use App\Support\Delivery;
use App\Support\HrPrivacy;
use App\Support\Portal;
use App\Support\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Bulk
{
    public const HEAD = [
        'name',
        'email',
        'number',
        'designation',
        'unit',
        'start',
        'end',
        'status',
        'issue_date',
        'expires',
        'description',
        'achievement',
        'message',
    ];

    private function visible(Request $request)
    {
        return DB::table('issuance_batches')->when(! $request->user()->allows('issue'), fn ($q) => $q->where('owner_id', $request->user()->id));
    }

    public function index(Request $request, ?int $id = null)
    {
        $b = $id ? $this->visible($request)->find($id) : null;
        abort_if($id && ! $b, 404);
        $batches = $this->visible($request)->orderByDesc('id')->paginate(15);
        $rows = $id ? DB::table('batch_rows')->where('batch_id', $id)->orderBy('line')->get() : [];
        $types = DB::table('credential_types')->when($request->user()->role->name === 'HR Manager', fn ($q) => $q->where('internship', 1))->get()->reject(fn ($t) => HrPrivacy::privateRecord([], $t))->pluck('name', 'id');
        $templates = DB::table('certificate_templates')->pluck('name', 'id');
        $signatures = DB::table('authorized_signatures')->where('active', 1)->pluck('name', 'id');

        return view('bulk', compact('b', 'batches', 'rows', 'types', 'templates', 'signatures'));
    }

    public function sample()
    {
        return response(implode(',', self::HEAD)."\r\n", 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="credentials.csv"']);
    }

    public function upload(Request $request)
    {
        $base = $request->validate([
            'type_id' => 'required|integer|exists:credential_types,id',
            'template_id' => 'required|integer|exists:certificate_templates,id',
            'signature_id' => 'required|integer|exists:authorized_signatures,id',
        ]);
        Registry::roles($request->user(), $base['type_id']);
        $base['title'] = DB::table('credential_types')->find($base['type_id'])->name;
        if (HrPrivacy::privateRecord($base)) {
            Portal::error('Use the private HR workspace for this category.');
        }
        Registry::decorate($base, true);
        $request->validate(['csv' => 'required|file|max:2048|extensions:csv']);
        $f = fopen($request->file('csv')->getRealPath(), 'rb');
        $head = fgetcsv($f, 0, ',', '"', '');
        if (! $head) {
            Portal::error('Empty CSV file.');
        }
        $head[0] = ltrim((string) $head[0], "\xef\xbb\xbf");
        if ($head !== self::HEAD) {
            Portal::error('Use the CSV template with the original column headings.');
        }
        $line = 1;
        $seen = [];
        $rows = [];
        $invalid = false;
        while (($a = fgetcsv($f, 0, ',', '"', '')) !== false) {
            $line++;
            if ($a === [null]) {
                continue;
            }if (count($rows) >= 500) {
                Portal::error('Split uploads into files of up to 500 rows.');
            }
            $row = $base;
            $errors = [];
            if (count($a) !== count($head) || ! mb_check_encoding($a, 'UTF-8')) {
                $errors[] = 'Invalid columns or encoding.';
            } else {
                foreach (array_combine($head, $a) as $k => $v) {
                    $row[$k] = trim((string) $v) === '' ? null : trim($v);
                }
                try {
                    Registry::validate($row, true);
                } catch (ValidationException $e) {
                    $errors = array_merge($errors, array_merge(...array_values($e->errors())));
                }
                foreach (['email', 'number'] as $key) {
                    if ($row[$key]) {
                        $keyVal = $key.strtolower($row[$key]);
                        if (isset($seen[$keyVal])) {
                            $errors[] = "Duplicate $key from row ".$seen[$keyVal].'.';
                        }
                        $seen[$keyVal] = $line;
                    }
                }
                if ($row['email'] && Recipient::whereEmail($row['email'])->exists()) {
                    $errors[] = 'Existing recipient. Use individual issuance.';
                }
                if ($row['number'] && Credential::whereNumber($row['number'])->exists()) {
                    $errors[] = 'ID already reserved.';
                }
            }
            if ($errors) {
                $invalid = true;
            }
            $rows[] = [
                'line' => $line,
                'state' => $errors ? 'invalid' : 'ready',
                'message' => implode(' ', $errors),
                'data' => json_encode($row, JSON_THROW_ON_ERROR),
            ];
        }
        fclose($f);
        if (! $rows) {
            Portal::error('Add at least one recipient.');
        }
        $id = DB::transaction(function () use ($request, $invalid, $rows, $base) {
            $id = DB::table('issuance_batches')->insertGetId([
                'owner_id' => $request->user()->id,
                'fingerprint' => Registry::stamp($base),
                'state' => $invalid ? 'invalid' : 'review',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($rows as $row) {
                DB::table('batch_rows')->insert($row + ['batch_id' => $id]);
            }
            Portal::audit('Imported CSV', 'Batch '.$id);

            return $id;
        });

        return redirect('/admin/bulk/'.$id);
    }

    public function approve(Request $request, int $id)
    {
        $request->validate(['approval' => 'accepted']);
        DB::transaction(function () use ($id, $request) {
            $b = DB::table('issuance_batches')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($b->state !== 'review') {
                Portal::error('Batch cannot be issued.');
            }
            $first = json_decode(DB::table('batch_rows')->where('batch_id', $id)->value('data'), true);
            if (HrPrivacy::privateRecord($first)) {
                Portal::error('Private HR documents cannot be issued in a batch.');
            }
            if (! hash_equals(Registry::stamp($first), (string) $b->fingerprint)) {
                Portal::error('The design or signatory has changed. Import again for a fresh review.');
            }
            DB::table('issuance_batches')->where('id', $id)->update([
                'state' => 'queued',
                'approver_id' => $request->user()->id,
                'notify' => $request->boolean('notify'),
                'updated_at' => now(),
            ]);
            Portal::audit('Approved batch', 'Batch '.$id);
        });

        return redirect('/admin/bulk/'.$id)->with('ok', 'Approved for scheduled processing.');
    }

    public static function work(): void
    {
        $settings = Portal::settings();
        date_default_timezone_set($settings['timezone']);
        config(['app.timezone' => $settings['timezone']]);
        Cache::lock('batch-worker', 600)->get(function () {
            $b = DB::table('issuance_batches')->where('state', 'queued')->orderBy('id')->first();
            if (! $b) {
                return;
            }
            $rows = DB::table('batch_rows')->where('batch_id', $b->id)->where('state', 'ready');
            foreach ((clone $rows)->orderBy('line')->limit(5)->get() as $row) {
                $entry = DB::table('batch_rows')->where('id', $row->id);
                try {
                    $v = DB::transaction(function () use ($b, $entry, $row) {
                        if ((clone $entry)->lockForUpdate()->value('state') !== 'ready') {
                            return null;
                        }
                        $user = User::findOrFail($b->approver_id);
                        abort_unless($user->allows('issue'), 403);
                        $d = json_decode($row->data, true);
                        if (Recipient::whereEmail($d['email'])->exists()) {
                            Portal::error('Recipient already registered.');
                        }
                        $c = Registry::save($d, $user);
                        $v = Registry::issue($c->id, $c->revision, $user, (string) $b->fingerprint);
                        $entry->update(['state' => 'issued', 'credential_id' => $c->id, 'message' => $b->notify ? 'Check email log' : '']);

                        return $v;
                    });
                } catch (\Throwable $e) {
                    $entry->where('state', 'ready')->update([
                        'state' => 'failed',
                        'message' => $e instanceof ValidationException ? $e->getMessage() : 'Review permissions, signature and data.',
                    ]);

                    continue;
                }
                if ($v && ! $b->notify) {
                    Flow::issued($v, $b->approver_id);
                }
                if ($v && $b->notify) {
                    $entry->update(['message' => Delivery::send('issued', $b->approver_id, $v) ? 'SMTP accepted' : 'Delivery failed']);
                }
            }
            if (! $rows->exists()) {
                DB::table('issuance_batches')->where('id', $b->id)->update(['state' => 'processed', 'updated_at' => now()]);
            }
        });
    }

    public function export(int $id)
    {
        $rows = DB::table('batch_rows')->leftJoin('credentials', 'credential_id', '=', 'credentials.id')->where('batch_id', $id)->orderBy('line')->get(['batch_rows.*', 'credentials.number']);
        abort_if($rows->isEmpty(), 404);
        Portal::audit('Exported results', 'Batch '.$id);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['line', 'email', 'number', 'result', 'message'], ',', '"', '');
            foreach ($rows as $row) {
                $values = [$row->line, json_decode($row->data, true)['email'] ?? '', $row->number, $row->state, $row->message];
                fputcsv($out, array_map(fn ($v) => preg_match('/^\s*[=+\-@]/u', (string) $v) ? "'".$v : $v, $values), ',', '"', '');
            }
            fclose($out);
        }, 'batch-'.$id.'.csv', ['Content-Type' => 'text/csv']);
    }
}
