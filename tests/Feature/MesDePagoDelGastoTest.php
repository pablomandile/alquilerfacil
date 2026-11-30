<?php

namespace Tests\Feature;

use App\Enums\ACargoDe;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El período es el mes al que corresponde el gasto; el mes de pago, el mes en
 * que se le cobra al inquilino. La luz de octubre llega y se paga en
 * noviembre: tiene que ir en el aviso de noviembre.
 */
class MesDePagoDelGastoTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_aviso_al_inquilino_va_por_el_mes_de_pago_y_no_por_el_periodo(): void
    {
        $admin = User::factory()->admin()->create();
        $propiedad = Property::factory()->create();
        Contract::factory()->create(['property_id' => $propiedad->id]);

        $mes = today()->startOfMonth();

        // Entra: la factura del mes pasado que se paga en este.
        Expense::factory()->create([
            'property_id' => $propiedad->id,
            'a_cargo_de' => ACargoDe::Inquilino,
            'descripcion' => 'Edenor de octubre',
            'periodo' => $mes->copy()->subMonthNoOverflow(),
            'mes_pago' => $mes,
        ]);
        // No entra: es de este mes, pero se paga el que viene.
        Expense::factory()->create([
            'property_id' => $propiedad->id,
            'a_cargo_de' => ACargoDe::Inquilino,
            'descripcion' => 'Expensas de este mes',
            'periodo' => $mes,
            'mes_pago' => $mes->copy()->addMonthNoOverflow(),
        ]);

        $this->actingAs($admin)
            ->get(route('propiedades.show', $propiedad))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('mensajeInquilino.gastos', 1)
                ->where('mensajeInquilino.gastos.0.concepto', 'Edenor de octubre')
            );
    }

    public function test_sin_mes_de_pago_se_cobra_en_el_mes_del_periodo(): void
    {
        $periodo = today()->startOfMonth()->subMonthNoOverflow();

        $gasto = Expense::factory()->create(['periodo' => $periodo]);

        $this->assertSame($periodo->toDateString(), $gasto->mes_pago->toDateString());
    }

    public function test_el_formulario_guarda_y_pide_el_mes_de_pago(): void
    {
        $admin = User::factory()->admin()->create();
        $propiedad = Property::factory()->create();

        $datos = [
            'property_id' => $propiedad->id,
            'tipo' => 'servicio',
            'categoria' => 'luz',
            'periodo' => '2026-10-01',
            'mes_pago' => '2026-11-01',
            'monto' => 45000,
            'a_cargo_de' => 'inquilino',
            'pagado' => false,
        ];

        $this->actingAs($admin)
            ->post(route('gastos.store'), [...$datos, 'mes_pago' => null])
            ->assertSessionHasErrors('mes_pago');

        $this->actingAs($admin)
            ->post(route('gastos.store'), $datos)
            ->assertSessionHasNoErrors();

        $gasto = Expense::query()->sole();
        $this->assertSame('2026-10-01', $gasto->periodo->toDateString());
        $this->assertSame('2026-11-01', $gasto->mes_pago->toDateString());

        $this->actingAs($admin)
            ->get(route('gastos.edit', $gasto))
            ->assertInertia(fn ($page) => $page->where('gasto.mes_pago', '2026-11-01'));
    }
}
