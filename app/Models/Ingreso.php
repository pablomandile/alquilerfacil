<?php

namespace App\Models;

use App\Enums\MetodoIngreso;
use App\Enums\TipoDispositivo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una sesión que empezó: con contraseña, con Google, con llave de acceso o sola,
 * por la cookie de «recordarme». La escribe `RegistrarIngreso`.
 *
 * @property int $id
 * @property int $user_id
 * @property MetodoIngreso $metodo
 * @property TipoDispositivo $dispositivo
 * @property string|null $navegador
 * @property CarbonInterface $created_at
 * @property-read User $user
 */
class Ingreso extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metodo' => MetodoIngreso::class,
            'dispositivo' => TipoDispositivo::class,
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subYear());
    }
}
