<?php

namespace App\Support;

/** Contenido de la web pública (meta.webContent), con los mismos valores por defecto que la app anterior. */
class WebContent
{
    public static function defecto(): array
    {
        return json_decode(file_get_contents(resource_path('data/web_defecto.json')), true);
    }

    private static function s(mixed $v, string $def = ''): string
    {
        $s = trim((string) (is_scalar($v) ? $v : ''));

        return $s !== '' ? $s : $def;
    }

    private static function lista(mixed $a, int $max): array
    {
        return array_slice(array_values(array_filter(array_map(fn ($x) => trim((string) (is_scalar($x) ? $x : '')), is_array($a) ? $a : []), 'strlen')), 0, $max);
    }

    /** Normaliza (mismas reglas que mergeWebContent). */
    public static function normalizar(mixed $raw): array
    {
        $d = self::defecto();
        $r = is_array($raw) ? $raw : [];
        $h = array_merge($d['hero'], (array) ($r['hero'] ?? []));
        $c = (array) ($r['contact'] ?? []);
        $i = (array) ($r['info'] ?? []);
        $f = (array) ($r['footer'] ?? []);
        $phones = array_slice(array_values(array_filter(array_map(function ($p) {
            $l = self::s($p['label'] ?? '');
            $t = preg_replace('/\s+/', '', self::s($p['tel'] ?? ''));

            return $l === '' && $t === '' ? null : ['label' => $l ?: $t, 'tel' => $t ?: preg_replace('/[^\d+]/', '', $l)];
        }, is_array($c['phones'] ?? null) ? $c['phones'] : $d['contact']['phones']))), 0, 10);
        $social = array_slice(array_values(array_filter(array_map(function ($l) {
            $label = self::s($l['label'] ?? '');
            $href = self::s($l['href'] ?? '');

            return $label !== '' && preg_match('#^https?://#i', $href) ? ['label' => $label, 'href' => $href] : null;
        }, is_array($c['social'] ?? null) ? $c['social'] : $d['contact']['social']))), 0, 20);
        $secs = [];
        foreach (array_slice(is_array($i['sections'] ?? null) && $i['sections'] ? $i['sections'] : $d['info']['sections'], 0, 20) as $n => $s) {
            $s = (array) $s;
            $kind = in_array($s['kind'] ?? '', ['bullets', 'rich', 'cards'], true) ? $s['kind'] : 'bullets';
            $base = ['id' => self::s($s['id'] ?? '', 'sec_'.($n + 1)), 'summary' => self::s($s['summary'] ?? '', 'Secció '.($n + 1)), 'kind' => $kind];
            $secs[] = $base + match ($kind) {
                'cards' => ['cards' => array_slice(array_values(array_filter(array_map(fn ($c) => self::s($c['title'] ?? '') === '' && self::s($c['body'] ?? '') === '' ? null
                    : ['title' => self::s($c['title'] ?? '', 'Sense títol'), 'body' => self::s($c['body'] ?? '')], is_array($s['cards'] ?? null) ? $s['cards'] : []))), 0, 40)],
                'rich' => ['paragraphs' => self::lista($s['paragraphs'] ?? [], 20), 'bullets' => self::lista($s['bullets'] ?? [], 40), 'note' => self::s($s['note'] ?? '')],
                default => ['items' => self::lista($s['items'] ?? [], 60)],
            };
        }

        return [
            'brandShort' => self::s($r['brandShort'] ?? '', $d['brandShort']), 'intranetLabel' => self::s($r['intranetLabel'] ?? '', $d['intranetLabel']),
            'hero' => ['title' => self::s($h['title'], $d['hero']['title']), 'lead' => self::s($h['lead'], $d['hero']['lead']), 'logoSrc' => self::s($h['logoSrc'], $d['hero']['logoSrc']),
                'ctaPrimaryLabel' => self::s($h['ctaPrimaryLabel'], $d['hero']['ctaPrimaryLabel']), 'ctaPrimaryTel' => preg_replace('/\s+/', '', self::s($h['ctaPrimaryTel'], $d['hero']['ctaPrimaryTel'])),
                'ctaSecondaryLabel' => self::s($h['ctaSecondaryLabel'], $d['hero']['ctaSecondaryLabel'])],
            'contact' => ['addressLabel' => self::s($c['addressLabel'] ?? '', $d['contact']['addressLabel']), 'address' => self::s($c['address'] ?? '', $d['contact']['address']),
                'phoneLabel' => self::s($c['phoneLabel'] ?? '', $d['contact']['phoneLabel']), 'phones' => $phones ?: $d['contact']['phones'],
                'emailLabel' => self::s($c['emailLabel'] ?? '', $d['contact']['emailLabel']), 'email' => self::s($c['email'] ?? '', $d['contact']['email']),
                'socialLabel' => self::s($c['socialLabel'] ?? '', $d['contact']['socialLabel']), 'social' => $social ?: $d['contact']['social']],
            'info' => ['title' => self::s($i['title'] ?? '', $d['info']['title']), 'lead' => self::s($i['lead'] ?? '', $d['info']['lead']), 'sections' => $secs],
            'footer' => ['line' => self::s($f['line'] ?? '', $d['footer']['line']), 'meta' => self::s($f['meta'] ?? '', $d['footer']['meta'])],
        ];
    }

    public static function actual(AppState $state): array
    {
        return self::normalizar($state->meta()['webContent'] ?? null);
    }
}
