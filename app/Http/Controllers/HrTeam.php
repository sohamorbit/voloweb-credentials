<?php

namespace App\Http\Controllers;

use App\Support\HrContacts;
use App\Support\Portal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class HrTeam
{
    public function install()
    {
        HrContacts::install();
        Portal::audit('Enabled HR profiles');

        return redirect('/admin/hr?scope=team')->with('ok', 'HR profiles enabled. Select an existing account or add an HR profile.');
    }

    private function row(int $id): object
    {
        abort_unless(HrContacts::ready(), 404);
        $row = DB::table('hr_contacts')->find($id);
        abort_unless($row, 404);
        $row->info = Crypt::decrypt($row->details);

        return $row;
    }

    public function show(Request $request, ?int $id = null)
    {
        abort_unless(HrContacts::ready(), 404);
        $profile = $id ? $this->row($id) : null;
        $admin = $request->user()->can('manage-modules');
        $mine = $request->user()->id;
        $mayEdit = $admin || ($profile && (int) $profile->user_id === $mine && $profile->active);
        $accounts = HrContacts::accounts()
            ->whereNotIn('u.id', DB::table('hr_contacts')->whereNotNull('user_id')->when($id, fn ($q) => $q->where('id', '<>', $id))->select('user_id'))
            ->when(! $admin, fn ($q) => $q->where('u.id', $mine))
            ->orderBy('u.name')->get(['u.id', 'u.name', 'r.name as role'])->keyBy('id');
        if (! $profile) {
            $request->validate(['account' => 'nullable|integer|min:1']);
            $account = $request->integer('account') ?: null;
            abort_unless($admin || $account === $mine, 403);
            if ($account && ! $accounts->has($account)) {
                return redirect('/admin/hr?scope=team')->with('ok', 'This account is already linked or unavailable. Open the existing profile.');
            }
            $mayEdit = true;
        } else {
            $account = $profile->user_id;
        }
        $active = $profile ? HrContacts::available()->where('h.id', $id)->exists() : true;
        $assigned = $id ? DB::table('hr_contact_assignments as a')->join('hr_people as p', 'p.id', '=', 'a.person_id')
            ->where('a.contact_id', $id)->orderBy('p.name')->orderBy('p.id')->paginate(10, ['p.id', 'p.name', 'p.phase', 'p.kind']) : null;

        return view('hr.team', compact('profile', 'accounts', 'account', 'admin', 'mayEdit', 'active', 'assigned'));
    }

    public function save(Request $request, ?int $id = null)
    {
        abort_unless(HrContacts::ready(), 404);
        $admin = $request->user()->can('manage-modules');
        $actor = $request->user()->id;
        if (! $admin) {
            abort_if($request->hasAny(['user_id', 'active', 'sync_name']), 403);
            if ($id) {
                abort_unless(HrContacts::available()->where(['h.id' => $id, 'h.user_id' => $actor])->exists(), 403);
            }
        }
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'regex:/^[^\p{C}{}]+$/u'],
            'designation' => ['required', 'string', 'max:120', 'regex:/^[^\p{C}{}]+$/u'],
            'department' => 'required|string|max:120',
            'email' => 'nullable|email:rfc|max:190',
            'phone' => ['nullable', 'string', 'regex:/^[0-9+() .-]{6,32}$/'],
            'bio' => 'nullable|string|max:800',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png|max:3906',
            'remove_photo' => 'nullable|boolean',
            'revision' => $id ? 'required|integer|min:1' : 'prohibited',
            'user_id' => 'nullable|integer|min:1',
            'active' => $admin ? 'required|boolean' : 'prohibited',
            'sync_name' => 'nullable|boolean',
            'password' => 'prohibited',
            'role_id' => 'prohibited',
        ]);
        $user = $admin ? ($request->integer('user_id') ?: null) : $actor;
        if ($request->boolean('sync_name') && ! $user) {
            Portal::error('Link an active HR account before updating the account name.');
        }
        if ($request->file('photo') && $request->boolean('remove_photo')) {
            Portal::error('Choose either a new photo or removal of the old photo.');
        }
        $fresh = null;
        $retired = null;
        try {
            $key = DB::transaction(function () use ($validated, $request, $id, $actor, $user, $admin, &$fresh, &$retired) {
                $before = $id ? DB::table('hr_contacts')->where('id', $id)->lockForUpdate()->firstOrFail() : null;
                if ($before) {
                    abort_unless($admin || ((int) $before->user_id === $actor && $before->active), 403);
                    if ((int) $before->revision !== (int) $validated['revision']) {
                        Portal::error('This profile was updated elsewhere. Reload it before editing.');
                    }
                }
                if ($user) {
                    if (! HrContacts::accounts()->where('u.id', $user)->lockForUpdate()->first(['u.id'])) {
                        Portal::error('Choose an active HR Manager or Super Admin account.');
                    }
                    if ($admin && $request->boolean('sync_name')) {
                        DB::table('users')->where('id', $user)->update(['name' => $validated['name'], 'updated_at' => now()]);
                        Portal::audit('Updated HR account display name', 'User '.$user);
                    }
                }
                $old = $before ? Crypt::decrypt($before->details) : [];
                $details = collect($validated)->only(['designation', 'department', 'email', 'phone', 'bio'])->all();
                $details['photo'] = $old['photo'] ?? null;
                if ($request->hasFile('photo') || $request->boolean('remove_photo')) {
                    $retired = $details['photo'];
                    $fresh = $request->hasFile('photo') ? Portal::image($request->file('photo')) : null;
                    $details['photo'] = $fresh;
                }
                $record = [
                    'name' => $validated['name'],
                    'user_id' => $user,
                    'active' => $admin ? $request->boolean('active') : true,
                    'details' => Crypt::encrypt($details),
                    'updated_at' => now(),
                ];
                if ($before) {
                    $record['revision'] = $before->revision + 1;
                    DB::table('hr_contacts')->where('id', $id)->update($record);
                    $key = $id;
                } else {
                    $key = DB::table('hr_contacts')->insertGetId($record + ['created_at' => now()]);
                }
                Portal::audit($before ? 'Updated HR contact' : 'Created HR contact', 'Profile '.$key.' / '.($user ? 'Account '.$user : 'Standalone').' / '.($record['active'] ? 'Active' : 'Inactive'));

                return $key;
            });
        } catch (\Throwable $exception) {
            if ($fresh) {
                Storage::disk('local')->delete($fresh);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                Portal::error('That account already has an HR profile.');
            }
            throw $exception;
        }
        if ($retired) {
            Storage::disk('local')->delete($retired);
        }

        return redirect('/admin/hr/team/'.$key)->with('ok', 'HR profile saved.');
    }

    public function photo(int $id)
    {
        $path = $this->row($id)->info['photo'] ?? '';
        abort_unless(preg_match('~^uploads/[a-f0-9]{48}\.png$~D', $path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'hr-photo.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }
}
