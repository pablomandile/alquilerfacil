/**
 * La escala de las tiras de actividad diaria (TiraActividad): secuencial de un
 * solo tono, el de la vista, en cuatro escalones de mezcla con el fondo de la
 * tarjeta. Vive acá para que la leyenda de la página y las tiras usen la misma.
 */
export const ESCALONES_ACTIVIDAD = [28, 52, 76, 100] as const;

export function tonoActividad(escalon: number): string {
    return `color-mix(in oklab, var(--tinte) ${escalon}%, var(--card-desde))`;
}
