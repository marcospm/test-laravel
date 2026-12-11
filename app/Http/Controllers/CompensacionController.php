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
            'boton' => 'Pedir día', 'aplicada' => 'Si se aprueba, se marca en el cuadrante como DC',
            'creada' => 'Solicitud de compensación creada.', 'creadaAprobada' => 'Día de compensación creado y aprobado.',
            'aprobada' => 'Día de compensación aprobado.', 'confirmarAprobar' => '¿Aprobar este día de compensación?',
            'confirmarCancelarAprobada' => '¿Cancelar el día aprobado? Se restaurará el turno de trabajo.',
            'varios' => 'tienes varios turnos; elige cuál quieres compensar.',
            'motivoObligatorio' => false,
        ];
    }

    protected function resumen(Policia $user): ?string
    {
        $s = $this->comp->saldo($user, (int) substr(Fechas::hoy(), 0, 4));

        return "Días de compensación este año: <strong>{$s['restantes']}</strong> restantes de {$s['total']} ({$s['usados']} usados)";
    }

    protected function crear(Policia $user, array $data): object
    {
        return $this->comp->crear($user, $data['fecha'], $data['turno'], (string) ($data['motivo'] ?? ''));
    }
}
