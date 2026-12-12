<?php

namespace App\Support;

use App\Models\Policia;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ejecuta consultas "como" el agente conectado, igual que la app original con su JWT:
 * rol `authenticated` y auth.uid() = policias.auth_user_id. Así se aplican las mismas
 * políticas RLS y las funciones SQL (app_resolver_ausencia…) saben quién actúa.
 * Todo va en una transacción; al terminar, la conexión vuelve a su rol normal.
 *
 * Impersonación (como en la app original): la sesión de base de datos sigue siendo la del
 * administrador (auth.uid() = admin) y app_impersonacion dice a quién representa. Así
 * current_policia_id() es el agente, auth_policia_id() el administrador, y la auditoría
 * de cada cambio guarda quién lo hizo de verdad y a nombre de quién.
 */
class ComoUsuario
{
    /**
     * Igual que run(), pero sin el rol `authenticated`: para escrituras que la app ya ha autorizado
     * en PHP y que las políticas RLS reservan al mando (p. ej. aplicar un cambio de turno aprobado
     * por el responsable directo, o deshacerlo cuando lo cancela el propio agente).
     * auth.uid() sigue siendo el agente, así que los triggers y la auditoría saben quién actúa.
     */
    public static function autorizado(Policia $user, Closure $fn): mixed
    {
        return self::run($user, $fn, true);
    }

    public static function run(Policia $user, Closure $fn, bool $privilegiado = false): mixed
    {
        $admin = self::impersonador($user);
        $sub = (string) ($admin?->auth_user_id ?: $user->auth_user_id);
        if ($sub === '') {
            throw new ErrorNegocio('Tu usuario no está enlazado con Supabase Authentication.');
        }

        try {
            return DB::transaction(function () use ($user, $fn, $privilegiado, $admin, $sub) {
                self::marcarImpersonacion($user, $admin);
                $claims = json_encode(['sub' => $sub, 'role' => 'authenticated']);
                DB::select(
                    "select set_config('request.jwt.claims', ?, true), set_config('request.jwt.claim.sub', ?, true), set_config('request.jwt.claim.role', 'authenticated', true)",
                    [$claims, $sub],
                );
                if (! $privilegiado) {
                    DB::statement('set local role authenticated');
                }

                return $fn();
            });
        } catch (QueryException $e) {
            throw new ErrorNegocio(self::mensaje($e), previous: $e);
        }
    }

    /**
     * Administrador que está actuando como $user en esta sesión (o null).
     * Solo cuenta si $user es el usuario de la sesión y el administrador sigue activo.
     */
    public static function impersonador(Policia $user): ?Policia
    {
        try {
            if (! app()->bound('request') || ! request()->hasSession() || (int) Auth::id() !== (int) $user->id) {
                return null;
            }
            $id = (int) request()->session()->get('impersonador_id', 0);
        } catch (Throwable) {
            return null;
        }
        if (! $id || $id === (int) $user->id || ! self::hayTablaImpersonacion()) {
            return null;
        }
        $admin = Policia::find($id);

        return $admin && $admin->isAdmin() && ! $admin->eliminado && $admin->activo !== false && $admin->auth_user_id ? $admin : null;
    }

    /**
     * Deja app_impersonacion como corresponde antes de cambiar de rol:
     * con impersonación, la fila del administrador apunta al agente; sin ella, un administrador
     * no arrastra una impersonación vieja (si no, sus acciones quedarían a nombre de otro).
     */
    private static function marcarImpersonacion(Policia $user, ?Policia $admin): void
    {
        if (! self::hayTablaImpersonacion()) {
            return;
        }
        if ($admin) {
            $ok = DB::table('app_impersonacion')->where('auth_user_id', $admin->auth_user_id)
                ->where('objetivo_id', $user->id)->where('admin_policia_id', $admin->id)->exists();
            if (! $ok) {
                DB::statement(
                    'insert into public.app_impersonacion (auth_user_id, admin_policia_id, objetivo_id) values (?, ?, ?)
                     on conflict (auth_user_id) do update set objetivo_id = excluded.objetivo_id, admin_policia_id = excluded.admin_policia_id, iniciado_en = now()',
                    [$admin->auth_user_id, $admin->id, $user->id],
                );
            }
        } elseif ($user->auth_user_id && $user->isAdmin()) {
            DB::table('app_impersonacion')->where('auth_user_id', $user->auth_user_id)->delete();
        }
    }

    public static function hayTablaImpersonacion(): bool
    {
        static $hay = null;

        return $hay ??= (bool) rescue(fn () => DB::selectOne("select to_regclass('public.app_impersonacion') is not null as hay")->hay, false, false);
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
        // Errores de estructura (columna o tabla que falta, SQLSTATE 42xxx): no son para el usuario.
        $estado = $e instanceof QueryException ? (string) ($e->errorInfo[0] ?? $e->getCode()) : '';
        if (str_starts_with($estado, '42')) {
            report($e);

            return 'No se pudo guardar por un problema de la base de datos. Avisa al administrador.';
        }

        return $txt ?: 'No se pudo guardar.';
    }
}
