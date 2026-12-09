<?php

namespace App\Enums;

/** Cómo empezó una sesión. */
enum MetodoIngreso: string implements Etiquetable
{
    case Contrasena = 'contrasena';
    case Google = 'google';
    case Passkey = 'passkey';
    case Registro = 'registro';
    /** Volvió con la sesión vencida y la cookie de «recordarme» lo hizo entrar solo. */
    case Recordado = 'recordado';

    public function label(): string
    {
        return match ($this) {
            self::Contrasena => 'Contraseña',
            self::Google => 'Google',
            self::Passkey => 'Llave de acceso',
            self::Registro => 'Registro',
            self::Recordado => 'Sesión recordada',
        };
    }

    /** El método, por la ruta donde se disparó el ingreso. */
    public static function deRuta(?string $nombre): self
    {
        return match ($nombre) {
            'login.store', 'two-factor.login.store' => self::Contrasena,
            'google.callback' => self::Google,
            'passkey.login' => self::Passkey,
            'register.store' => self::Registro,
            default => self::Recordado,
        };
    }
}
