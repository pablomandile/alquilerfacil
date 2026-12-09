<?php

namespace Tests\Feature;

use App\Models\Owner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AprobacionDeUsuariosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
    }

    public function test_una_cuenta_pendiente_solo_ve_la_pantalla_de_espera(): void
    {
        $pendiente = User::factory()->pendiente()->create();

        $this->actingAs($pendiente)->get(route('dashboard'))->assertRedirect(route('pendiente'));
        $this->actingAs($pendiente)->get(route('gastos.index'))->assertRedirect(route('pendiente'));
        $this->actingAs($pendiente)->get(route('profile.edit'))->assertRedirect(route('pendiente'));

        $this->actingAs($pendiente)->get(route('pendiente'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/Pendiente'));
    }

    public function test_una_cuenta_aprobada_que_va_a_la_espera_vuelve_al_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('pendiente'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_quien_se_registra_queda_pendiente(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Desconocido',
            'email' => 'nuevo@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::query()->where('email', 'nuevo@example.com')->sole();
        $this->assertNull($user->aprobado_at);
        $this->get(route('dashboard'))->assertRedirect(route('pendiente'));
    }

    public function test_registrarse_con_contrasena_y_el_email_de_un_dueno_no_alcanza(): void
    {
        // Sin verificar el email, cualquiera podría usar el de un dueño.
        Owner::factory()->create(['email' => 'laura@example.com']);

        $this->post(route('register.store'), [
            'name' => 'Impostor',
            'email' => 'laura@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertNull(User::query()->where('email', 'laura@example.com')->sole()->aprobado_at);
    }

    public function test_entrar_con_google_sin_ficha_queda_pendiente(): void
    {
        $this->fakeGoogle('alguien@gmail.com');

        $this->entrarConGoogle();

        $this->assertNull(User::query()->where('email', 'alguien@gmail.com')->sole()->aprobado_at);
    }

    public function test_entrar_con_google_con_el_email_de_una_ficha_entra_aprobado(): void
    {
        $ficha = Owner::factory()->create(['email' => 'laura@gmail.com']);
        $this->fakeGoogle('laura@gmail.com');

        $this->entrarConGoogle();

        $laura = User::query()->where('email', 'laura@gmail.com')->sole();
        $this->assertNotNull($laura->aprobado_at);
        $this->assertSame($laura->id, $ficha->fresh()?->user_id);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_cargar_la_ficha_de_alguien_que_espera_lo_aprueba(): void
    {
        $espera = User::factory()->pendiente()->create(['email' => 'martin@gmail.com']);

        Owner::factory()->create(['email' => 'martin@gmail.com']);

        $this->assertNotNull($espera->fresh()?->aprobado_at);
    }

    public function test_al_que_se_le_quito_el_acceso_no_vuelve_solo_al_entrar_con_google(): void
    {
        Owner::factory()->create(['email' => 'laura@gmail.com']);
        $this->fakeGoogle('laura@gmail.com');
        $this->entrarConGoogle();

        $laura = User::query()->where('email', 'laura@gmail.com')->sole();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('usuarios.revocar', $laura));
        $this->assertNull($laura->fresh()?->aprobado_at);

        auth()->logout();
        $this->entrarConGoogle();

        $this->assertNull($laura->fresh()?->aprobado_at);
    }

    public function test_el_admin_aprueba_quita_el_acceso_y_rechaza(): void
    {
        $admin = User::factory()->admin()->create();
        $ana = User::factory()->pendiente()->create(['name' => 'Ana']);
        $beto = User::factory()->pendiente()->create(['name' => 'Beto']);

        $this->actingAs($admin)
            ->get(route('usuarios.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('usuarios/Index')
                ->has('pendientes', 2)
                ->has('aprobados', 1)
                ->where('auth.usuariosPendientes', 2));

        $this->actingAs($admin)->post(route('usuarios.aprobar', $ana))->assertRedirect();
        $this->assertNotNull($ana->fresh()?->aprobado_at);
        $this->actingAs($ana->fresh())->get(route('dashboard'))->assertOk();

        $this->actingAs($admin)->post(route('usuarios.revocar', $ana))->assertRedirect();
        $this->assertNull($ana->fresh()?->aprobado_at);

        $this->actingAs($admin)->delete(route('usuarios.destroy', $beto))->assertRedirect();
        $this->assertModelMissing($beto);
    }

    public function test_no_se_borra_una_cuenta_aprobada_ni_se_toca_a_un_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $aprobado = User::factory()->create();
        $otroAdmin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('usuarios.destroy', $aprobado))->assertStatus(422);
        $this->actingAs($admin)->post(route('usuarios.revocar', $otroAdmin))->assertStatus(422);

        $this->assertModelExists($aprobado);
        $this->assertTrue($otroAdmin->fresh()?->estaAprobado());
    }

    public function test_un_propietario_no_gestiona_usuarios_ni_ve_cuantos_esperan(): void
    {
        User::factory()->pendiente()->create();
        $propietario = User::factory()->create();

        $this->actingAs($propietario)->get(route('usuarios.index'))->assertForbidden();
        $this->actingAs($propietario)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.usuariosPendientes', 0));
    }

    private function fakeGoogle(string $email): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access-token']),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'g-'.$email, 'email' => $email, 'email_verified' => true,
                'name' => 'Desde Google', 'picture' => null,
            ]),
        ]);
    }

    private function entrarConGoogle(): void
    {
        $this->withSession(['google_oauth_state' => 'estado'])
            ->get(route('google.callback', ['code' => 'c', 'state' => 'estado']));
    }
}
