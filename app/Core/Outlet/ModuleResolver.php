<?php

namespace App\Core\Outlet;

use App\Models\Outlet;

/**
 * Menentukan modul aktif.
 *  - cloud : daftar tetap modul manajemen
 *  - local : modul dasar + modul turunan dari layanan outlet (dibaca dari DB lokal)
 */
class ModuleResolver
{
    private ?array $cache = null;

    public function mode(): string
    {
        return config('erp.mode', 'cloud');
    }

    public function isCloud(): bool
    {
        return $this->mode() === 'cloud';
    }

    public function enabled(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        if ($this->isCloud()) {
            return $this->cache = config('erp.modules.cloud');
        }

        $mods = config('erp.modules.local_base');
        if ($override = config('erp.modules.local_override')) {
            return $this->cache = array_values(array_unique(array_merge($mods, $override)));
        }
        $outlet = Outlet::current();
        if ($outlet) {
            $mods = array_merge($mods, ServiceCatalog::modulesFor($outlet->services ?? []));
        }

        return $this->cache = array_values(array_unique($mods));
    }

    public function isEnabled(string $module): bool
    {
        return in_array($module, $this->enabled(), true);
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}
