# NonePanel Ink & Signal

NonePanel'in görsel dili. Koyu mürekkep zemin, noneserver logosundan gelen kırmızı "O" sinyali, okunaklı yazı ve sakin kartlar. Sistem yöneticisinin her gün açtığı bir panel: önce güven veren, sonra keyif veren.

Bu belge panelin (Laravel + Livewire + Alpine + Tailwind) koduna birebir aktarılır. Renk, ölçü ve bileşen kararları burada verilir. Kodda bu değerlerin dışına çıkılmaz.

## İlkeler

1. **Sakin zemin, tek sinyal.** Ekranın büyük kısmı nötr. Kırmızı (`accent`, `signal`) yalnızca dikkat edilmesi gereken yerde: birincil buton, seçili menü, güncelleme sayısı, logo. Bir ekranda tek birincil buton.
2. **Durum renkle değil, renk + kelime + şekille söylenir.** "çalışıyor" rozeti hem yeşil hem yazılı hem noktalı. Renk körlüğünde de okunur.
3. **Tehlikeli işlem her zaman sorulur.** Durdurma, silme, yeniden başlatma, güncelleme stilli bir onay modal'ından geçer. Modal ne olacağını ve yan etkisini söyler ("Bu sırada tüm siteler kısa süreliğine yanıt vermez").
4. **Teknik bilgi monospace.** IP, port, servis adı, kernel, yol ve sayılar `mono` ailesiyle yazılır; göz bunları metinden ayırır.
5. **Mobil birinci sınıf.** Her ekran 390 px genişlikte de çalışır: sidebar alt sekme menüsüne, tablolar kartlara, modal'lar alttan açılan panele dönüşür. Dokunma alanı en az 44 px.
6. **Kısa, düz Türkçe.** Butonlar fiille başlar ("Yeniden başlat", "Kur ve etkinleştir"). Cümle düzeni küçük harf: yalnızca ilk kelime büyük. Ünlem, "lütfen", "başarıyla" yok: "Kaydedildi" yeterli.

## Kesin kurallar

- **Tarayıcı `alert`, `confirm`, `prompt` asla kullanılmaz.** Uyarı ve onay: Modal bileşeni. Bilgi ve sonuç: Toast bileşeni. Kod incelemesinde ve lint'te yasak.
- **Dış CDN yok.** Fontlar ve ikonlar panelle birlikte gelir (KVKK ve dışarıya kapalı sunucular). Bu tasarım sistemi sayfası örnek gösterim için Google Fonts kullanır; ürün kullanmaz.
- **Kapalı bir özellik yalnızca gizlenmez:** API ve NoneCore da reddeder. Arayüz gizlemek güvenlik değildir.
- **Hareket:** her animasyon `prefers-reduced-motion` ayarında kapanır.
- **Native `<select>` ve `<input type="checkbox">` yerine** Switch, Tabs ve segment kontrolü tercih edilir; ama form erişilebilirliği için gerçek `<button role="switch">`, `<label>` ve `<input>` kullanılır.

## Renk

İki tema: **Koyu** (varsayılan) ve **Açık**. Tüm renkler iki temada da tanımlı.

| Rol | Token | Kullanım |
|---|---|---|
| Zemin | `bg`, `side`, `surface`, `surface-2` | Sayfa, sidebar, kart, kart içi kutu |
| Çizgi | `border`, `track` | Ayırıcılar; halka ve çubukların boş kısmı |
| Metin | `text`, `text-muted` | Ana ve ikincil metin |
| Vurgu | `accent`, `accent-soft`, `accent-text`, `on-accent` | Birincil eylem ve seçili durum |
| Durum | `success`, `warning`, `info` + `-soft` zeminleri, `neutral-soft` | Rozetler ve durum noktaları |
| Marka | `ink`, `signal` | Logo, nabız kartı, avatar; iki temada aynı |
| Grafik | `chart-cpu`, `chart-ram`, `chart-disk` | Sağlık halkaları |

