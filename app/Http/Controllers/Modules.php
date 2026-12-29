<?php

namespace App\Http\Controllers;

use App\Support\ModuleCatalog;
use App\Support\Portal;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class Modules
{
    public function index(ModuleCatalog $catalog)
    {
        $modules = [];
        foreach ($catalog->all() as $key => $module) {
            $modules[] = $module->info() + ['state' => $catalog->state($key)];
        }

        return view('modules', compact('modules'));
    }

    public function add(Request $request, ModuleCatalog $catalog, string $module)
    {
        return $this->change($request, $catalog, $module, true);
    }

    public function disable(Request $request, ModuleCatalog $catalog, string $module)
    {
        $request->validate(['confirm' => 'accepted']);

        return $this->change($request, $catalog, $module, false);
    }

    private function change(Request $request, ModuleCatalog $catalog, string $key, bool $enable)
    {
        $module = $catalog->find($key);
        $name = $module->info()['name'];
        $setting = ['key' => 'module.'.$key];
        try {
            Cache::lock('credential-module-'.$key, 180)->block(3, function () use ($catalog, $module, $name, $setting, $enable, $key) {
                $state = $catalog->state($key, true);
                if (($state === 'active') === $enable) {
                    return;
                }
                if ($enable) {
                    // DDL may commit implicitly in MySQL. Keep the module inaccessible
                    // until setup, validation and the audit entry have all succeeded.
                    DB::table('settings')->updateOrInsert($setting, ['value' => '0']);
                    $module->install();
                    if (! $module->installed()) {
                        Portal::error('Setup is incomplete. Check the database permissions and try again.');
                    }
                }
                DB::transaction(function () use ($setting, $enable, $name) {
                    DB::table('settings')->updateOrInsert($setting, ['value' => $enable ? '1' : '0']);
                    Portal::audit($enable ? 'Enabled module' : 'Disabled module', $name);
                });
            });
        } catch (LockTimeoutException $e) {
            return redirect('/admin/modules')->withErrors(['module' => 'Another administrator is updating this module. Refresh the page in a moment.']);
        } catch (QueryException $e) {
            // Never surface SQL, connection details or record values in the UI.
            logger()->warning('Module setup database error', ['module' => $key, 'sqlstate' => $e->getCode()]);

            return redirect('/admin/modules')->withErrors(['module' => 'The database could not finish this change. Check that the application user can create tables and foreign keys and write settings, then retry.']);
        }
        if (! $enable) {
            $request->session()->forget($key.'Prefill');

            return redirect('/admin/modules')->with('ok', $name.' is disabled. Its records are saved.');
        }

        return redirect('/admin/'.$key)->with('ok', $name.' is ready.');
    }
}
