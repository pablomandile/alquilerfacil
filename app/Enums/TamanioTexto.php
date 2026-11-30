<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Tamaño de letra de la app, elegible desde Ajustes → Apariencia.
 *
 * Tres opciones y la del medio por defecto: nadie hereda el tamaño chico, se
 * elige. Es la escala de uso general (no la de MiSalud, pensada para personas
 * mayores), así que el default es el tamaño habitual de una web y quien ya usaba
 * la app no ve ningún cambio hasta que elija otro.
 *
 * Los valores son porcentajes y no píxeles, y eso no es cosmético. Un
 * `font-size: 18px` en la raíz **pisa** el tamaño que la persona ya configuró en
 * su navegador. Con un porcentaje, las dos preferencias se multiplican: quien
 * puso el navegador en 120 % y acá elige "Grande" termina en 135 %.
 *
 * Tailwind mide en `rem`, así que mover la raíz escala la tipografía **y** el
 * espaciado. Lo que **no** escala son los breakpoints (`md:`), porque las media
 * queries se miden en px contra el viewport.
 */
enum TamanioTexto: string
{
    /**
     * El valor por defecto, como constante.
     *
     * Duplica a `porDefecto()` porque un inicializador de propiedad —el
     * `$attributes` de User— solo admite expresiones constantes.
     */
    public const string PORDEFECTO = 'normal';

    case Pequenio = 'pequenio';
    case Normal = 'normal';
    case Grande = 'grande';

    public static function porDefecto(): self
    {
        return self::from(self::PORDEFECTO);
    }

    /**
     * Devuelve el caso, o el de por defecto si el valor no es ninguno.
     *
     * Una cookie la escribe el cliente y puede traer cualquier cosa; un valor
     * desconocido tiene que caer en el default y no romper la página.
     */
    public static function desde(?string $valor): self
    {
        return self::tryFrom((string) $valor) ?? self::porDefecto();
    }

    /**
     * Porcentaje que se aplica al `font-size` de `:root`.
     */
    public function porcentaje(): string
    {
        return match ($this) {
            self::Pequenio => '87.5%',
            self::Normal => '100%',
            self::Grande => '112.5%',
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pequenio => 'Pequeño',
            self::Normal => 'Normal',
            self::Grande => 'Grande',
        };
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::Pequenio => 'Entra más información en pantalla.',
            self::Normal => 'El tamaño habitual. Es el que viene puesto.',
            self::Grande => 'Más fácil de leer, sobre todo en el celular.',
        };
    }

    /**
     * El porcentaje como número, para que el selector muestre cada opción a su
     * tamaño real.
     */
    public function escala(): float
    {
        return (float) rtrim($this->porcentaje(), '%');
    }

    /**
     * Para el selector de Ajustes, en orden de menor a mayor.
     *
     * @return list<array{valor: string, etiqueta: string, descripcion: string, escala: float}>
     */
    public static function opciones(): array
    {
        return array_map(static fn (self $caso): array => [
            'valor' => $caso->value,
            'etiqueta' => $caso->etiqueta(),
            'descripcion' => $caso->descripcion(),
            'escala' => $caso->escala(),
        ], self::cases());
    }
}
