<?php

namespace Tests\Unit;

use App\Enums\MetodoIngreso;
use App\Enums\SeccionApp;
use App\Enums\TipoDispositivo;
use PHPUnit\Framework\TestCase;

class SeccionYDispositivoTest extends TestCase
{
    public function test_cada_ruta_cae_en_la_seccion_donde_se_ve(): void
    {
        $this->assertSame(SeccionApp::Panel, SeccionApp::deRuta('dashboard'));
        $this->assertSame(SeccionApp::Propiedades, SeccionApp::deRuta('administracion.entradas.store'));
        $this->assertSame(SeccionApp::Contratos, SeccionApp::deRuta('documentos.show'));
        $this->assertSame(SeccionApp::Cobranzas, SeccionApp::deRuta('pagos.store'));
        $this->assertSame(SeccionApp::Cuenta, SeccionApp::deRuta('profile.update'));
        $this->assertSame(SeccionApp::Cuenta, SeccionApp::deRuta('passkey.store'));

        $this->assertNull(SeccionApp::deRuta('login.store'));
        $this->assertNull(SeccionApp::deRuta('passkey.login'));
        $this->assertNull(SeccionApp::deRuta(null));
    }

    public function test_el_metodo_de_ingreso_sale_de_la_ruta(): void
    {
        $this->assertSame(MetodoIngreso::Google, MetodoIngreso::deRuta('google.callback'));
        $this->assertSame(MetodoIngreso::Contrasena, MetodoIngreso::deRuta('two-factor.login.store'));
        $this->assertSame(MetodoIngreso::Recordado, MetodoIngreso::deRuta('gastos.index'));
    }

    public function test_reconoce_el_dispositivo_y_el_navegador(): void
    {
        $android = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';
        $tablet = 'Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
        $windows = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0';

        $this->assertSame(TipoDispositivo::Celular, TipoDispositivo::deAgente($android));
        $this->assertSame(TipoDispositivo::Tablet, TipoDispositivo::deAgente($tablet));
        $this->assertSame(TipoDispositivo::Computadora, TipoDispositivo::deAgente($windows));
        $this->assertSame(TipoDispositivo::Computadora, TipoDispositivo::deAgente(null));

        $this->assertSame('Chrome', TipoDispositivo::navegadorDe($android));
        $this->assertSame('Edge', TipoDispositivo::navegadorDe($windows));
        $this->assertNull(TipoDispositivo::navegadorDe('curl/8.0'));
    }
}
