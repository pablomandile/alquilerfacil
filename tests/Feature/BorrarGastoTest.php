<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un gasto impago se puede borrar; uno pagado no, ni siquiera el admin: hay
 * que desmarcarlo como pagado primero.
 */
class BorrarGastoTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_gasto_impago_se_borra(): void
    {
        $gasto = Expense::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('gastos.destroy', $gasto))
            ->assertRedirect(route('gastos.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($gasto);
    }

    public function test_un_gasto_pagado_no_se_borra(): void
    {
        $gasto = Expense::factory()->pagado()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('gastos.destroy', $gasto))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertModelExists($gasto);
    }
}
