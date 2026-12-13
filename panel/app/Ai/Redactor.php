<?php

namespace App\Ai;

/**
 * Araç çıktıları sağlayıcıya gitmeden önce gizli değerler maskelenir (karar #114): alan adına göre (password,
 * secret, token, key…) ve metin içinde (.env satırları, wp-config define'ları, özel anahtar blokları, bilinen
 * anahtar biçimleri). Amaç kazara sızıntıyı önlemek; maskelenmiş değerin varlığı ve adı modele görünür.
 */
final class Redactor
{
    private const KEY = '/(pass(word|wd)?|secret|token|private|api_?key|hook_key|totp|recovery|cookie|session_?id|credential|auth_key|salt)$/i';

    public static function value(mixed $v, string $key = ''): mixed
    {
        if ($key !== '' && preg_match(self::KEY, $key) && $v !== null && $v !== '' && ! is_bool($v)) {
            return '[gizli]';
        }
        if (is_array($v)) {
            $out = [];
            foreach ($v as $k => $x) {
                $out[$k] = self::value($x, is_string($k) ? $k : '');
            }

            return $out;
        }

        return is_string($v) ? self::text($v) : $v;
    }

    public static function text(string $s): string
    {
        // özel anahtar blokları
        $s = preg_replace('/-----BEGIN ([A-Z ]*)PRIVATE KEY-----.*?(-----END \1PRIVATE KEY-----|$)/s', '[gizli: özel anahtar]', $s) ?? $s;
        // KEY=değer / KEY: değer (.env, yaml, ini) — adı gizli anlamı taşıyorsa
        $s = preg_replace('/\b([A-Za-z0-9_.-]*(PASS(WORD|WD)?|SECRET|TOKEN|API_?KEY|PRIVATE_?KEY|AUTH_?KEY|SALT|CREDENTIALS?))(\s*[=:]\s*)("[^"\n]*"|\'[^\'\n]*\'|[^\s#\n]+)/i', '$1$4[gizli]', $s) ?? $s;
        // define('DB_PASSWORD', '…') (WordPress), $password = '…' (PHP)
        $s = preg_replace('/(define\(\s*[\'"][A-Z0-9_]*(PASSWORD|KEY|SALT|SECRET|TOKEN)[A-Z0-9_]*[\'"]\s*,\s*)([\'"]).*?\3/i', '$1$3[gizli]$3', $s) ?? $s;
        $s = preg_replace('/(\$[a-z_]*(pass(word)?|secret|token|api_?key)[a-z_]*\s*=\s*)([\'"]).*?\4/i', '$1$4[gizli]$4', $s) ?? $s;
        // bağlantı adreslerindeki parola: scheme://user:parola@host
        $s = preg_replace('#([a-z][a-z0-9+.-]*://[^\s:/@]+:)[^\s@/]+@#i', '$1[gizli]@', $s) ?? $s;
        // bilinen anahtar biçimleri
        $s = preg_replace('/\b(sk-[A-Za-z0-9_-]{20,}|sk-ant-[A-Za-z0-9_-]{20,}|AIza[0-9A-Za-z_-]{35}|AKIA[0-9A-Z]{16}|gh[pousr]_[A-Za-z0-9]{30,}|glpat-[A-Za-z0-9_-]{20,}|xox[abpr]-[A-Za-z0-9-]{10,}|np_[a-z0-9]{8}_[A-Za-z0-9]{40})\b/', '[gizli]', $s) ?? $s;
        $s = preg_replace('/(Authorization:\s*(Bearer|Basic)\s+)\S+/i', '$1[gizli]', $s) ?? $s;

        return $s;
    }
}
