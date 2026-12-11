<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Guarda los errores inesperados en app_auditoria con una referencia corta para localizarlos. */
class RegistroErrores
{
    private static ?string $ref = null;

    private static bool $guardando = false;

    public static function ref(): string
    {
        return self::$ref ??= strtoupper(Str::random(8));
    }

    public static function guardar(Throwable $e): void
    {
        if (self::$guardando || $e instanceof ErrorNegocio) {
            return;
        }
        self::$guardando = true;
        try {
            $u = rescue(fn () => auth()->user(), null, false);
            DB::table('app_auditoria')->insert([
                'accion' => 'error_app', 'actor_id' => $u?->id, 'actor_label' => $u ? ($u->nombre ?: $u->username) : null,
                'resumen' => 'Error '.self::ref().': '.mb_substr(class_basename($e).' · '.$e->getMessage(), 0, 300),
                'detalle' => mb_substr(rescue(fn () => request()->method().' '.request()->path(), '', false).' · '.basename($e->getFile()).':'.$e->getLine(), 0, 500),
                'canal' => 'app',
            ]);
        } catch (Throwable) {
            // Si la base de datos no responde, queda solo en el log.
        } finally {
            self::$guardando = false;
        }
    }
}
