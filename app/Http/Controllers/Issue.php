<?php

namespace App\Http\Controllers;

use App\Communication\Flow;
use App\Models\Credential;
use App\Models\CredentialVersion;
use App\Support\Delivery;
use App\Support\HrPrivacy;
use App\Support\Portal;
use App\Support\Registry;
use App\Support\Renderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Issue
{
    private function record(Request $request, int $id): Credential
    {
        $c = Credential::with(['current', 'versions' => fn ($q) => $q->orderByDesc('version')])->findOrFail($id);
        abort_if(! $request->user()->can('hr') && (HrPrivacy::privateRecord($c->draft) || $c->versions->contains(fn ($v) => HrPrivacy::privateRecord($v->snapshot))), 403);
        if ($request->user()->role->name === 'HR Manager') {
            Registry::roles($request->user(), $c->type_id);
        }

        return $c;
    }

    public function view(Request $request, ?int $id = null)
    {
        $c = $id ? $this->record($request, $id) : null;
        $s = Portal::settings();
        $d = $c?->draft ?? [
            'type_id' => DB::table('credential_types')->where('code', 'INT')->value('id'),
            'template_id' => $s['template_id'],
            'signature_id' => $s['signature_id'],
            'title' => 'Internship Completion Certificate',
            'status' => 'Unconfirmed',
            'projects' => [],
        ];
        if (! $id && $request->session()->has('hrPrefill')) {
            $details = $request->session()->pull('hrPrefill');
            if ($request->user()->can('hr')) {
                $d = array_replace($d, $details);
            }
        }
        $types = DB::table('credential_types')->when($request->user()->role->name === 'HR Manager', fn ($q) => $q->where('internship', 1))->get()->reject(fn ($t) => HrPrivacy::privateRecord([], $t))->pluck('name', 'id');
        $signatures = DB::table('authorized_signatures')->get(['id', 'name', 'designation', 'active']);
        $templates = DB::table('certificate_templates')->pluck('name', 'id');
        $recipients = $request->user()->allows('prepare') ? DB::table('recipients')->orderBy('name')->get(['id', 'email', 'name', 'reference', 'college', 'department', 'designation']) : [];
        $history = $c ? DB::table('revocation_logs')->whereIn('version_id', $c->versions->pluck('id'))->get() : [];

        return view('wizard', compact('d', 'c', 'signatures', 'templates', 'types', 'recipients', 'history'));
    }

    public function save(Request $request, ?int $id = null)
    {
        $request->validate(['photo' => 'nullable|file|mimes:jpg,jpeg,png|max:3906']);
        $photo = $request->file('photo');
        $c = Registry::save($request->except('photo'), $request->user(), $id, $photo ? Portal::image($photo) : null);

        return redirect('/admin/credentials/'.$c->id.'?review=1')->with('ok', 'Draft saved privately. Review before issuing.');
    }

    public function render(Request $request, ?int $id = null, ?string $format = null)
    {
        if ($id) {
            $d = $this->record($request, $id)->draft;
        } else {
            $d = $request->except('photo', 'projects', 'expires', 'end', 'email', 'number');
            $d['number'] = is_string($request->number) && strlen($request->number) <= 55 ? $request->number : null;
            $d['end'] = $request->end;
            $d = Registry::validate($d);
            Registry::roles($request->user(), $d['type_id']);
        }
        $d = Registry::decorate($d);
        if ($format === 'public') {
            return Verify::show($d);
        }
        $demo = $format === 'demo';
        $pdf = $format === 'pdf' || $demo;
        $bytes = (new Renderer())->render($d, Portal::layout($d['template_id']), $pdf ? 'pdf' : 'png', null, ! $format, $request->user()->allows('sign') && ! empty($d['signature_image']), $demo);
        if ($demo) {
            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="Credential-QR-preview.pdf"',
            ]);
        }

        return response($bytes, 200, [
            'Content-Type' => $pdf ? 'application/pdf' : 'image/png',
            'Content-Disposition' => $format ? 'attachment; filename="Draft.'.$format.'"' : 'inline',
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $request->validate(['approval' => 'accepted', 'revision' => 'required|integer', 'stamp' => 'required|string|size:64']);
        $v = Registry::issue($id, $request->integer('revision'), $request->user(), $request->stamp);
        $msg = 'Credential issued. '.$v->snapshot['number'];
        if (! $request->boolean('notify')) {
            Flow::issued($v, $request->user()->id);
        }
        if ($request->boolean('notify')) {
            $msg .= Delivery::send($v->version === 1 ? 'issued' : 'reissued', $request->user()->id, $v) ? ' · Email accepted by SMTP.' : ' · Email failed. Check SMTP and retry delivery.';
        }

        return redirect('/admin/credentials/'.$id.'?review=1')->with('ok', $msg);
    }

    public function change(Request $request, int $id)
    {
        $request->validate([
            'version' => 'required|integer',
            'state' => 'required|in:revoked,expired',
            'reason' => 'required|string|min:4|max:1200',
            'confirm' => 'accepted',
        ]);
        $v = Registry::change($id, $request->integer('version'), $request->state, $request->reason, $request->user());
        $msg = 'Status updated.';
        if (! $request->boolean('notify')) {
            Flow::issued($v, $request->user()->id);
        }
        if ($request->boolean('notify')) {
            $msg .= Delivery::send($request->state === 'revoked' ? 'revoked' : 'verification', $request->user()->id, $v) ? ' Email accepted by SMTP.' : ' Email failed.';
        }

        return redirect('/admin/credentials/'.$id.'?review=1')->with('ok', $msg);
    }

    public function mail(Request $request, int $id)
    {
        $c = $this->record($request, $id);
        $request->validate(['kind' => 'required|in:test,issued,reissued,internship,verification,revoked']);
        if ($request->kind === 'test') {
            $ok = Delivery::send('issued', $request->user()->id, null, Registry::decorate($c->draft), $request->user()->email);
        } else {
            abort_unless($request->user()->allows('issue') && $c->current, 403);
            if ($request->kind === 'revoked' && $c->current->validity() !== 'revoked') {
                Portal::error('The credential is not revoked.');
            }
            $ok = Delivery::send($request->kind, $request->user()->id, $c->current);
        }

        return redirect('/admin/credentials/'.$id.'?review=1')->with('ok', $ok ? 'Email accepted by SMTP.' : 'Delivery failed. Check SMTP settings and credential status.');
    }

    public function download(int $id, string $format)
    {
        $v = CredentialVersion::findOrFail($id);
        abort_if(HrPrivacy::privateRecord($v->snapshot) && ! auth()->user()->can('hr'), 403);
        Portal::audit('Downloaded '.strtoupper($format), null, $id);

        return Registry::download($v, $format);
    }
}
