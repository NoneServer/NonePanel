<?php

namespace App\Support;

use Cron\CronExpression;
use Illuminate\Support\Carbon;

/** Cron ifadesini okunur metne çevirir ve sonraki çalışma zamanlarını hesaplar (zamanlanmış görevler, karar #140) */
class CronText
{
    public static function valid(string $expr): bool
    {
        return preg_match('/^\S+(\s+\S+){4}$/', trim($expr)) === 1 && CronExpression::isValidExpression(trim($expr));
    }

    /** @return Carbon[] */
    public static function next(string $expr, int $n = 3): array
    {
        if (! self::valid($expr)) {
            return [];
        }
        try {
            $c = new CronExpression(trim($expr));
            $tz = config('app.timezone');

            return array_map(fn ($d) => Carbon::instance($d)->timezone($tz), $c->getMultipleRunDates($n, 'now', false, true, $tz));
        } catch (\Throwable) {
            return [];
        }
    }

    public static function describe(string $expr): string
    {
        $f = preg_split('/\s+/', trim($expr));
        if (count($f) !== 5 || ! self::valid($expr)) {
            return __('Geçersiz zamanlama');
        }
        [$m, $h, $dom, $mon, $dow] = $f;
        $num = fn ($x) => ctype_digit($x);
        $hm = fn () => sprintf('%02d:%02d', (int) $h, (int) $m);
        $days = [0 => __('pazar'), 1 => __('pazartesi'), 2 => __('salı'), 3 => __('çarşamba'), 4 => __('perşembe'), 5 => __('cuma'), 6 => __('cumartesi'), 7 => __('pazar')];
        $months = [1 => __('ocak'), 2 => __('şubat'), 3 => __('mart'), 4 => __('nisan'), 5 => __('mayıs'), 6 => __('haziran'), 7 => __('temmuz'), 8 => __('ağustos'), 9 => __('eylül'), 10 => __('ekim'), 11 => __('kasım'), 12 => __('aralık')];
        $rest = $dom === '*' && $mon === '*' && $dow === '*';
        if ($expr === '* * * * *') {
            return __('Her dakika');
        }
        if (preg_match('#^\*/(\d+)$#', $m, $x) && $h === '*' && $rest) {
            return __('Her :n dakikada bir', ['n' => $x[1]]);
        }
        if ($num($m) && $h === '*' && $rest) {
            return __('Her saat, :m. dakikada', ['m' => (int) $m]);
        }
        if ($num($m) && preg_match('#^\*/(\d+)$#', $h, $x) && $rest) {
            return __('Her :n saatte bir, :m. dakikada', ['n' => $x[1], 'm' => (int) $m]);
        }
        if (! $num($m) || ! $num($h)) {
            return __('Özel zamanlama');
        }
        if ($rest) {
            return __('Her gün :t', ['t' => $hm()]);
        }
        if ($dom === '*' && $mon === '*') {
            if ($dow === '1-5') {
                return __('Hafta içi her gün :t', ['t' => $hm()]);
            }
            if ($dow === '0,6' || $dow === '6,0' || $dow === '6-7') {
                return __('Hafta sonu her gün :t', ['t' => $hm()]);
            }
            if (preg_match('/^[0-7](,[0-7])*$/', $dow)) {
                $names = implode(', ', array_map(fn ($d) => $days[(int) $d], explode(',', $dow)));

                return __('Her :d :t', ['d' => $names, 't' => $hm()]);
            }
        }
        if ($num($dom) && $mon === '*' && $dow === '*') {
            return __('Her ayın :d. günü :t', ['d' => (int) $dom, 't' => $hm()]);
        }
        if ($num($dom) && $num($mon) && $dow === '*' && isset($months[(int) $mon])) {
            return __('Her yıl :d :mo, :t', ['d' => (int) $dom, 'mo' => $months[(int) $mon], 't' => $hm()]);
        }

        return __('Özel zamanlama');
    }
}
