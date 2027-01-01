<?php

namespace App\Services;

use App\Models\Setting;

/**
 * E-posta şablonları (karar #58). Şablonlar düz metindir: {degisken} yer tutucuları, değerler HTML'e
 * kaçışlı yerleştirilir. Şablona HTML yazılamaz; tasarım tek bir ortak düzenden (mail.np) gelir.
 * Böylece bir şablon hatası e-postayı bozamaz ya da betik/izleyici ekleyemez.
 */
class MailTemplates
{
    /** Ortak görünüm. Alt bilgi dile özeldir (footer_tr, footer_en…); varsayılanı defaultFooter() */
    /** Ortak e-posta teması (0.1.8: logo, arka plan, başlık stili, köşe, yazı tipi, düğme yazı rengi) */
    public const LAYOUT = ['color' => '#E5383B', 'brand' => 'NonePanel', 'footer' => '', 'show_server' => true,
        'logo' => '', 'bg' => '#F3F3F6', 'header' => 'bar', 'radius' => 14, 'font' => 'sans', 'button_text' => '#FFFFFF', 'align' => 'left'];

    public const FONTS = [
        'sans' => "-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif",
        'serif' => "Georgia,'Times New Roman',Times,serif",
        'mono' => "Menlo,Consolas,'Courier New',monospace",
    ];

    /** Tema değerlerini güvenli hale getirir (e-posta HTML'ine girer) */
    public static function cleanLayout(array $l): array
    {
        $l = array_merge(self::LAYOUT, $l);
        foreach (['color', 'bg', 'button_text'] as $k) {
            if (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $l[$k])) {
                $l[$k] = self::LAYOUT[$k];
            }
        }
        $l['header'] = in_array($l['header'], ['bar', 'band', 'none'], true) ? $l['header'] : 'bar';
        $l['font'] = isset(self::FONTS[$l['font']]) ? $l['font'] : 'sans';
        $l['align'] = in_array($l['align'], ['left', 'center'], true) ? $l['align'] : 'left';
        $l['radius'] = max(0, min(24, (int) $l['radius']));
        $l['logo'] = preg_match('#^https://[^\s"\'<>]{4,500}$#', (string) $l['logo']) ? (string) $l['logo'] : '';
        $l['show_server'] = (bool) $l['show_server'];

