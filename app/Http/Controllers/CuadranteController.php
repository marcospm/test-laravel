<?php

namespace App\Http\Controllers;

use App\Services\TurnoExtraService;
use App\Support\CuadranteRepository;
use Illuminate\Http\Request;

class CuadranteController extends Controller
{
    public function mensual(Request $request, CuadranteRepository $repo)
    {
        $hoy = now(config('cuadrante.timezone'))->toDateString();
        [$year, $month] = array_map('intval', explode('-', substr($hoy, 0, 7)));

        $mes = (string) $request->query('mes', '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            [$year, $month] = [(int) $m[1], (int) $m[2]];
        }

        $user = $request->user();
        $soloMio = $request->query('mine') === '1';
        $vista = $repo->vistaMensual($year, $month, $hoy);

        $datos = [
            'vista' => $vista,
            'user' => $user,
            'soloMio' => $soloMio,
            'opcionesMes' => $this->opcionesMes($year),
        ];

        if ($soloMio) {
            $fila = collect($vista['filas'])->firstWhere('policiaId', (int) $user->id);

            return view('cuadrante.mio', $datos + ['fila' => $fila]);
        }

        return view('cuadrante.mensual', $datos + [
            'puedeCrearExtra' => app(TurnoExtraService::class)->puedeEnlaceDotacion($user),
        ]);
    }

    /** Consulta del plantel sin sesión, la misma que vista.html de la app anterior. */
    public function vista(Request $request, CuadranteRepository $repo)
    {
        $hoy = now(config('cuadrante.timezone'))->toDateString();
        [$year, $month] = array_map('intval', explode('-', substr($hoy, 0, 7)));
        $mes = (string) $request->query('mes', '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            [$year, $month] = [(int) $m[1], (int) $m[2]];
        }

        return response()
            ->view('vista', [
                'vista' => $repo->vistaMensual($year, $month, $hoy, true),
                'vacantes' => $repo->filasVacantes($year, $month),
                'opcionesMes' => $this->opcionesMes($year),
                'dia' => ctype_digit((string) $request->query('dia')) ? (int) $request->query('dia') : null,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /** Desplegable de meses: del año anterior al siguiente al seleccionado. */
    private function opcionesMes(int $year): array
    {
        $out = [];
        $hoy = (int) now(config('cuadrante.timezone'))->format('Y');
        for ($y = min($year, $hoy) - 1; $y <= max($year, $hoy) + 1; $y++) {
            for ($mo = 1; $mo <= 12; $mo++) {
                $out[sprintf('%04d-%02d', $y, $mo)] = ucfirst(\App\Support\CuadranteMensual::MESES[$mo]).' '.$y;
            }
        }

        return $out;
    }
}
