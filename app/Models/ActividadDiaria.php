<?php

namespace App\Models;

use App\Enums\SeccionApp;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lo que hizo un usuario en una sección de la app en un día: páginas vistas y
 * cambios guardados. Lo escribe `RegistrarActividad` al final de cada request.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonInterface $fecha
 * @property SeccionApp $seccion
 * @property int $visitas
 * @property int $acciones
 * @property CarbonInterface|null $ultima_at
 * @property-read User $user
 */
class ActividadDiaria extends Model
{
    use Prunable;

    protected $table = 'actividad_diaria';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'seccion' => SeccionApp::class,
            'visitas' => 'integer',
            'acciones' => 'integer',
            'ultima_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Se guarda un año: alcanza para ver cómo se usa la app y no junta datos de
     * más sobre nadie.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        // Como string: en SQLite la fecha se compara como texto y un Carbon
        // ('… 00:00:00') dejaría afuera el día justo.
        return static::query()->where('fecha', '<', today()->subYear()->toDateString());
    }
}
