<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TamanioTexto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TamanioTextoTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_default_es_el_del_medio(): void
    {
        $this->assertSame(TamanioTexto::Normal, TamanioTexto::porDefecto());
        $this->assertSame(TamanioTexto::Normal, User::factory()->create()->tamanio_texto);
        $this->assertSame(TamanioTexto::Normal, TamanioTexto::cases()[1]);
    }

    /*
     * En porcentaje y no en px: un tamaño en px pisa el que la persona ya
     * configuró en su navegador. Si esto cambia a px, se rompe esa composición
     * sin que se note.
     */
    public function test_los_tamanios_son_porcentajes(): void
    {
        foreach (TamanioTexto::cases() as $caso) {
            $this->assertStringEndsWith('%', $caso->porcentaje());
        }

        $this->assertSame('100%', TamanioTexto::Normal->porcentaje());
    }

    public function test_el_atributo_viene_en_el_html_sin_javascript(): void
    {
        $this->assertStringContainsString('data-texto="normal"', $this->get('/login')->getContent());
    }

    public function test_un_invitado_elige_y_queda_en_la_cookie(): void
    {
        $this->put(route('tamanio-texto.update'), ['tamanio_texto' => 'grande'])
            ->assertRedirect()
            ->assertCookie('tamanio_texto', 'grande', encrypted: false);

        $this->assertStringContainsString(
            'data-texto="grande"',
            $this->withUnencryptedCookie('tamanio_texto', 'grande')->get('/login')->getContent(),
        );
    }

    public function test_con_sesion_se_guarda_en_la_cuenta(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->put(route('tamanio-texto.update'), ['tamanio_texto' => 'pequenio'])
            ->assertRedirect();

        $this->assertSame(TamanioTexto::Pequenio, $usuario->refresh()->tamanio_texto);
    }

    /*
     * El caso que motiva la columna: entrar desde otro dispositivo, sin la
     * cookie, y que venga con el tamaño elegido.
     */
    public function test_manda_la_cuenta_por_encima_de_la_cookie(): void
    {
        $usuario = User::factory()->create(['tamanio_texto' => TamanioTexto::Grande]);

        $html = $this->actingAs($usuario)
            ->withUnencryptedCookie('tamanio_texto', 'pequenio')
            ->get(route('dashboard'))
            ->getContent();

        $this->assertStringContainsString('data-texto="grande"', $html);
    }

    public function test_rechaza_un_tamanio_que_no_existe(): void
    {
        $this->put(route('tamanio-texto.update'), ['tamanio_texto' => 'gigante'])
            ->assertSessionHasErrors('tamanio_texto');
    }

    public function test_una_cookie_con_basura_cae_en_el_default(): void
    {
        $this->assertStringContainsString(
            'data-texto="normal"',
            $this->withUnencryptedCookie('tamanio_texto', 'jajaja')->get('/login')->getContent(),
        );
    }

    public function test_ajustes_recibe_las_tres_opciones_con_su_escala(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('appearance.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tamanioTexto', 'normal')
                ->has('tamaniosTexto', 3)
                ->where('tamaniosTexto.0.escala', 87.5)
                ->where('tamaniosTexto.2.valor', 'grande'));
    }

    /*
     * La cuenta de la demo es compartida: un visitante no le cambia la letra a
     * los demás, pero a él sí le queda por la cookie.
     */
    public function test_en_la_demo_no_toca_la_cuenta_compartida(): void
    {
        config(['demo.enabled' => true]);
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->put(route('tamanio-texto.update'), ['tamanio_texto' => 'grande'])
            ->assertCookie('tamanio_texto', 'grande', encrypted: false);

        $this->assertSame(TamanioTexto::Normal, $usuario->refresh()->tamanio_texto);

        $this->assertStringContainsString(
            'data-texto="grande"',
            $this->actingAs($usuario)->withUnencryptedCookie('tamanio_texto', 'grande')
                ->get(route('dashboard'))->getContent(),
        );
    }
}