        return $l;
    }

    public static function defaultFooter(): string
    {
        return __('Bu e-posta {sunucu} sunucusundaki NonePanel tarafından gönderildi.');
    }

    /** anahtar → [ad, açıklama, kime, değişkenler, varsayılan konu, varsayılan metin, varsayılan düğme] */
    public static function catalog(): array
    {
        $common = ['sunucu' => __('Sunucu adı'), 'tarih' => __('Gönderim zamanı')];

        return [
            'admin_alert' => [__('Yönetici bildirimi'), __('Disk, servis, hesap süresi gibi tüm olaylar (Bildirimler → E-posta ayarlarında açık olanlar).'), __('Panel yöneticileri'),
                ['baslik' => __('Olayın başlığı'), 'mesaj' => __('Olayın açıklaması'), 'seviye' => __('kritik / uyarı / bilgi'), 'olay' => __('Olay türü')] + $common,
                '[{sunucu}] {baslik}', __("{mesaj}\n\nSeviye: {seviye}"), __('Panelde aç')],
            'customer_expiring' => [__('Müşteri: süre doluyor'), __('Hesap süresi bitimine 15, 7, 3, 1 gün kala ve bitiş günü (müşteriye bildirim açıksa).'), __('Hesabın e-posta adresi'),
                ['alan_adi' => __('Hesabın alan adı'), 'kalan' => __('"7 gün sonra" ya da "bugün"'), 'bitis_tarihi' => __('Bitiş tarihi'), 'odeme_baglantisi' => __('Müşteri panelindeki Ödemeler sayfası (faturalama açıksa)')] + $common,
                __('{alan_adi}: barındırma süreniz doluyor'), __("Merhaba,\n\n{alan_adi} barındırma hizmetinizin süresi {kalan} ({bitis_tarihi}) doluyor. Kesinti yaşamamak için lütfen yenileyin.\n\nİyi çalışmalar."), __('Süreyi uzat')],
            'login_new_device' => [__('Yönetici: yeni cihazdan giriş'), __('Bir yönetici panele daha önce kullanmadığı bir tarayıcı ya da cihazdan girdiğinde.'), __('Giriş yapan yönetici'),
                ['kullanici' => __('Yöneticinin e-postası'), 'cihaz' => __('Tarayıcı ve işletim sistemi'), 'ip' => __('IP adresi'), 'zaman' => __('Giriş zamanı')] + $common,
                __('[{sunucu}] Panele yeni bir cihazdan giriş yapıldı'), __("Merhaba,\n\n{kullanici} hesabıyla {zaman} tarihinde {cihaz} cihazından ({ip}) panele giriş yapıldı.\n\nBu sen değilsen hemen parolanı değiştir ve Güvenlik → Panel oturumları sayfasından bu oturumu kapat."), __('Oturumları gör')],
            'customer_login_new_device' => [__('Müşteri: yeni cihazdan giriş'), __('Müşteri paneline daha önce kullanılmamış bir cihazdan girildiğinde (müşteriye bildirim açıksa).'), __('Hesabın e-posta adresi'),
                ['alan_adi' => __('Hesabın alan adı'), 'cihaz' => __('Tarayıcı ve işletim sistemi'), 'ip' => __('IP adresi'), 'zaman' => __('Giriş zamanı')] + $common,
                __('{alan_adi}: hesabınıza yeni bir cihazdan giriş yapıldı'), __("Merhaba,\n\n{alan_adi} barındırma panelinize {zaman} tarihinde {cihaz} cihazından ({ip}) giriş yapıldı.\n\nBu siz değilseniz hemen parolanızı değiştirin ve Parola ve güvenlik sayfasından diğer oturumları kapatın."), ''],
            'customer_ticket_reply' => [__('Müşteri: destek talebine yanıt'), __('Yönetici bir destek talebini yanıtladığında talebi açan hesaba (iç notlarda gönderilmez).'), __('Hesabın e-posta adresi'),
                ['alan_adi' => __('Hesabın alan adı'), 'talep_no' => __('Talep numarası (#00012)'), 'konu' => __('Talebin konusu'), 'mesaj' => __('Yanıtın metni')] + $common,
                __('{talep_no} {konu} — yanıt var'), __("Merhaba,\n\n{talep_no} numaralı destek talebinize yanıt verildi:\n\n{mesaj}\n\nYanıtlamak için panelinizdeki Destek sayfasını kullanın."), __('Talebi aç')],
            'customer_welcome' => [__('Müşteri: hesap bilgileri'), __('Hesap açılırken "Hesap bilgilerini bu adrese e-postayla gönder" işaretliyse ya da yönetici hesap özetinden "E-postayla gönder" dediğinde.'), __('Yöneticinin yazdığı adres'),
                ['alan_adi' => __('Hesabın alan adı'), 'kullanici' => __('Hesabın kullanıcı adı'), 'parola' => __('Hesabın parolası (SFTP ve müşteri paneli)'), 'sftp_sunucu' => __('SFTP sunucusu'),
                    'sftp_port' => __('SFTP portu'), 'panel_adresi' => __('Müşteri panelinin adresi'), 'paket' => __('Paket')] + $common,
                __('{alan_adi}: barındırma hesabınız hazır'),
                __("Merhaba,\n\n{alan_adi} için barındırma hesabınız açıldı ({paket}).\n\nMüşteri paneli: {panel_adresi}\nKullanıcı adı: {kullanici}\nParola: {parola}\n\nDosyalarınızı SFTP ile yükleyebilirsiniz: sunucu {sftp_sunucu}, port {sftp_port}, aynı kullanıcı adı ve parola. Dosyalar public_html klasörüne yüklenir.\n\nGüvenliğiniz için ilk girişten sonra parolanızı panelden değiştirin ve bu e-postayı silin."),
                __('Panele git')],
            'customer_activation' => [__('Müşteri: hesap etkinleştirme'), __('Hesap API ile "notify": "activation" seçeneğiyle açıldığında (ör. ödeme sonrası otomatik hesap). Parola gönderilmez; müşteri bağlantıdan kendi parolasını belirler.'), __('Hesabın e-posta adresi'),
                ['alan_adi' => __('Hesabın alan adı'), 'kullanici' => __('Hesabın kullanıcı adı'), 'baglanti' => __('Tek kullanımlık parola belirleme bağlantısı'), 'sure' => __('Bağlantının geçerlilik süresi (saat)'),
                    'sftp_sunucu' => __('SFTP sunucusu'), 'sftp_port' => __('SFTP portu'), 'panel_adresi' => __('Müşteri panelinin adresi'), 'paket' => __('Paket')] + $common,
                __('{alan_adi}: barındırma hesabınız hazır'),
                __("Merhaba,\n\n{alan_adi} için barındırma hesabınız açıldı ({paket}).\n\nKullanıcı adınız: {kullanici}\n\nParolanızı belirlemek için aşağıdaki düğmeyi kullanın. Bağlantı tek kullanımlıktır ve {sure} saat geçerlidir; süresi dolarsa hizmet sağlayıcınızdan yenisini isteyin. Düğme çalışmazsa bu adresi tarayıcınıza yapıştırın:\n{baglanti}\n\nParolanızı belirledikten sonra müşteri paneline {panel_adresi} adresinden girebilir, dosyalarınızı SFTP ile (sunucu {sftp_sunucu}, port {sftp_port}) yükleyebilirsiniz.\n\nBu hesabı siz açmadıysanız bu e-postayı yok sayın."),
                __('Parolamı belirle')],
            'customer_order' => [__('Müşteri: sipariş alındı'), __('Sipariş sayfasından ya da müşteri panelinden sipariş oluşturulduğunda (faturalama).'), __('Siparişteki e-posta'),
                ['siparis_no' => __('Sipariş numarası'), 'tutar' => __('KDV dahil toplam'), 'paket' => __('Paket'), 'alan_adi' => __('Alan adı'), 'siparis_baglantisi' => __('Sipariş sayfası')] + $common,
                __('{siparis_no}: siparişiniz alındı'), __("Merhaba,\n\n{alan_adi} için {paket} siparişiniz alındı. Tutar: {tutar}.\n\nÖdemeyi sipariş sayfasından tamamlayabilirsiniz. Havale ile ödüyorsanız açıklamaya {siparis_no} yazın; ödemeniz kontrol edilince hesabınız açılır."), __('Siparişe git')],
            'customer_payment' => [__('Müşteri: ödeme alındı'), __('Bir siparişin ödemesi doğrulanınca (faturalama).'), __('Siparişteki e-posta'),
                ['siparis_no' => __('Sipariş numarası'), 'tutar' => __('KDV dahil toplam'), 'paket' => __('Paket'), 'alan_adi' => __('Alan adı'), 'siparis_baglantisi' => __('Sipariş sayfası'), 'makbuz' => __('Ödeme makbuzu')] + $common,
                __('{siparis_no}: ödemeniz alındı'), __("Merhaba,\n\n{siparis_no} numaralı siparişinizin ödemesi ({tutar}) alındı. Teşekkür ederiz.\n\nÖdeme makbuzu: {makbuz}"), __('Siparişe git')],
            'test' => [__('Deneme e-postası'), __('SMTP ayarlarını sınamak için gönderilir.'), __('Giriş yapan yönetici'),
                $common, __('[{sunucu}] NonePanel deneme e-postası'), __("Bu bir deneme e-postasıdır.\n\nNonePanel bildirimleri bu adrese gelecek."), ''],
        ];
    }

    public static function levelName(string $level): string
    {
        return ['critical' => __('kritik'), 'warning' => __('uyarı'), 'info' => __('bilgi')][$level] ?? $level;
    }

    /** Ortak görünüm; alt bilgi geçerli dilde */
    public static function layout(?string $locale = null): array
    {
        $loc = $locale ?? app()->getLocale();
        $saved = (array) Setting::get('mail.layout', []);
        $l = array_merge(self::LAYOUT, array_intersect_key($saved, self::LAYOUT));
        $l['footer'] = $saved['footer_'.$loc] ?? ($loc === 'tr' && ! empty($saved['footer']) ? $saved['footer'] : \App\Support\Locale::using($loc, fn () => self::defaultFooter()));

        return $l;
    }

    /** Kayıtlı şablonlar dile göre: ['tr' => [anahtar => …], 'en' => […]]. Eski (dilsiz) kayıt Türkçe sayılır. */
    public static function saved(): array
    {
        $all = (array) Setting::get('mail.templates', []);
        if (array_intersect(array_keys($all), array_keys(self::catalog()))) {
            $all = ['tr' => $all];
        }

        return $all;
    }

    /** Kayıtlı (yoksa o dilin varsayılanı) şablon: subject, body, button */
    public static function get(string $key, ?string $locale = null): array
    {
        $loc = $locale ?? app()->getLocale();
        $c = \App\Support\Locale::using($loc, fn () => self::catalog()[$key]);
        $saved = (array) (self::saved()[$loc][$key] ?? []);

        return array_merge(['subject' => $c[4], 'body' => $c[5], 'button' => $c[6]], array_intersect_key($saved, ['subject' => 1, 'body' => 1, 'button' => 1]));
    }

    public static function isCustom(string $key, ?string $locale = null): bool
    {
        return ! empty(self::saved()[$locale ?? app()->getLocale()][$key] ?? null);
    }

    /** Şablonda bilinmeyen yer tutucular */
    public static function unknownVars(string $key, string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $m);

        return array_values(array_diff(array_unique($m[1]), array_keys(self::catalog()[$key][3])));
    }

    public static function fill(string $text, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{'.$k.'}'] = (string) $v;
        }

        return strtr($text, $map);
    }

    /**
     * E-postayı hazırlar. $tpl verilirse kayıtlı yerine o kullanılır (önizleme).
     * Döner: subject, html, text
     */
    /** Alt bilgi: güvenli Markdown (kalın, bağlantı, satır sonu), e-posta için satır içi stilli */
    public static function footerHtml(string $footer, string $color): string
    {
        $h = \App\Support\SafeMarkdown::html($footer);

        return str_replace(['<p>', '<a '], ['<p style="margin:0 0 6px">', '<a style="color:'.$color.';text-decoration:underline" '], $h);
    }

    public static function render(string $key, array $vars, ?string $url = null, ?array $tpl = null, ?array $layout = null): array
    {
        $vars += ['sunucu' => gethostname(), 'tarih' => now()->translatedFormat('j F Y H:i')];
        $t = $tpl ?? self::get($key);
        $l = $layout ?? self::layout();
        // konu tek satır olmalı (başlık enjeksiyonu yok)
        $subject = trim(preg_replace('/[\r\n]+/', ' ', self::fill($t['subject'], $vars)));
        $body = self::fill($t['body'], $vars);
        $button = $url && trim($t['button'] ?? '') !== '' ? self::fill($t['button'], $vars) : null;
        $footer = self::fill($l['footer'], $vars);
        $l = self::cleanLayout($l);
        $color = $l['color'];
        $paragraphs = array_values(array_filter(array_map('trim', preg_split("/\n\s*\n/", str_replace("\r", '', $body))), 'strlen'));
        // gövde başlığında konudaki "[sunucu]" gibi ön ek tekrar edilmez
        $heading = trim(preg_replace('/^\[[^\]]{1,80}\]\s*/u', '', $subject)) ?: $subject;
        $data = ['subject' => $subject, 'heading' => $heading, 'paragraphs' => $paragraphs, 'button' => $button, 'url' => $url, 'footer' => $footer,
            'color' => $color, 'brand' => $l['brand'], 'server' => $l['show_server'] ? $vars['sunucu'] : null, 'level' => $vars['seviye'] ?? null, 'levelCode' => $vars['_level'] ?? null,
            'theme' => $l, 'fontStack' => self::FONTS[$l['font']], 'footerHtml' => self::footerHtml($footer, $color)];

        return [
            'subject' => mb_substr($subject, 0, 200),
            'html' => view('mail.np', $data)->render(),
            'text' => $body.($button ? "\n\n{$button}: {$url}" : '')."\n\n--\n".strip_tags(str_replace(['**', '__'], '', $footer)),
        ];
    }
}
