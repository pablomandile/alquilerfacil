<?php

namespace App\Enums;

enum TipoDispositivo: string implements Etiquetable
{
    case Celular = 'celular';
    case Tablet = 'tablet';
    case Computadora = 'computadora';

    public function label(): string
    {
        return match ($this) {
            self::Celular => 'Celular',
            self::Tablet => 'Tablet',
            self::Computadora => 'Computadora',
        };
    }

    /**
     * A grandes rasgos, por el user agent: alcanza para saber si la app se usa
     * más en el celular o en la compu. El iPad moderno se presenta como Mac y
     * cae en computadora; no vale la pena adivinarlo.
     */
    public static function deAgente(?string $agente): self
    {
        $agente ??= '';

        return match (true) {
            (bool) preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agente) => self::Tablet,
            (bool) preg_match('/Mobi|iPhone|Android/i', $agente) => self::Celular,
            default => self::Computadora,
        };
    }

    /** El nombre del navegador, sin versión. */
    public static function navegadorDe(?string $agente): ?string
    {
        $agente ??= '';

        return match (true) {
            str_contains($agente, 'Edg') => 'Edge',
            str_contains($agente, 'OPR') || str_contains($agente, 'Opera') => 'Opera',
            str_contains($agente, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agente, 'Firefox') || str_contains($agente, 'FxiOS') => 'Firefox',
            str_contains($agente, 'Chrome') || str_contains($agente, 'CriOS') => 'Chrome',
            str_contains($agente, 'Safari') => 'Safari',
            default => null,
        };
    }
}
