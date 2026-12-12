-- Tabla de caché de Laravel: guarda los contadores de los límites de intentos
-- (login, PIN de Configuraciones, contraseña, pruebas de Telegram...).
-- Sin ella, en Wasmer esos límites no cuentan entre peticiones.
-- Ejecutar una vez en el SQL Editor de Supabase. Se puede repetir sin problema.

CREATE TABLE IF NOT EXISTS public.cache (
  key varchar(255) PRIMARY KEY,
  value text NOT NULL,
  expiration integer NOT NULL
);
CREATE INDEX IF NOT EXISTS cache_expiration_index ON public.cache (expiration);

CREATE TABLE IF NOT EXISTS public.cache_locks (
  key varchar(255) PRIMARY KEY,
  owner varchar(255) NOT NULL,
  expiration integer NOT NULL
);
CREATE INDEX IF NOT EXISTS cache_locks_expiration_index ON public.cache_locks (expiration);

-- Solo la usa Laravel (conexión directa). La app del navegador (anon/authenticated) no la ve.
ALTER TABLE public.cache ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.cache_locks ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.cache, public.cache_locks FROM anon, authenticated;
