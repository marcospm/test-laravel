<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\CompensacionService;
use App\Support\Fechas;

class CompensacionController extends AusenciaController
{
    public function __construct(private CompensacionService $comp) {}

    protected function servicio(): AusenciaService
    {
        return $this->comp;
    }

    protected function cfg(): array
    {
        return [
            'ruta' => 'compensacion', 'modo' => 'turno', 'clave' => 'compensacion', 'excluir' => 'compensacionId',
            'titulo' => 'Días de compensación', 'corto' => 'Compensación', 'nueva' => 'Nuevo día de compensación',
            'flujoAprobacion' => true,
            'boton' => 'Pedir día', 'aplicada' => 'Si se aprueba, se marca en el cuadrante como DC',
            'creada' => 'Solicitud de compensación enviada. Queda pendiente de aprobación.', 'creadaAprobada' => 'Día de compensación creado y aprobado.',
            'aprobada' => 'Día de compensación aprobado y aplicado.', 'confirmarAprobar' => '¿Aprobar este día de compensación? Se aplicará en el cuadrante.',
            'confirmarCancelarAprobada' => '¿Cancelar el día aprobado? Se restaurará el turno de trabajo.',
            'varios' => 'tienes varios turnos; elige cuál quieres compensar.',
            'motivoObligatorio' => false,
        ];
    }

    protected function resumen(Policia $user): ?string
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);
        $s = $this->comp->saldo($user, $anio);

        $txt = "Saldo {$anio}: <strong>{$s['restantes']}</strong> de {$s['total']}";
        if (substr(Fechas::hoy(), 5, 2) === '12') {
            $n = $this->comp->saldo($user, $anio + 1);
            $txt .= ' · saldo '.($anio + 1).": <strong>{$n['restantes']}</strong> de {$n['total']}";
        }

        return $txt.'.';
    }

    protected function crear(Policia $user, array $data): object
    {
        return $this->comp->crear($user, $data['fecha'], $data['turno'], (string) ($data['motivo'] ?? ''));
    }
}
