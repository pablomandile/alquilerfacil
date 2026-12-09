<?php

namespace Tests\Feature;

use App\Enums\MetodoIngreso;
use App\Enums\SeccionApp;
use App\Enums\TipoDispositivo;
use App\Models\ActividadDiaria;
use App\Models\Ingreso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UsoDeLaAppTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    public function test_solo_el_admin_ve_las_estadisticas(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('uso.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('uso.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('uso/Index'));
    }

    public function test_una_pagina_vista_suma_una_visita_en_su_seccion(): void
    {
        $usuario = User::factory()->admin()->create();

        $this->actingAs($usuario)->get(route('gastos.index'))->assertOk();
        $this->actingAs($usuario)->get(route('gastos.index'))->assertOk();
        $this->actingAs($usuario)->get(route('dashboard'))->assertOk();

        $gastos = ActividadDiaria::query()
            ->where('user_id', $usuario->id)
            ->where('seccion', SeccionApp::Gastos)
            ->sole();

        $this->assertSame(2, $gastos->visitas);
        $this->assertSame(0, $gastos->acciones);
        $this->assertTrue($gastos->fecha->isToday());
        $this->assertNotNull($gastos->ultima_at);

        $this->assertSame(1, ActividadDiaria::query()
            ->where('seccion', SeccionApp::Panel)->value('visitas'));
    }

    public function test_no_cuenta_los_prefetch_ni_las_recargas_parciales(): void
    {
        $usuario = User::factory()->admin()->create();

        $this->actingAs($usuario)
            ->withHeaders(['Purpose' => 'prefetch'])
            ->get(route('gastos.index'));

        $this->actingAs($usuario)
            ->withHeaders([
                Header::INERTIA => 'true',
                Header::PARTIAL_COMPONENT => 'gastos/Index',
                Header::PARTIAL_ONLY => 'gastos',
            ])
            ->get(route('gastos.index'));

        $this->assertDatabaseCount('actividad_diaria', 0);
    }

    public function test_un_cambio_guardado_suma_una_accion_y_uno_rechazado_no(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->from(route('appearance.edit'))
            ->put(route('tamanio-texto.update'), ['tamanio_texto' => 'grande'])
            ->assertSessionHasNoErrors();

        $this->actingAs($usuario)
            ->from(route('appearance.edit'))
            ->put(route('tamanio-texto.update'), ['tamanio_texto' => 'gigante'])
            ->assertSessionHasErrors();

        $cuenta = ActividadDiaria::query()->where('seccion', SeccionApp::Cuenta)->sole();
        $this->assertSame(1, $cuenta->acciones);
        $this->assertSame(0, $cuenta->visitas);
    }

    public function test_sin_sesion_no_se_registra_nada(): void
    {
        $this->get(route('login'))->assertOk();

        $this->assertDatabaseCount('actividad_diaria', 0);
    }

    public function test_entrar_con_contrasena_anota_el_ingreso_con_su_dispositivo(): void
    {
        $usuario = User::factory()->create();

        $this->withHeaders(['User-Agent' => self::IPHONE])
            ->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password']);

        $this->assertAuthenticated();

        $ingreso = Ingreso::query()->sole();
        $this->assertSame($usuario->id, $ingreso->user_id);
        $this->assertSame(MetodoIngreso::Contrasena, $ingreso->metodo);
        $this->assertSame(TipoDispositivo::Celular, $ingreso->dispositivo);
        $this->assertSame('Safari', $ingreso->navegador);
    }

    public function test_arma_las_estadisticas_por_usuario(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ana Admin']);
        $laura = User::factory()->create(['name' => 'Laura Dueña']);
        $nunca = User::factory()->create(['name' => 'Nunca Entró']);

        $this->actividad($laura, today()->subDays(2), SeccionApp::Gastos, visitas: 5, acciones: 2);
        $this->actividad($laura, today(), SeccionApp::Gastos, visitas: 3, acciones: 0);
        $this->actividad($laura, today(), SeccionApp::Cobranzas, visitas: 1, acciones: 1);
        $this->actividad($admin, today()->subDays(1), SeccionApp::Panel, visitas: 4, acciones: 0);
        // Fuera del período de 7 días: no cuenta en los números, sí en «desde».
        $this->actividad($laura, today()->subDays(20), SeccionApp::Contratos, visitas: 9, acciones: 9);

        Ingreso::query()->create([
            'user_id' => $laura->id, 'metodo' => MetodoIngreso::Google,
            'dispositivo' => TipoDispositivo::Celular, 'navegador' => 'Chrome',
        ]);
        Ingreso::query()->create([
            'user_id' => $admin->id, 'metodo' => MetodoIngreso::Contrasena,
            'dispositivo' => TipoDispositivo::Computadora, 'navegador' => 'Firefox',
        ]);

        // `actingAs` no dispara el ingreso; la visita a esta página sí suma
        // actividad, pero recién al terminar el request.
        $this->actingAs($admin)
            ->get(route('uso.index', ['dias' => 7]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('uso/Index')
                ->where('dias', 7)
                ->where('desde', today()->subDays(20)->format('d/m/Y'))
                ->where('resumen.usuarios', 3)
                ->where('resumen.activos', 2)
                ->where('resumen.sesiones', 2)
                ->where('resumen.visitas', 13)
                ->where('resumen.acciones', 3)
                ->where('resumen.celular', 50)
                ->has('por_dia', 7)
                ->where('por_dia.6.usuarios', 1)
                ->where('por_dia.6.visitas', 4)
                ->where('secciones.0.clave', 'gastos')
                ->where('usuarios.2.nombre', 'Nunca Entró')
                ->where('usuarios.2.ultima_vez', null)
                ->where('usuarios.2.dias_activos', 0)
                ->where('usuarios', fn ($usuarios) => collect($usuarios)
                    ->firstWhere('nombre', 'Laura Dueña')['dias_activos'] === 2)
                ->where('usuarios', function ($usuarios) {
                    $laura = collect($usuarios)->firstWhere('nombre', 'Laura Dueña');

                    return $laura['visitas'] === 9
                        && $laura['acciones'] === 3
                        && $laura['sesiones'] === 1
                        && $laura['dispositivo'] === 'Celular'
                        && $laura['ultimo_ingreso']['metodo'] === 'Google'
                        && $laura['por_dia'] === [0, 0, 0, 0, 7, 0, 5]
                        && $laura['secciones'][0]['clave'] === 'gastos';
                })
            );
    }

    public function test_un_periodo_que_no_esta_en_la_lista_cae_en_30_dias(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('uso.index', ['dias' => 1000]))
            ->assertInertia(fn (Assert $page) => $page->where('dias', 30)->has('por_dia', 30));
    }

    public function test_el_panel_del_admin_trae_el_resumen_de_uso_y_el_de_un_propietario_no(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actividad($admin, today(), SeccionApp::Gastos, visitas: 1, acciones: 0);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('uso.activos', 1)
                ->where('uso.usuarios', 1)
                ->has('uso.recientes', 1));

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('uso', null));
    }

    public function test_se_borra_lo_de_hace_mas_de_un_anio(): void
    {
        $usuario = User::factory()->create();
        $this->actividad($usuario, today()->subYear()->subDay(), SeccionApp::Gastos, visitas: 1, acciones: 0);
        $this->actividad($usuario, today()->subYear(), SeccionApp::Gastos, visitas: 1, acciones: 0);
        $viejo = Ingreso::query()->create([
            'user_id' => $usuario->id, 'metodo' => MetodoIngreso::Google,
            'dispositivo' => TipoDispositivo::Celular,
        ]);
        $viejo->forceFill(['created_at' => now()->subYear()->subDay()])->save();
        Ingreso::query()->create([
            'user_id' => $usuario->id, 'metodo' => MetodoIngreso::Google,
            'dispositivo' => TipoDispositivo::Celular,
        ]);

        $this->artisan('model:prune', ['--model' => [ActividadDiaria::class, Ingreso::class]])
            ->assertSuccessful();

        $this->assertSame(1, ActividadDiaria::query()->count());
        $this->assertSame(1, Ingreso::query()->count());
    }

    private function actividad(User $usuario, mixed $fecha, SeccionApp $seccion, int $visitas, int $acciones): void
    {
        ActividadDiaria::query()->create([
            'user_id' => $usuario->id,
            'fecha' => $fecha,
            'seccion' => $seccion,
            'visitas' => $visitas,
            'acciones' => $acciones,
            'ultima_at' => $fecha,
        ]);
    }
}
