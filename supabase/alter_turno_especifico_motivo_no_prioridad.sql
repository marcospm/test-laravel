-- Motivo por el que un turno específico no cuenta para la prioridad de horas extra.
-- Copia del archivo del original (cuadrante/supabase/). Sin esta columna, Laravel guarda
-- el turno igualmente pero pierde el motivo.
-- Ejecutar una vez en el SQL Editor de Supabase. Se puede repetir sin problema.

ALTER TABLE public.app_solicitudes_turno_especifico
  ADD COLUMN IF NOT EXISTS motivo_no_prioridad text;
