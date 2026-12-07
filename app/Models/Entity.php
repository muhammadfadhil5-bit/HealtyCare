<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Model generik untuk tabel e_{key}. Pakai Entity::for('items'). */
class Entity extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    public static function for(string $key): static
    {
        $spec = config("entities.$key") ?? abort(404);
        $m = new static;
        $m->setTable("e_$key");
        $casts = ['is_active' => 'boolean'];
        foreach ($spec['fields'] as $name => $f) {
            if ($f['t'] === 'bool') {
                $casts[$name] = 'boolean';
            }
        }
        $m->mergeCasts($casts);

        return $m;
    }

    public function entityKey(): string
    {
        return substr($this->getTable(), 2);
    }
}
