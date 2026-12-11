<?php

namespace App\Support;

use App\Models\Policia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisos de la campana (app_notificaciones) y de Telegram, con las mismas
 * preferencias por agente y el mismo "modo prueba" que la app original.
 * Un fallo al avisar nunca deshace la acción: solo se registra en el log.
 */
class Avisos
{
    public function __construct(private Reglas $reglas) {}

    /** Aviso en la campana. $clave: ap, bajas, vacaciones, cambios… (NOTIF_MENU_KEYS). */
    public function campana(int $policiaId, string $tipo, string $mensaje, ?string $hash, ?string $clave): void
    {
        $prefs = $this->reglas->prefsAvisos($policiaId);
        if (! $prefs['appEnabled'] || ($clave !== null && ($prefs['appByKey'][$clave] ?? true) === false)) {
            return;
        }
        try {
            // Dentro de otra transacción va en un savepoint: si falla, no aborta lo demás.
            DB::transaction(fn () => DB::table('app_notificaciones')->insert([
                'id' => 'n_'.base_convert((string) (int) (microtime(true) * 1000), 10, 36).'_'.substr(bin2hex(random_bytes(4)), 0, 6),
                'user_id' => $policiaId,
                'type' => $tipo,
                'message' => $mensaje,
                'hash' => $hash,
                'created_at' => now(),
                'read' => false,
            ]));
        } catch (Throwable $e) {
            Log::warning('No se pudo guardar el aviso', ['error' => $e->getMessage()]);
        }
    }

    /** Mensaje de Telegram a un agente ("👤 Para: …" + texto). */
    public function telegram(?Policia $p, string $texto, string $clave, ?array $teclado = null): bool
    {
        if (! $p) {
            return false;
        }
        $prefs = $this->reglas->prefsAvisos((int) $p->id);
        if (($prefs['telegramByKey'][$clave] ?? true) === false) {
            return false;
        }
        $chat = Reglas::chatId($p->telegram_chat_id) ?? $this->reglas->chatIdRespaldo((int) $p->id);
        if (! $chat) {
            return false;
        }
        $num = $p->numero_interno ?: ($p->username ?: '#'.$p->id);
        $dest = trim((string) $p->nombre) !== '' ? "Nº {$num} · ".trim($p->nombre) : "Nº {$num}";

        return $this->enviar($chat, "👤 Para: {$dest}\n\n".trim($texto), $teclado);
    }

    /** Aviso en la campana a todo el plantel activo (notifyPlantel). */
    public function campanaPlantel(string $tipo, string $mensaje, ?string $hash, ?string $clave, ?int $excluir = null): void
    {
        $ids = DB::table('policias')
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->whereRaw("lower(coalesce(username, '')) <> 'admin' and lower(coalesce(nombre, '')) <> 'admin'")
            ->pluck('id');
        foreach ($ids as $id) {
            if ((int) $id !== $excluir) {
                $this->campana((int) $id, $tipo, $mensaje, $hash, $clave);
            }
        }
    }

    /** @param iterable<Policia> $policias */
    public function telegramVarios(iterable $policias, string $texto, string $clave): void
    {
        foreach ($policias as $p) {
            $this->telegram($p, $texto, $clave);
        }
    }

    public function enviar(string $chat, string $texto, ?array $teclado = null): bool
    {
        $tg = $this->reglas->telegram();
        $token = config('services.telegram.bot_token');
        if (! $tg['enabled'] || ! $token) {
            return false;
        }
        if ($tg['redirectAll']) {
            if (! $tg['redirectChatId']) {
                return false; // Modo prueba sin chat válido: no se envía a nadie.
            }
            if ($tg['redirectChatId'] !== $chat) {
                $texto = "🧪 Modo prueba · destino real: {$chat}\n\n".$texto;
                $chat = $tg['redirectChatId'];
            }
        }
        $texto = mb_strlen($texto) > 4000 ? mb_substr($texto, 0, 3990).'…' : $texto;
        $datos = ['chat_id' => $chat, 'text' => $texto];
        if ($teclado) {
            $datos['reply_markup'] = json_encode($teclado);
        }
        try {
            $res = Http::asForm()->timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", $datos);
            if (! $res->successful()) {
                Log::warning('Telegram rechazó el envío', ['chat' => $chat, 'respuesta' => $res->json('description')]);
            }

            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('No se pudo contactar con Telegram', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * A quién avisar de algo "pendiente de aprobación": el responsable directo;
     * si no tiene, admins y supervisores. (listAprobadoresTelegram)
     *
     * @return Policia[]
     */
    public function aprobadores(int $solicitanteId): array
    {
        $activo = fn (?Policia $p) => $p && ! $p->eliminado && $p->activo !== false;
        $sol = Policia::find($solicitanteId);
        $resp = $sol?->depende_de_id ? Policia::find($sol->depende_de_id) : null;
        if ($activo($resp)) {
            return (int) $resp->id === $solicitanteId ? [] : [$resp];
        }

        return Policia::query()->get()
            ->filter(fn (Policia $p) => $activo($p) && (int) $p->id !== $solicitanteId && ($p->isAdmin() || $p->isSupervisor()))
            ->values()
            ->all();
    }
}
