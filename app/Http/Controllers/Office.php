<?php

namespace App\Http\Controllers;

use App\Models\Credential;
use App\Models\CredentialVersion;
use App\Support\HrPrivacy;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Office
{
    private function scope(Request $request)
    {
        $query = Credential::query();
        if (! $request->user()->can('hr')) {
            $privateTypes = DB::table('credential_types')->get()->filter(fn ($type) => HrPrivacy::privateRecord([], $type))->pluck('id');
            $query->whereNotIn('type_id', $privateTypes);
        }

        return $query->when($request->user()->role->name === 'HR Manager', fn ($q) => $q->whereIn('type_id', DB::table('credential_types')->select('id')->where('internship', 1)));
    }

    public function home(Request $request)
    {
        if (! $request->user()->allows('view')) {
            return redirect('/admin/templates');
        }
        $query = $this->scope($request);
        $versions = CredentialVersion::whereIn('credential_id', (clone $query)->select('id'))->where('state', '!=', 'superseded');
        $counts = [
            'Total issued' => (clone $versions)->count(),
            'Active' => (clone $versions)->where('state', 'valid')->where(fn ($q) => $q->whereNull('expires')->orWhereDate('expires', '>=', today()))->count(),
            'Revoked' => (clone $versions)->where('state', 'revoked')->count(),
            'Expired' => (clone $versions)->where(fn ($q) => $q->where('state', 'expired')->orWhere(fn ($q) => $q->where('state', 'valid')->whereDate('expires', '<', today())))->count(),
            'Pending drafts' => (clone $query)->where('pending', true)->count(),
            'Issued this month' => (clone $versions)->where('created_at', '>=', now()->startOfMonth())->count(),
        ];
        $days = in_array((int) $request->days, [7, 14, 30, 90]) ? (int) $request->days : 14;
        $logs = DB::table('verification_logs')->when($request->user()->role->name === 'HR Manager', fn ($q) => $q->whereIn('version_id', (clone $versions)->select('id')));
        $total = (clone $logs)->count();
        $dates = [];
        $start = today()->subDays($days - 1);
        $group = fn ($q) => $q->where('created_at', '>=', $start)->selectRaw('DATE(created_at) as dt,count(*) as qty')->groupBy('dt')->pluck('qty', 'dt');
        $checks = $group(clone $logs);
        $issued = $group(clone $versions);
        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i);
            $k = $date->toDateString();
            $dates[$date->format('d M')] = [$checks[$k] ?? 0, $issued[$k] ?? 0];
        }
        $recent = $versions->latest('id')->limit(6)->get();
        if (! $request->user()->can('hr')) {
            $recent = $recent->reject(fn ($version) => HrPrivacy::privateRecord($version->snapshot));
        }
        $activity = $logs->latest('id')->limit($request->is('*/analytics') ? 40 : 5)->get();
        $drafts = $query->where('pending', true)->latest('updated_at')->limit(4)->get();

        if (! $request->user()->can('hr')) {
            $drafts = $drafts->reject(fn ($draft) => HrPrivacy::privateRecord($draft->draft));
        }

        return view('dashboard', compact('recent', 'drafts', 'counts', 'days', 'dates', 'activity', 'total'));
    }

    public function records(Request $request)
    {
        $rows = $this->scope($request)->with('current')->when($request->filled('q'), fn ($q) => $q->where(fn ($query) => $query->where('number', 'like', '%'.$request->string('q').'%')->orWhereHas('recipient', fn ($p) => $p->where('name', 'like', '%'.$request->string('q').'%'))))
            ->when($request->filter === 'pending', fn ($q) => $q->where('pending', 1))->when($request->filter === 'issued', fn ($q) => $q->where('version', '>', 0))->latest('updated_at')->paginate(20)->withQueryString();

        if (! $request->user()->can('hr')) {
            $rows->setCollection($rows->getCollection()->reject(fn ($row) => HrPrivacy::privateRecord($row->draft) || ($row->current && HrPrivacy::privateRecord($row->current->snapshot))));
        }

        return view('records', compact('rows'));
    }

    public static function dirs()
    {
        return [
            'recipients' => ['Recipients', 'people'],
            'skills' => ['Skills', 'people'],
            'departments' => ['Departments', 'people'],
            'projects' => ['Projects', 'people'],
            'credential_types' => ['Credential categories', 'manage'],
            'users' => ['Team access', 'manage'],
            'authorized_signatures' => ['Authorized signatures', 'sign'],
            'email_templates' => ['Email templates', 'manage'],
            'audit_logs' => ['Audit logs', 'audit'],
            'email_logs' => ['Email history', 'audit'],
            'support_requests' => ['Support inbox', 'inbox'],
        ];
    }

    public function directory(Request $request, string $table, ?int $id = null)
    {
        [$heading,$ability] = self::dirs()[$table] ?? abort(404);
        abort_unless($request->user()->allows($ability), 403);
        $logs = in_array($table, ['audit_logs', 'email_logs', 'support_requests']);
        $query = DB::table($table);
        if ($id && $logs) {
            abort(404);
        }
        $row = $id ? (clone $query)->find($id) : null;
        abort_if($id && ! $row, 404);
        $types = DB::table('credential_types')->pluck('name', 'id');
        $roles = DB::table('roles')->pluck('name', 'id');
        if (! $request->isMethod('post')) {
            $rows = $query->when(! $logs && $request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'))->orderByDesc('id')->paginate(25)->withQueryString();

            return view('directory', compact('table', 'heading', 'rows', 'row', 'types', 'roles', 'logs'));
        }
        abort_if($logs || ($table === 'email_templates' && ! $row), 403);
        $rules = ['name' => 'required|string|max:150'];
        $imageRule = 'nullable|file|mimes:jpg,jpeg,png|max:3906';
        if ($table === 'recipients') {
            $rules += [
                'email' => ['nullable', 'email', 'max:200', Rule::unique($table)->ignore($id)],
                'college' => 'nullable|string|max:190',
                'department' => 'nullable|string|max:140',
                'designation' => 'nullable|string|max:170',
                'reference' => 'nullable|string|max:90',
                'photo' => $imageRule,
            ];
        } elseif ($table === 'authorized_signatures') {
            $rules += [
                'designation' => 'required|string|max:120',
                'image' => $imageRule,
                'categories' => 'required|array',
                'categories.*' => 'integer|exists:credential_types,id',
            ];
        } elseif ($table === 'users') {
            abort_if($id === $request->user()->id, 403);
            $rules += [
                'email' => ['required', 'email', 'max:200', Rule::unique($table)->ignore($id)],
                'role_id' => 'required|integer|exists:roles,id',
                'password' => ($id ? 'nullable' : 'required').'|string|min:12|max:72|confirmed',
            ];
        } elseif ($table === 'email_templates') {
            $rules = ['subject' => 'required|string|max:180|not_regex:/[\r\n]/', 'body' => 'required|string|max:4000'];
        } else {
            $rules['name'] = ['required', 'string', 'max:140', Rule::unique($table)->ignore($id)];
            $rules['description'] = 'nullable|string|max:1500';
            if ($table === 'credential_types' && ! $id) {
                $rules['code'] = ['required', 'regex:/^[A-Z0-9]{2,10}$/D', Rule::unique($table)];
            }
        }
        $data = $request->validate($rules);
        if (isset($data['photo'])) {
            $data['photo'] = Portal::image($data['photo']);
        } else {
            unset($data['photo']);
        }
        if ($table === 'authorized_signatures') {
            $data['active'] = $request->boolean('active');
            $data['categories'] = json_encode(array_map('intval', $data['categories']));
            if (isset($data['image'])) {
                $data['image'] = Portal::image($data['image']);
            } else {
                unset($data['image']);
            }
            if ($data['active'] && empty($data['image']) && empty($row->image)) {
                Portal::error('Upload the authorized signature before activating.');
            }
        }
        if ($table === 'credential_types' && ! $id) {
            $data['internship'] = $request->boolean('internship');
        }
        if ($table === 'email_templates') {
            $data['attach'] = $request->boolean('attach');
        }
        if ($table === 'users') {
            $data['active'] = $request->boolean('active');
            $data['epoch'] = ($row->epoch ?? 0) + 1;
            $data['email'] = strtolower($data['email']);
            if (! empty($data['password'])) {
                $data['password'] = bcrypt($data['password']);
            } else {
                unset($data['password']);
            }
        }
        $data['updated_at'] = now();
        if ($id) {
            DB::table($table)->where('id', $id)->update($data);
        } else {
            $id = DB::table($table)->insertGetId($data + ['created_at' => now()]);
        }
        Portal::audit('Saved '.str_replace('_', ' ', $table), 'Record '.$id);

        return redirect('/admin/manage/'.$table)->with('ok', 'Changes saved.');
    }

    public function close(int $id)
    {
        DB::table('support_requests')->where('id', $id)->update(['closed' => true, 'updated_at' => now()]);
        Portal::audit('Support request closed', (string) $id);

        return redirect('/admin/manage/support_requests');
    }

    public function photo(int $id)
    {
        $p = DB::table('recipients')->find($id)?->photo;
        abort_unless($p, 404);

        return response()->file(Portal::asset($p));
    }

    public function settings(Request $request)
    {
        $data = Portal::settings();
        if (! $request->isMethod('post')) {
            unset($data['smtp_pass']);

            return view('settings', [
                'data' => $data,
                'templates' => DB::table('certificate_templates')->pluck('name', 'id'),
                'signatures' => DB::table('authorized_signatures')->pluck('name', 'id'),
            ]);
        }
        $new = $request->validate([
            'theme_mode' => 'required|in:light,dark,system',
            'portal_layout' => 'required|in:illustrated,centered',
            'portal_title' => 'required|string|max:72',
            'portal_label' => 'required|string|max:55',
            'portal_action' => 'required|string|max:35',
            'portal_intro' => 'nullable|string|max:270',
            'portal_about' => 'nullable|string|max:1600',
            'portal_privacy' => 'nullable|string|max:2200',
            'portal_footer' => 'nullable|string|max:120',
            'dark_logo' => 'nullable|file|mimes:jpg,jpeg,png|max:3906',
            'hero_image' => 'nullable|file|mimes:jpg,jpeg,png|max:3906',
            'organization' => 'required|string|max:100',
            'website' => 'required|url:https|max:180',
            'support' => 'nullable|email|max:180',
            'address' => 'nullable|string|max:500',
            'registration' => 'nullable|string|max:300',
            'accent' => 'required|regex:/^#[a-f0-9A-F]{6}$/D',
            'timezone' => 'required|timezone',
            'prefix' => 'required|regex:/^[A-Z0-9]{2,8}$/D',
            'digits' => 'required|integer|between:4,9',
            'template_id' => 'required|exists:certificate_templates,id',
            'signature_id' => 'nullable|exists:authorized_signatures,id',
            'appearance' => 'required|in:standard,compact',
            'smtp_host' => 'nullable|regex:/^[a-zA-Z0-9.-]{3,180}$/D',
            'smtp_user' => 'nullable|string|max:200',
            'smtp_port' => 'required|integer|between:1,65535',
            'smtp_security' => 'required|in:tls,ssl',
            'sender' => 'nullable|email|max:180',
            'smtp_pass' => 'nullable|string|max:500',
            'logo' => 'nullable|file|mimes:jpg,jpeg,png|max:3906',
            'favicon' => 'nullable|file|mimes:jpg,jpeg,png|max:3906',
        ]);
        foreach (['surname', 'downloads', 'show_projects', 'show_assurances'] as $key) {
            $new[$key] = $request->boolean($key);
        }
        foreach (['logo', 'favicon', 'dark_logo', 'hero_image'] as $key) {
            if (isset($new[$key])) {
                $new[$key] = Portal::image($new[$key]);
            } elseif ($request->boolean('remove_'.$key)) {
                // Previous documents retain their original asset paths.
                $new[$key] = null;
            } else {
                unset($new[$key]);
            }
        }
        if (! empty($new['smtp_pass'])) {
            $new['smtp_pass'] = Crypt::encryptString($new['smtp_pass']);
        } else {
            unset($new['smtp_pass']);
        }
        if ($request->boolean('clear_mail')) {
            $new['smtp_pass'] = '';
        }
        DB::table('settings')->updateOrInsert(['key' => 'portal'], ['value' => json_encode(array_replace($data, $new), JSON_THROW_ON_ERROR)]);
        Portal::audit('System settings updated');

        return redirect('/admin/settings')->with('ok', 'Settings saved.');
    }
}
