<?php

namespace App\Http\Controllers;

use App\Offers\OfferMail;
use App\Offers\Offers;
use App\Offers\Schema;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OfferAdmin
{
    public function install()
    {
        abort_unless(auth()->user()->can('manage-modules'), 403);
        Cache::lock('offer-install', 120)->block(5, fn () => Schema::install());
        Portal::audit('Enabled private offer signing');

        return back()->with('ok', 'Private signing is ready. Review the organization, founder and sender settings before issuing offers.');
    }

    public function review(int $id)
    {
        Offers::expire($id);
        $o = Offers::load($id);
        $events = DB::table('hr_offer_events as e')->leftJoin('users as u', 'u.id', '=', 'e.actor')->where('offer', $id)->select('e.*', 'u.name')->orderByDesc('e.id')->get();
        $record = DB::table('hr_offer_signatures')->where('offer', $id)->value('consent');
        $receipt = $record ? Crypt::decrypt($record) : null;
        $copies = DB::table('hr_offer_copies')->where('offer', $id)->get();

        $senders = in_array($o->state, ['Draft', 'Approved', 'Expired', ...Offers::OPEN], true) ? OfferMail::readiness() : [];

        return view('hr.offer', compact('o', 'events', 'receipt', 'copies', 'senders'));
    }

    public function finalCopy(int $id)
    {
        $o = Offers::load($id);
        abort_unless($o->state === 'Signed', 404);
        try {
            if (request()->boolean('check')) {
                $size = strlen(Offers::bytes($o, true));

                return redirect('/admin/hr/offers/'.$id)->with('ok', 'Signed PDF verified. All '.number_format($size).' bytes match the original acceptance record. No email was sent.');
            }
            $pdf = Offers::download($o, true);
        } catch (ValidationException $failure) {
            return redirect('/admin/hr/offers/'.$id)->withErrors($failure->errors());
        }
        Offers::event($id, 'Staff downloaded signed PDF', auth()->id());

        return $pdf;
    }

    public function replace(Request $request, int $id)
    {
        abort_unless($request->user()->allows('sign'), 403);
        $input = $request->validate([
            'confirm' => 'accepted',
            'digest' => 'required|string|size:64',
            'deadline' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);
        $source = Offers::load($id);
        $doc = Offers::draft(
            $source->person_id,
            $request->only(['orientation', 'day', 'deadline', 'body', 'contact', 'compensation', 'arrangement']),
            Portal::settings()['prefix'].'-OFF-'.strtoupper(bin2hex(random_bytes(6))),
            $id,
            $input['digest']
        );

        return redirect('/admin/hr/offers/'.$doc)->with('ok', 'Original retained and closed. Review the new draft PDF before approving. No email was sent.');
    }

    public function change(Request $request, int $id, string $action)
    {
        $actor = auth()->id();
        $request->validate([
            'generation' => 'required|integer|min:0',
            'state' => 'required|string',
            'confirm' => $action === 'edit' ? 'nullable' : 'accepted',
        ]);
        Offers::expire($id);
        try {
            DB::transaction(function () use ($request, $action, $id, $actor) {
                $o = Offers::load($id, true);
                if ($request->integer('generation') !== $o->generation || $request->input('state') !== $o->state) {
                    Portal::error('The offer changed. Reload the page and check the current status.');
                }
                if ($o->state === 'Draft' && (! is_string($request->input('digest')) || ! hash_equals($o->digest, $request->input('digest')))) {
                    Portal::error('This draft has been updated. Review the current PDF and confirm again.');
                }
                if ($action === 'edit') {
                    Offers::revise($o, $request->only(['orientation', 'day', 'deadline', 'arrangement', 'compensation', 'body', 'contact']), $actor);
                } elseif ($action === 'approve') {
                    abort_unless($request->user()->allows('sign'), 403);
                    Offers::approve($o, $actor);
                } elseif ($action === 'invite') {
                    $sender = $request->validate(['sender' => 'required|in:careers,internships'])['sender'];
                    OfferMail::invite($o, $sender, $actor);
                } elseif ($action === 'cancel') {
                    if (! in_array($o->state, ['Draft', 'Approved', 'Expired', ...Offers::OPEN])) {
                        Portal::error('This offer is already closed.');
                    }
                    Offers::state($o, 'Cancelled', $actor);
                } elseif ($action === 'retry') {
                    $validated = $request->validate(['party' => 'required|in:issuer,candidate']);
                    abort_unless($o->state === 'Signed', 409);
                    // Never use a retry attempt until the signed document is readable.
                    Offers::bytes($o, true);
                    $retry = DB::table('hr_offer_copies')->where(['offer' => $id, 'party' => $validated['party']])->whereIn('state', ['Check provider', 'Failed'])->where('attempts', '<', 3)->update(['state' => 'Queued', 'updated_at' => now('UTC')]);
                    if (! $retry) {
                        Portal::error('Check the delivery status and retry count.');
                    }
                    Offers::event($id, 'Authorized retry', $actor, $validated['party']);
                } else {
                    abort(404);
                }
            });
        } catch (ValidationException $failure) {
            if ($action === 'invite' && isset($failure->errors()['communication'][0])) {
                $reason = $failure->errors()['communication'][0];
                Offers::event($id, str_contains($reason, 'uncertain') ? 'Invitation delivery uncertain' : 'Invitation blocked', $actor, $reason);
            }
            throw $failure;
        }
        if ($action === 'retry') {
            OfferMail::work($id);
        }

        return back()->with('ok', match ($action) {
            'edit' => 'Draft saved. Review the new PDF before approval. No email was sent.',
            'approve' => 'Approved. No email sent yet. Review the PDF, then choose Send invitation.','invite' => 'The mail server accepted the invitation. Earlier links have been invalidated.','cancel' => 'Offer cancelled. All signing access has ended.',default => 'Check the signed copy delivery status below.'
        });
    }
}
