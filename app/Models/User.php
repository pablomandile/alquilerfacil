<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\RolUsuario;
use App\Enums\TamanioTexto;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $google_id
 * @property string|null $avatar
 * @property RolUsuario $rol
 * @property CarbonInterface|null $email_verified_at
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonInterface|null $two_factor_confirmed_at
 * @property TamanioTexto $tamanio_texto
 * @property string|null $remember_token
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Owner|null $owner
 */
#[Fillable(['name', 'email', 'password', 'rol', 'google_id', 'avatar'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Sin esto, un usuario recién creado tiene `tamanio_texto` en null hasta
     * refrescarlo, y HandleTamanioTexto espera un enum. Fuera de los fillable:
     * se escribe con forceFill desde TamanioTextoController.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tamanio_texto' => TamanioTexto::PORDEFECTO,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'rol' => RolUsuario::class,
            'tamanio_texto' => TamanioTexto::class,
        ];
    }

    /**
     * La ficha de propietario asociada a este usuario, si es un dueño.
     *
     * @return HasOne<Owner, $this>
     */
    public function owner(): HasOne
    {
        return $this->hasOne(Owner::class);
    }

    /**
     * Lo que hizo en la app, por día y sección (estadísticas de uso).
     *
     * @return HasMany<ActividadDiaria, $this>
     */
    public function actividad(): HasMany
    {
        return $this->hasMany(ActividadDiaria::class);
    }

    /** @return HasMany<Ingreso, $this> */
    public function ingresos(): HasMany
    {
        return $this->hasMany(Ingreso::class);
    }

    public function esAdmin(): bool
    {
        return $this->rol === RolUsuario::Admin;
    }

    public function esPropietario(): bool
    {
        return $this->rol === RolUsuario::Propietario;
    }

    /**
     * ¿Puede gestionar (cargar gastos, pagos, contratos…) esta propiedad? El
     * admin, siempre; un propietario, sólo si figura como dueño.
     */
    public function puedeGestionar(Property $property): bool
    {
        return $this->esAdmin()
            || $property->owners()->where('owners.user_id', $this->id)->exists();
    }

    /** ¿Tiene al menos una propiedad para gestionar? (para los botones "Nuevo…"). */
    public function gestionaAlgunaPropiedad(): bool
    {
        return $this->esAdmin()
            || Property::query()->visiblePara($this)->exists();
    }
}
