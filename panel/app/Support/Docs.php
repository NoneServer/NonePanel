<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Kullanım kılavuzu (karar #118). Kaynak: resources/docs/<dil>/<panel>/<konu>.md (panel = root | user).
 * Dosyanın başında basit bir üst bilgi bloğu:
 *   ---
 *   title: Hesaplar
 *   section: Hesaplar
 *   order: 20
 *   routes: accounts.index, accounts.create
 *   summary: Tek satırlık açıklama
 *   ---
 * Aynı dosyalardan nonepanel.noneserver.com kılavuzu üretilir (tools/site_build.py). Dil dosyası yoksa Türkçesi gösterilir.
 */
final class Docs
{
    public const SECTIONS_ORDER = ['Başlangıç', 'Getting started'];

    public static function lang(): string
    {
        return app()->getLocale() === 'en' ? 'en' : 'tr';
    }

    private static function dir(string $lang, string $panel): string
    {
        return resource_path('docs/'.$lang.'/'.$panel);
    }

    /** @return array<string, array{slug: string, title: string, section: string, order: int, routes: array, summary: string, body: string, lang: string}> */
    public static function all(string $panel, ?string $lang = null): array
    {
        $lang ??= self::lang();
        $key = 'docs.'.$lang.'.'.$panel.'.'.self::stamp($panel);

        return Cache::remember($key, 3600, function () use ($lang, $panel) {
            $docs = [];
            foreach (['tr', $lang] as $l) { // önce Türkçe, üstüne istenen dil (eksik çeviri Türkçe kalır)
                foreach (glob(self::dir($l, $panel).'/*.md') ?: [] as $f) {
                    $d = self::parse((string) file_get_contents($f));
                    $d['slug'] = basename($f, '.md');
                    $d['lang'] = $l;
                    $docs[$d['slug']] = $d;
                }
            }
            uasort($docs, fn ($a, $b) => [$a['order'], $a['title']] <=> [$b['order'], $b['title']]);

            return $docs;
        });
    }

    /** dosyalar değişince önbellek kendiliğinden yenilensin */
    private static function stamp(string $panel): string
    {
        $m = 0;
        foreach (['tr', 'en'] as $l) {
            foreach (glob(self::dir($l, $panel).'/*.md') ?: [] as $f) {
                $m = max($m, (int) @filemtime($f));
            }
        }

        return (string) $m;
    }

    private static function parse(string $raw): array
    {
        $meta = ['title' => '', 'section' => '', 'order' => 999, 'routes' => [], 'summary' => ''];
        $body = $raw;
        if (preg_match('/^---\R(.*?)\R---\R?(.*)$/s', $raw, $m)) {
            $body = $m[2];
            foreach (preg_split('/\R/', $m[1]) as $line) {
                if (! str_contains($line, ':')) {
                    continue;
                }
                [$k, $v] = array_map('trim', explode(':', $line, 2));
                $meta[$k] = match ($k) {
                    'order' => (int) $v,
                    'routes' => array_values(array_filter(array_map('trim', explode(',', $v)))),
                    default => $v,
                };
            }
        }

        return $meta + ['body' => trim($body)];
    }

    /** Bölümlere göre gruplu liste (sıra: dosyalardaki order) */
    public static function sections(string $panel): array
    {
        $out = [];
        foreach (self::all($panel) as $d) {
            $out[$d['section']][] = $d;
        }

        return $out;
    }

    public static function find(string $panel, string $slug): ?array
    {
        return self::all($panel)[$slug] ?? null;
    }

    /** Bir rotanın kılavuz konusu (üst bilgideki routes) */
    public static function forRoute(string $panel, ?string $route): ?string
    {
        if (! $route) {
            return null;
        }
        foreach (self::all($panel) as $slug => $d) {
            if (in_array($route, $d['routes'], true)) {
                return $slug;
            }
        }

        return null;
    }

    /** Basit arama: başlık, özet ve metinde geçen her kelime */
    public static function search(string $panel, string $q, int $limit = 30): array
    {
        $words = array_filter(preg_split('/\s+/u', mb_strtolower(trim($q))));
        if (! $words) {
            return [];
        }
        $hits = [];
        foreach (self::all($panel) as $slug => $d) {
            $hay = mb_strtolower($d['title'].' '.$d['summary'].' '.$d['body']);
            $score = 0;
            foreach ($words as $w) {
                if (! str_contains($hay, $w)) {
                    continue 2;
                }
                $score += str_contains(mb_strtolower($d['title']), $w) ? 10 : 1;
            }
            $pos = mb_strpos(mb_strtolower($d['body']), reset($words));
            $snippet = $pos === false ? $d['summary'] : '…'.trim(mb_substr(preg_replace('/[#*`>|\[\]]/', '', $d['body']), max(0, $pos - 60), 180)).'…';
            $hits[] = ['slug' => $slug, 'title' => $d['title'], 'section' => $d['section'], 'snippet' => $snippet, 'score' => $score];
        }
        usort($hits, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($hits, 0, $limit);
    }

    public static function html(string $markdown): string
    {
        return Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** Başlıklardan içindekiler (## ve ###) */
    public static function toc(string $markdown): array
    {
        preg_match_all('/^(##|###) (.+)$/m', $markdown, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => ['level' => strlen($x[1]), 'text' => trim($x[2]), 'id' => Str::slug(trim($x[2]))], $m);
    }

    /** Başlıklara kimlik ekler (içindekiler bağlantıları için) */
    public static function anchor(string $html): string
    {
        return preg_replace_callback('#<(h2|h3)>(.*?)</\1>#s', fn ($m) => '<'.$m[1].' id="'.Str::slug(html_entity_decode(strip_tags($m[2]))).'">'.$m[2].'</'.$m[1].'>', $html) ?? $html;
    }
}
