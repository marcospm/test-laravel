<?php

namespace App\Support;

use App\Models\Policia;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ejecuta consultas "como" el agente conectado, igual que la app original con su JWT:
 * rol `authenticated` y auth.uid() = policias.auth_user_id. Así se aplican las mismas
 * políticas RLS y las funciones SQL (app_resolver_ausencia…) saben quién actúa.
 * Todo va en una transacción; al terminar, la conexión vuelve a su rol normal.
 */
class ComoUsuario
{
    public static function run(Policia $user, Closure $fn): mixed
    {
        if (! $user->auth_user_id) {
            throw new ErrorNegocio('Tu usuario no está enlazado con Supabase Authentication.');
        }

        try {
            return DB::transaction(function () use ($user, $fn) {
                $sub = (string) $user->auth_user_id;
                $claims = json_encode(['sub' => $sub, 'role' => 'authenticated']);
                DB::select(
                    "select set_config('request.jwt.claims', ?, true), set_config('request.jwt.claim.sub', ?, true), set_config('request.jwt.claim.role', 'authenticated', true)",
                    [$claims, $sub],
                );
                DB::statement('set local role authenticated');

                return $fn();
            });
        } catch (QueryException $e) {
            throw new ErrorNegocio(self::mensaje($e), previous: $e);
        }
    }

    /** Texto del RAISE EXCEPTION de Postgres, sin detalles técnicos. */
    public static function mensaje(Throwable $e): string
    {
        $raw = $e instanceof QueryException ? ($e->errorInfo[2] ?? $e->getMessage()) : $e->getMessage();
        if (preg_match('/ERROR:\s+(.+?)(?:\n|$)/u', (string) $raw, $m)) {
            $txt = trim($m[1]);
        } else {
            $txt = trim(strtok((string) $raw, "\n"));
        }
        if (str_contains($txt, 'row-level security') || str_contains($txt, 'permission denied')) {
            report($e);

            return 'No tienes permiso para esta acción.';
        }

        return $txt ?: 'No se pudo guardar.';
    }
}
