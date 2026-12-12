<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\AusenciaService;
use App\Support\Fechas;

class ApController extends AusenciaController
{
    public function __construct(private ApService $ap) {}

    protected function servicio(): AusenciaService
    {
        return $this->ap;
    }

    protected function cfg(): array
    {
        return [
            'ruta' => 'ap', 'modo' => 'turno', 'clave' => 'ap', 'excluir' => 'apId',
            'titulo' => 'Asuntos personales (AP)', 'corto' => 'AP', 'nueva' => 'Nueva solicitud de AP',
            'flujoAprobacion' => true,
            'boton' => 'Nueva solicitud', 'aplicada' => 'Si se aprueba, se aplica en el cuadrante como AP',
            'creada' => 'Solicitud de AP enviada. Queda pendiente de aprobación.', 'creadaAprobada' => 'Solicitud de AP creada y aprobada.',
            'aprobada' => 'AP aprobada y aplicada.', 'confirmarAprobar' => '¿Aprobar esta solicitud de AP? Se aplicará en el cuadrante.',
            'confirmarCancelarAprobada' => '¿Cancelar la AP aprobada? Se restaurará el día a trabajo.',
            'varios' => 'tienes varios turnos; elige cuál solicitas como AP.',
        ];
    }

    protected function resumen(Policia $user): ?string
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);
        $txt = 'Días que aún puedes pedir este año: <strong>'.$this->ap->diasRestantes($user, $anio).'</strong>';
        // En diciembre ya se piden días del año siguiente: se enseñan los dos saldos.
        if (substr(Fechas::hoy(), 5, 2) === '12') {
            $txt .= ' · en '.($anio + 1).': <strong>'.$this->ap->diasRestantes($user, $anio + 1).'</strong>';
        }

        return $txt;
    }

    protected function crear(Policia $user, array $data): object
    {
        return $this->ap->crear($user, $data['fecha'], $data['turno'], $data['motivo']);
    }
}