**Kontrast:** `text` ve `text-muted` her yüzeyde 4.5:1'in üzerinde. `accent` üzerinde yalnızca `on-accent` (beyaz). `signal` dolgu ve çizgi içindir, metin rengi değildir.

**Vurgu seçenekleri:** Admin, Görünüm sayfasından 8 hazır renkten birini seçebilir (`preset-*`). Hepsi beyaz metinle 4.5:1'i geçer. Seçilen renk `accent`'in yerine geçer; `accent-soft` ve `accent-text` ondan türetilir. Serbest renk seçimi yoktur.

## Yazı

- **Plus Jakarta Sans:** arayüzün tamamı. Türkçe karakterler (ğ, ş, İ, ı) test edildi.
- **JetBrains Mono:** teknik değerler ve büyük metrikler.
- Ağırlıklar: 300 (logo), 400, 600, 700. Başlıklar 700, etiketler 600.

## Boşluk ve köşe

4 px tabanlı ölçü (`space-1` … `space-10`). Kartlar `radius-xl` (20 px) ve `space-6` iç boşluk. Kartlar arası `space-4`. Butonlar ve menü öğeleri `radius-md`, rozet ve sekmeler `radius-pill`. Modal `radius-2xl`.

Gölge neredeyse yok: kartlar kenarlıkla ayrılır. Gölge yalnızca yüzen katmanlarda (`shadow-modal`, `shadow-float`).

## Hareket

| Ad | Süre | Nerede |
|---|---|---|
| hızlı | 150 ms ease | Buton basma (`scale(.94)`), hover renkleri |
| standart | 200 ms ease | Kart hover (2 px yukarı), menü oku dönüşü |
| yaylı | 220 ms cubic-bezier(.3, 1.4, .6, 1) | Anahtar topuzu |
| giriş | 450 ms ease | Kart ve modal açılışı (8 px yukarıdan, solarak) |
| nabız | 1.6 s sonsuz | "NoneCore bağlı" noktası |

Sayfa geçişleri Livewire `wire:navigate` ve tarayıcının View Transitions desteğiyle yapılır.

## İkonlar

Çizgi ikonlar, 2 px kalınlık, yuvarlak uç, 24 × 24 çerçeve; menüde 18 px, butonlarda 16–20 px. Dolgu ikon yalnızca durdur (kare) ve başlat (üçgen) için. İkonlar SVG olarak panelle gelir; ikon fontu ve dış kaynak yok. Yalnız ikonlu butonlarda `aria-label` zorunlu.

## Logo

İki stil, admin Görünüm ayarından seçer:
- **Yatay:** uygulama ikonu + "nOne**panel**" yazısı (sidebar varsayılanı).
- **Rozet:** noneserver rozetinin "nOne panel" sürümü.

Uygulama ikonu: `ink` zemin, 16 px köşe, `signal` renkli halka, içinde iki çizgi (panel ve sunucu yuvası). Favicon'da çizgiler düşer, yalnızca halka kalır.

## Bileşenler

Button · Card · StatTile · HealthRing · ServiceRow · Tabs · Switch · Badge · SidebarNav · Input · Modal · Toast. Her birinin kuralları kendi sayfasında.

## Düzen ve özelleştirme

- Menü ve widget'lar **veri olarak** tanımlanır (sıra, alt menü, gerekli yetki/özellik). Yeni modül eklemek ekran yeniden yazmayı gerektirmez.
- Ana sayfada "Düzenle" modunda widget'lar **sürükle-bırak** ile sıralanır; klavye ve dokunmatik için ayrı **sıralama sayfası** (yukarı/aşağı, gizle/göster, kaydet, varsayılana dön).
- Sidebar'da sık kullanılan menüler **sabitlenebilir**; menü yapısının kendisi herkes için aynıdır.
