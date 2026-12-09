<?php

namespace App\Enums;

/**
 * Las partes de la app, como las ve quien la usa: lo que se cuenta en las
 * estadísticas de uso. Cada ruta cae en una por el primer tramo de su nombre;
 * las que no son de ninguna (entrar, salir, los enlaces compartidos) no se
 * cuentan.
 */
enum SeccionApp: string implements Etiquetable
{
    case Panel = 'panel';
    case Propiedades = 'propiedades';
    case Contratos = 'contratos';
    case Ajustes = 'ajustes';
    case Cobranzas = 'cobranzas';
    case Gastos = 'gastos';
    case Liquidaciones = 'liquidaciones';
    case Propietarios = 'propietarios';
    case Inquilinos = 'inquilinos';
    case Indices = 'indices';
    case Cuenta = 'cuenta';
    case Usuarios = 'usuarios';
    case Uso = 'uso';

    public function label(): string
    {
        return match ($this) {
            self::Panel => 'Panel',
            self::Propiedades => 'Propiedades',
            self::Contratos => 'Contratos',
            self::Ajustes => 'Ajustes de alquiler',
            self::Cobranzas => 'Cobranzas',
            self::Gastos => 'Gastos',
            self::Liquidaciones => 'Liquidaciones',
            self::Propietarios => 'Propietarios',
            self::Inquilinos => 'Inquilinos',
            self::Indices => 'Índices',
            self::Cuenta => 'Su cuenta',
            self::Usuarios => 'Usuarios',
            self::Uso => 'Uso de la app',
        };
    }

    /**
     * La sección de una ruta, por su nombre. Los documentos, el seguimiento con
     * la administración y los pagos cuentan para la pantalla donde se ven.
     */
    public static function deRuta(?string $nombre): ?self
    {
        if ($nombre === null) {
            return null;
        }

        return match (explode('.', $nombre)[0]) {
            'dashboard' => self::Panel,
            'propiedades', 'administracion', 'mensaje-inquilino' => self::Propiedades,
            'contratos', 'documentos' => self::Contratos,
            'ajustes' => self::Ajustes,
            'cobranzas', 'pagos' => self::Cobranzas,
            'gastos' => self::Gastos,
            'liquidaciones' => self::Liquidaciones,
            'propietarios' => self::Propietarios,
            'inquilinos' => self::Inquilinos,
            'indices' => self::Indices,
            'profile', 'security', 'user-password', 'appearance', 'tamanio-texto', 'two-factor' => self::Cuenta,
            'usuarios' => self::Usuarios,
            'uso' => self::Uso,
            // `passkey.login` es para entrar; las demás, para manejar las propias.
            'passkey' => $nombre === 'passkey.login' || $nombre === 'passkey.login-options' ? null : self::Cuenta,
            default => null,
        };
    }
}
