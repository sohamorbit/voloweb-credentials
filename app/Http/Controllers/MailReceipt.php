<?php

namespace App\Http\Controllers;

use App\Communication\Hub;
use App\Communication\Postbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

// Optional server-to-server route for a trusted delivery provider or adaptor.
final class MailReceipt
{
    public function __invoke(Request $request)
    {
        $key = (string) config('communication.event_key');
        abort_unless(strlen($key) >= 32 && Hub::enabled(), 404);
        abort_unless($request->isJson() && strlen($request->getContent()) <= 4096, 400);
        $time = (string) $request->header('X-VW-Timestamp');
        $signature = (string) $request->header('X-VW-Signature');
        abort_unless(preg_match('/^[0-9]{10}$/D', $time) && abs(time() - (int) $time) <= 300 && hash_equals(hash_hmac('sha256', $time.'.'.$request->getContent(), $key), $signature), 403);
        $v = Validator::make($request->json()->all(), [
            'message_id' => 'required|string|max:240',
            'recipient' => 'required|email|max:190',
            'event' => 'required|in:delivered,bounced',
            'reference' => 'required|string|max:150',
        ]);
        abort_if($v->fails(), 422);
        $d = $v->validated();
        DB::transaction(function () use ($d) {
            $rows = DB::table(Postbox::TABLE)->where('message_id', $d['message_id'])->where('recipient', strtolower($d['recipient']))->limit(2)->lockForUpdate()->get();
            abort_unless(count($rows) === 1 && hash_equals($rows[0]->message_id, $d['message_id']), 404);
            $row = $rows[0];
            $state = ucfirst($d['event']);
            if ($row->state === $state) {
                return;
            }
            abort_unless($row->state === 'Sent', 409);
            DB::table(Postbox::TABLE)->where('id', $row->id)->update(['state' => $state, 'revision' => $row->revision + 1, 'updated_at' => now('UTC')]);
            $log = ['event' => 'Provider confirmed '.$d['event'], 'created_at' => now()];
            DB::table('com_events')->insert($log + [
                'message_id' => $row->id,
                'request_id' => $row->request_id,
                'detail' => $d['reference'],
                'updated_at' => now(),
            ]);
            DB::table('audit_logs')->insert($log + ['detail' => 'Mail #'.$row->id.' · '.$d['reference']]);
        });

        return response()->noContent();
    }
}
