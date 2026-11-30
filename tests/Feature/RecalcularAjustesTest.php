<?php

namespace Tests\Feature;

use App\Enums\EstadoAjuste;
use App\Enums\Indice;
use App\Models\Contract;
use App\Models\IndexValue;
use App\Models\RentAdjustment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * El botón «Recalcular» de Ajustes tiene que bajar los índices antes de calcular.
 *
 * Antes sólo miraba la base: si la tarea programada no había traído el IPC del
 * mes, el contrato seguía «esperando que se publique» aunque el INDEC ya lo
 * hubiera publicado, y el botón no lo destrababa.
 */
class RecalcularAjustesTest extends TestCase
{
    use RefreshDatabase;

    private Contract $contrato;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-30 12:00');

        // Vigencia 1/11 cada 3 meses: necesita IPC[octubre] / IPC[julio].
        foreach (['2026-07-01' => 12076.3937, '2026-08-01' => 12276.766, '2026-09-01' => 12514.1508] as $fecha => $valor) {
            IndexValue::factory()->ipc($fecha, $valor)->create();
        }

        $this->contrato = Contract::factory()->create([
            'indice' => Indice::Ipc,
            'frecuencia_meses' => 3,
            'proximo_ajuste' => '2026-11-01',
            'monto_base' => 600000,
            'monto_actual' => 600000,
        ]);
    }

    private function fakeIndec(): void
    {
        Http::fake([
            'apis.datos.gob.ar/*' => Http::response(['data' => [
                ['2026-07-01', 12076.3937],
                ['2026-08-01', 12276.766],
                ['2026-09-01', 12514.1508],
                ['2026-10-01', 12785.9321],
            ]]),
            'api.bcra.gob.ar/*' => Http::response(['results' => [['idVariable' => 40, 'detalle' => []]]]),
        ]);
    }

    public function test_trae_el_ipc_publicado_y_propone_el_ajuste(): void
    {
        $this->fakeIndec();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('ajustes.recalcular'))
            ->assertSessionHas('success', 'Se calculó 1 ajuste.');

        $this->assertDatabaseHas('index_values', ['fuente' => 'ipc', 'fecha' => '2026-10-01']);
        $this->assertSame(
            EstadoAjuste::Propuesto,
            RentAdjustment::query()->where('contract_id', $this->contrato->id)->sole()->estado,
        );
    }

    /*
     * El aviso de `back()->with('success', …)` tiene que llegar como toast a la
     * página que sigue al redirect: antes no lo mostraba nadie.
     */
    public function test_el_aviso_llega_como_toast_a_la_pagina_siguiente(): void
    {
        $this->fakeIndec();

        $this->actingAs(User::factory()->admin()->create())
            ->from(route('ajustes.index'))
            ->followingRedirects()
            ->post(route('ajustes.recalcular'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ajustes/Index')
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Se calculó 1 ajuste.']));
    }

    public function test_si_la_api_falla_avisa_y_calcula_igual_con_lo_que_hay(): void
    {
        Http::fake(fn () => Http::response('caído', 500));

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('ajustes.recalcular'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('rent_adjustments', ['contract_id' => $this->contrato->id]);
    }
}
