<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Kişisel bilgi içeren ya da yaygın kalıba dayanan parolaları reddeder (karar #105) */
class WeakPassword implements ValidationRule
{
    /** harfleri bu kelimelerden ibaret olan parolalar (sonuna rakam/sembol eklemek yetmez) */
    public const WORDS = ['password', 'passw', 'parola', 'sifre', 'şifre', 'sifrem', 'şifrem', 'qwerty', 'qwertyuiop', 'asdf', 'asdfgh', 'asdfghjkl', 'zxcvbn',
        'admin', 'administrator', 'yonetici', 'yönetici', 'root', 'toor', 'welcome', 'letmein', 'iloveyou', 'seviyorum', 'test', 'deneme', 'merhaba',
        'hosting', 'server', 'sunucu', 'panel', 'nonepanel', 'cpanel', 'plesk', 'webmaster', 'master', 'secret', 'gizli', 'changeme', 'default',
        'galatasaray', 'fenerbahce', 'fenerbahçe', 'besiktas', 'beşiktaş', 'trabzonspor', 'istanbul', 'ankara', 'izmir', 'turkiye', 'türkiye', 'turkey',
        'abc', 'abcd', 'abcdef', 'abcdefg', 'aaa', 'aaaa', 'aaaaaa', 'dragon', 'monkey', 'football', 'baseball', 'sunshine', 'princess', 'shadow', 'superman',
        'batman', 'starwars', 'pokemon', 'whatever', 'trustno', 'login', 'user', 'kullanici', 'kullanıcı', 'wordpress', 'database', 'mysql', 'ftp', 'web', 'site'];

    public function __construct(private array $context = []) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $v = mb_strtolower((string) $value);
        foreach ($this->context as $c) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $c)) as $part) {
                // alan adının uzantısı ve kısa parçalar sayılmaz
                if (mb_strlen($part) >= 4 && ! in_array($part, ['test', 'com', 'net', 'org', 'info'], true) && str_contains($v, $part)) {
                    $fail(__('Parola kullanıcı adını, alan adını ya da e-posta adresini içeremez.'));

                    return;
                }
            }
        }
        $letters = preg_replace('/[^\p{L}]+/u', '', $v);
        if (in_array($letters, self::WORDS, true) || mb_strlen($letters) < 3 && mb_strlen($v) < 20) {
            $fail(__('Bu parola çok tahmin edilebilir (yaygın bir kelime ya da sayı dizisi). Daha rastgele bir parola seç.'));

            return;
        }
        if (count(array_unique(mb_str_split($v))) < 6) {
            $fail(__('Parola çok az farklı karakter içeriyor.'));

            return;
        }
        foreach (['0123456789', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm', '1qaz2wsx'] as $seq) {
            for ($i = 0; $i + 6 <= strlen($seq); $i++) {
                $s = substr($seq, $i, 6);
                if (str_contains($v, $s) || str_contains($v, strrev($s))) {
                    $fail(__('Parola klavye ya da sayı dizisi içeremez (ör. 123456, qwerty).'));

                    return;
                }
            }
        }
    }
}
