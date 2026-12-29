<?php

namespace App\Http\Controllers;

use App\Models\Credential;
use App\Models\CredentialVersion;
use App\Support\HrPrivacy;
use App\Support\Portal;
use App\Support\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Verify
{
    public function page(Request $request)
    {
        $page = trim($request->path(), '/') ?: 'home';

        return view('public', compact('page'));
    }

    public function submit(Request $request)
    {
        $d = $request->validate([
            'email' => 'required|email|max:200',
            'message' => 'required|string|min:10|max:3000',
            'number' => ($request->is('report') ? 'required' : 'nullable').'|string|max:55',
        ]);
        DB::table('support_requests')->insert($d + ['created_at' => now(), 'updated_at' => now()]);

        return redirect('/'.$request->path())->with('ok', 'Your message has reached the credentials team.');
    }

    public function brand(string $name)
    {
        $site = Portal::settings();
        $path = $site[$name] ?: ($name === 'dark_logo' ? $site['logo'] : null);
        abort_if($name === 'hero_image' && ! $path, 404);
        $file = $path ? Portal::asset($path) : public_path($name === 'favicon' ? 'mark.png' : 'credentials.png');

        return response()->file($file, ['Cache-Control' => 'private, no-cache']);
    }

    public function sitemap()
    {
        return response()->view('sitemap', [], 200, ['Content-Type' => 'application/xml']);
    }

    public function find(Request $request)
    {
        $s = Portal::settings();
        $d = $request->validate([
            'number' => 'required|string|max:55',
            'surname' => ($s['surname'] ? 'required' : 'nullable').'|string|max:150',
        ]);
        $v = Credential::whereNumber(strtoupper($d['number']))->first()?->current;
        if ($v && HrPrivacy::privateRecord($v->snapshot)) {
            $v = null;
        }
        if ($v && $s['surname']) {
            $parts = preg_split('/\s+/u', trim($v->snapshot['name']));
            if (! hash_equals(mb_strtolower(end($parts)), mb_strtolower(trim($d['surname'])))) {
                $v = null;
            }
        }
        if (! $v) {
            return $this->missing();
        }

        return redirect('/c/'.$v->token);
    }

    private function log(?CredentialVersion $v)
    {
        DB::table('verification_logs')->insert(['version_id' => $v?->id, 'event' => $v?->validity() ?? 'not found', 'created_at' => now()]);
    }

    private function missing()
    {
        $this->log(null);

        return response()->view('detail', ['state' => 'not found', 'preview' => false], 404, ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store']);
    }

    private function version(string $token)
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }

        $version = CredentialVersion::whereToken($token)->first();

        return $version && ! HrPrivacy::privateRecord($version->snapshot) ? $version : null;
    }

    public function detail(string $token)
    {
        $v = $this->version($token);
        if (! $v) {
            return $this->missing();
        }
        $this->log($v);

        return self::show($v->snapshot, $v);
    }

    public static function show(array $data, ?CredentialVersion $v = null)
    {
        $preview = ! $v;
        $wave = ! empty($data['wave_card']);
        $state = $v?->validity() ?? 'preview';
        $d = array_intersect_key($data, array_flip(explode(' ', 'organization name title designation unit number issue_date expires start end signer signature_title')));
        $projects = [];
        if (Portal::settings()['show_projects']) {
            foreach ($data['projects'] ?? [] as $p) {
                if ($p['visibility'] === 'Public') {
                    $projects[] = array_intersect_key($p, array_flip(explode(' ', 'name description role responsibilities tools skills start end status url')));
                }
            }
        }
        $url = $v?->link();
        $linkedin = '';
        if ($state === 'valid') {
            $params = [
                'startTask' => 'CERTIFICATION_NAME',
                'name' => $d['title'],
                'organizationName' => $d['organization'],
                'issueYear' => $v->issue_date->year,
                'issueMonth' => $v->issue_date->month,
                'certId' => $d['number'],
                'certUrl' => $url,
            ];
            if ($v->expires) {
                $params += ['expirationYear' => $v->expires->year, 'expirationMonth' => $v->expires->month];
            }
            $linkedin = 'https://www.linkedin.com/profile/add?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }

        return view('detail', compact('preview', 'state', 'd', 'projects', 'url', 'linkedin', 'wave'));
    }

    public function download(string $token)
    {
        $v = $this->version($token);
        abort_unless($v && $v->validity() === 'valid' && Portal::settings()['downloads'], 404);

        return Registry::download($v);
    }
}
