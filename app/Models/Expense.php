<?php

namespace App\Models;

use App\Contracts\Repartible;
use App\Enums\ACargoDe;
use App\Enums\CategoriaGasto;
use App\Enums\TipoDocumentoGasto;
use App\Enums\TipoGasto;
use Carbon\CarbonInterface;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $property_id
 * @property int|null $contract_id
 * @property TipoGasto $tipo
 * @property CategoriaGasto $categoria
 * @property string|null $descripcion
 * @property CarbonInterface $periodo
 * @property CarbonInterface $mes_pago
 * @property numeric-string $monto
 * @property CarbonInterface|null $vencimiento
 * @property ACargoDe $a_cargo_de
 * @property bool $pagado
 * @property CarbonInterface|null $fecha_pago
 * @property-read Property $property
 */
#[Fillable([
    'property_id', 'contract_id', 'tipo', 'categoria', 'descripcion', 'periodo',
    'mes_pago', 'monto', 'vencimiento', 'a_cargo_de', 'pagado', 'fecha_pago', 'notas',
])]
class Expense extends Model implements Repartible
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    /**
     * Al borrar el gasto se van sus archivos del disco y su reparto entre
     * dueños (OwnerShare es polimórfico, sin foreign key que lo arrastre). Las
     * filas de expense_documents caen solas por la foreign key.
     */
    protected static function booted(): void
    {
        // Sin mes de pago explícito, se cobra en el mes del período.
        static::creating(function (Expense $expense): void {
            $expense->mes_pago ??= $expense->periodo;
        });

        static::deleting(function (Expense $expense): void {
            $expense->shares()->delete();
            Storage::disk('local')->deleteDirectory("gastos/{$expense->id}");
        });
    }

    protected function casts(): array
    {
        return [
            'periodo' => 'date',
            'mes_pago' => 'date',
            'vencimiento' => 'date',
            'fecha_pago' => 'date',
            'monto' => 'decimal:2',
            'pagado' => 'boolean',
            'tipo' => TipoGasto::class,
            'categoria' => CategoriaGasto::class,
            'a_cargo_de' => ACargoDe::class,
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * Cómo figura este gasto en el aviso al inquilino: su parte, y las facturas y
     * comprobantes como enlaces (WhatsApp no deja adjuntar archivos desde un link).
     *
     * `pagado` marca lo que el inquilino ya no debe. Un gasto a medias pagado
     * no cuenta: lo pagó el dueño y la mitad del inquilino sigue pendiente.
     *
     * @return array{concepto: string, monto: string, vencimiento: string|null, pagado: bool, adjuntos: list<array{nombre: string, url: string}>}
     */
    public function paraElInquilino(): array
    {
        $concepto = $this->descripcion ?: $this->categoria->label();

        return [
            'concepto' => $this->a_cargo_de === ACargoDe::Mitades ? $concepto.' (mitad)' : $concepto,
            'monto' => $this->montoDelInquilino(),
            'vencimiento' => $this->vencimiento?->format('d/m/Y'),
            'pagado' => $this->a_cargo_de === ACargoDe::Inquilino && $this->pagado,
            'adjuntos' => array_values($this->documents->map(fn (ExpenseDocument $d) => [
                'nombre' => $concepto.' — '.$this->nombreDelDocumento($d),
                'url' => $d->enlaceCompartido(),
            ])->all()),
        ];
    }

    /**
     * Cómo se nombra un adjunto en el aviso. La factura se llama por lo que es:
     * «expensa» si el gasto es de expensas y «factura» en cualquier otro caso.
     */
    private function nombreDelDocumento(ExpenseDocument $documento): string
    {
        if ($documento->tipo !== TipoDocumentoGasto::Factura) {
            return mb_strtolower($documento->tipo->label());
        }

        return $this->categoria === CategoriaGasto::Expensas || $this->tipo === TipoGasto::Expensas
            ? 'expensa'
            : 'factura';
    }

    /** @return HasMany<ExpenseDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ExpenseDocument::class)->latest();
    }

    /**
     * El reparto entre dueños. Sólo existe si el gasto está a cargo de ellos.
     *
     * @return MorphMany<OwnerShare, covariant Model>
     */
    public function shares(): MorphMany
    {
        return $this->morphMany(OwnerShare::class, 'shareable');
    }

    public function propiedadDelReparto(): Property
    {
        return $this->property;
    }

    /**
     * Lo que se reparte entre los propietarios: el gasto entero si va a su
     * cargo, la mitad si es compartido con el inquilino.
     *
     * @return numeric-string
     */
    public function montoARepartir(): string
    {
        return $this->a_cargo_de === ACargoDe::Mitades
            ? bcdiv($this->monto, '2', 2)
            : $this->monto;
    }

    /**
     * Lo que soporta el inquilino: el gasto entero, nada, o —si es compartido—
     * lo que queda tras la mitad de los dueños (así el centavo impar, si lo
     * hay, no se pierde ni se cuenta dos veces).
     *
     * @return numeric-string
     */
    public function montoDelInquilino(): string
    {
        return match ($this->a_cargo_de) {
            ACargoDe::Inquilino => $this->monto,
            ACargoDe::Propietarios => '0.00',
            ACargoDe::Mitades => bcsub($this->monto, $this->montoARepartir(), 2),
        };
    }

    /**
     * @see Property::scopeVisiblePara()
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeVisiblePara(Builder $query, User $user): Builder
    {
        if ($user->esAdmin()) {
            return $query;
        }

        return $query->whereIn(
            'property_id',
            Property::query()->visiblePara($user)->select('id')
        );
    }

    /**
     * Los gastos que van en el aviso al inquilino de un mes: los que están a su
     * cargo, enteros o a medias, con mes de pago en ese mes. Va por el mes de
     * pago y no por el período (la luz de octubre se paga en noviembre) ni por
     * el vencimiento (una factura del mes puede vencer en el anterior).
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeDelAvisoDe(Builder $query, CarbonInterface $mes): Builder
    {
        return $query
            ->whereIn('a_cargo_de', [ACargoDe::Inquilino, ACargoDe::Mitades])
            ->whereBetween('mes_pago', [
                $mes->copy()->startOfMonth()->toDateString(),
                $mes->copy()->endOfMonth()->toDateString(),
            ])
            ->orderBy('vencimiento');
    }

    /**
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeImpagos(Builder $query): Builder
    {
        return $query->where('pagado', false);
    }

    /**
     * Gastos con reparto entre los dueños: los que van a su cargo y los
     * compartidos a medias con el inquilino.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeConReparto(Builder $query): Builder
    {
        return $query->whereIn('a_cargo_de', [ACargoDe::Propietarios, ACargoDe::Mitades]);
    }

    public function seRepartEntrePropietarios(): bool
    {
        return $this->a_cargo_de->seReparte();
    }

    public function estaVencido(): bool
    {
        return ! $this->pagado
            && $this->vencimiento !== null
            && $this->vencimiento->isPast();
    }
}
