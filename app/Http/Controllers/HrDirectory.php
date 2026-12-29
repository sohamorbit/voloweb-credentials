<?php

namespace App\Http\Controllers;

use App\Support\HrContacts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class HrDirectory
{
    public function index(Request $request)
    {
        $me = $request->user();
        $admin = $me->can('manage-modules');
        $ready = HrContacts::ready();
        $tabs = ['all' => 'All profiles', 'people' => 'Interns & employees', 'team' => 'HR team'];
        if ($me->can('people')) {
            $tabs['recipients'] = 'Recipients';
        }
        if ($admin) {
            $tabs['staff'] = 'Other staff';
        }
        $validated = $request->validate([
            'q' => 'nullable|string|max:120',
            'scope' => ['nullable', Rule::in(array_keys($tabs))],
            'kind' => 'nullable|in:Intern,Employee',
            'phase' => ['nullable', Rule::in(Hr::PHASES)],
            'contact' => 'nullable|integer|min:0',
            'page' => 'nullable|integer|min:1',
        ]);
        $contacts = HrContacts::options();
        $scope = $validated['scope'] ?? 'all';
        if ($request->filled('contact') || $request->filled('phase') || $request->filled('kind')) {
            $scope = 'people';
        }
        $myProfile = $ready ? DB::table('hr_contacts')->where('user_id', $me->id)->value('id') : null;
        $people = DB::table('hr_people as p')->selectRaw("p.id, p.name, 'people' as section, p.kind, p.phase as status, 'person' as origin");
        $records = $people;
        if ($ready) {
            $team = DB::table('hr_contacts as h')->leftJoinSub(HrContacts::accounts()->select('u.id'), 'enabled', 'h.user_id', '=', 'enabled.id')
                ->selectRaw("h.id, h.name, 'team', 'HR contact', case when h.active = 1 and (h.user_id is null or enabled.id is not null) then 'Active' else 'Inactive' end, 'contact'");
            $records->unionAll($team);
        }
        // Show an eligible account once. Its linked contact takes its place when one exists.
        $accounts = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')
            ->whereIn('r.name', HrContacts::ROLES)
            ->when(! $admin, fn ($q) => $q->where(fn ($q) => $q->where('u.id', $me->id)->orWhere(fn ($q) => $q->where('r.name', 'HR Manager')->where('u.active', true))))
            ->when($ready, fn ($q) => $q->whereNotIn('u.id', DB::table('hr_contacts')->whereNotNull('user_id')->select('user_id')))
            ->selectRaw("u.id, u.name, 'team', r.name, case when u.active = 1 then 'Account only' else 'Inactive' end, 'account'");
        $records->unionAll($accounts);
        if (isset($tabs['recipients'])) {
            $records->unionAll(DB::table('recipients')->selectRaw("id, name, 'recipients', 'Recipient', 'Recipient', 'recipient'"));
        }
        if ($admin) {
            $records->unionAll(DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->whereNotIn('r.name', HrContacts::ROLES)->selectRaw("u.id, u.name, 'staff', r.name, case when u.active = 1 then 'Active' else 'Inactive' end, 'account'"));
        }
        $query = DB::query()->fromSub($records, 'records');
        if ($request->filled('q')) {
            $search = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $validated['q']);
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.$search.'%']);
        }
        $totals = (clone $query)->selectRaw('section, count(*) as total')->groupBy('section')->pluck('total', 'section')->all();
        $totals['all'] = array_sum($totals);
        if ($scope !== 'all') {
            $query->where('section', $scope);
        }
        if ($request->filled('contact') && $request->integer('contact') === 0) {
            if ($ready) {
                $query->whereNotIn('id', DB::table('hr_contact_assignments')->select('person_id'));
            }
        } elseif ($request->filled('contact')) {
            abort_unless($ready, 404);
            $id = (int) $validated['contact'];
            if (! isset($contacts[$id])) {
                $contacts[$id] = DB::table('hr_contacts')->find($id, ['name'])->name ?? abort(404);
                $contacts[$id] .= ' (inactive)';
            }
            $query->whereIn('id', DB::table('hr_contact_assignments')->where('contact_id', $id)->select('person_id'));
        }
        foreach (['kind' => 'kind', 'phase' => 'status'] as $key => $field) {
            if ($request->filled($key)) {
                $query->where($field, $validated[$key]);
            }
        }
        $profiles = $query->orderByRaw('lower(name)')->orderBy('origin')->orderBy('id')->paginate(20)->withQueryString();
        $ids = fn ($source) => $profiles->getCollection()->where('origin', $source)->pluck('id');
        $jobs = DB::table('hr_people')->whereIn('id', $ids('person'))->pluck('details', 'id');
        $roles = DB::table('recipients')->whereIn('id', $ids('recipient'))->pluck('designation', 'id');
        $assigned = $ready ? DB::table('hr_contact_assignments as a')->join('hr_contacts as h', 'a.contact_id', '=', 'h.id')->whereIn('a.person_id', $ids('person'))->pluck('h.name', 'a.person_id') : collect();
        $metadata = $ready ? DB::table('hr_contacts')->whereIn('id', $ids('contact'))->pluck('details', 'id') : collect();
        foreach ($profiles as $row) {
            $row->id = (int) $row->id;
            $row->photo = null;
            $row->contact = null;
            $row->subtitle = $row->kind;
            if ($row->origin === 'person') {
                $row->subtitle = $row->kind.' · '.Crypt::decrypt($jobs[$row->id])['designation'];
                $row->contact = $assigned->get($row->id);
                $row->url = url('admin/hr/people/'.$row->id);
            } elseif ($row->origin === 'recipient') {
                $row->subtitle = $roles->get($row->id) ?: 'Certificate recipient';
                $row->url = url('admin/manage/recipients/'.$row->id).'#edit';
            } elseif ($row->origin === 'contact') {
                $data = Crypt::decrypt($metadata[$row->id]);
                $row->subtitle = $data['designation'].' · '.$data['department'];
                if (! empty($data['photo'])) {
                    $row->photo = url('admin/hr/team/'.$row->id.'/photo');
                }
                $row->url = url('admin/hr/team/'.$row->id);
            } elseif ($row->section === 'team' && $ready && $row->status === 'Account only' && ($admin || $row->id === $me->id)) {
                $row->url = url('admin/hr/team/new').'?account='.$row->id;
            } else {
                $row->url = $me->id === $row->id ? url('admin/account') : ($admin ? url('admin/manage/users/'.$row->id).'#edit' : null);
            }
        }

        return view('hr.index', compact('profiles', 'scope', 'tabs', 'totals', 'contacts', 'ready', 'myProfile', 'admin'));
    }
}
