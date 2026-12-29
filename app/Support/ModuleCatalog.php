<?php

namespace App\Support;

use App\Contracts\CredentialModule;
use Illuminate\Support\Facades\DB;

final class ModuleCatalog
{
    /** @var array<string, CredentialModule>|null */
    private ?array $items = null;

    // Only local, developer-installed application classes can register modules.
    // Request values never become a path, include target or class name.
    public function all(): array
    {
        if ($this->items !== null) {
            return $this->items;
        }
        $items = [];
        foreach (glob(app_path('Modules/*Module.php')) ?: [] as $file) {
            $name = basename($file, '.php');
            if (is_link($file) || ! preg_match('/^[A-Z][A-Za-z0-9]*Module$/D', $name)) {
                continue;
            }
            $class = 'App\\Modules\\'.$name;
            if (! is_subclass_of($class, CredentialModule::class)) {
                continue;
            }
            $module = new $class();
            $key = $module->info()['key'];
            if (! preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $key) || isset($items[$key])) {
                throw new \LogicException('Check the installed module identifiers.');
            }
            $items[$key] = $module;
        }

        return $this->items = $items;
    }

    public function find(string $key): CredentialModule
    {
        return $this->all()[$key] ?? abort(404);
    }

    public function links(): array
    {
        $links = [];
        foreach ($this->all() as $key => $module) {
            $info = $module->info();
            $links[] = [$key, $info['name'], $info['icon'], 'module-'.$key];
        }

        return $links;
    }

    public function state(string $key, bool $refresh = false): string
    {
        $module = $this->find($key);
        $cache = request()->attributes;
        $field = 'vw.module.'.$key;
        if (! $refresh && $cache->has($field)) {
            return $cache->get($field);
        }
        $flag = DB::table('settings')->where('key', 'module.'.$key)->value('value');
        $state = $module->installed() ? ($flag === null || $flag === '1' ? 'active' : 'disabled') : 'available';
        $cache->set($field, $state);

        return $state;
    }

    public function active(string $key): bool
    {
        return isset($this->all()[$key]) && $this->state($key) === 'active';
    }
}
