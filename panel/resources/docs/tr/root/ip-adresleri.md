---
title: IP adresleri
section: DNS ve ağ
order: 45
routes: ips.index
summary: Sunucuya IP ekleme, paylaşımlı/özel IP, hesaplara IP atama ve kaldırma.
---
Sunucunun IP adresleri bir **havuzda** tutulur. Hesaplar varsayılan olarak **ana IP**'yi paylaşır. İstersen bir hesaba ayrı (özel) bir IP verebilirsin.

| Tür | Anlamı |
|---|---|
| Ana IP | Sunucunun birincil adresi. Her zaman paylaşımlıdır. |
| Paylaşımlı | Birden fazla hesap kullanabilir. |
| Özel | Yalnızca bir hesaba atanabilir. Sitenin ve hesabın dışarıya çıkışı (giden bağlantılar) bu IP'den yapılır. |

## Liste

Her IP'nin adresi, türü, notu ve atanmış hesapları görünür. Uyarılar:

- **havuzda değil:** sunucuda tanımlı ama panel havuzunda değil. **Havuza al** ile ekle.
- **sunucuda yok:** havuzda kayıtlı ama sunucuda tanımlı değil; ağ ayarı panel dışında değiştirilmiş olabilir.

## IP eklemek

1. **IP ekle**.
2. **IP adresi**, **Önek** (sağlayıcının verdiği ağın uzunluğu: ör. `/24`, `/29`, IPv6 için `/64`; emin değilsen ana IP ile aynı bırak), **Ağ arayüzü**, isteğe bağlı **Not**.
3. **Ekle**. Adres önce ağda kullanılıyor mu diye denetlenir ("Denetleniyor…"). Sunucuya kalıcı eklenir, mevcut bağlantı kesilmez. Sunucuda zaten tanımlı bir adres yazarsan yalnızca havuza alınır.

> Ev ya da ofis ağında deniyorsan ağdaki başka bir cihazın kullandığı adresi yazma; denetim bunu yakalamaya çalışır ama emin ol.

## Türü ve notu düzenlemek

**Düzenle**: paylaşımlı / özel ve not. Türü değiştirirsen bu IP'deki hesapların site ve çıkış ayarları hemen yeniden üretilir.

## Hesap atamak

1. IP'nin satırında **Hesap ata**.
2. Hesapları seç. Özel IP'de yalnızca bir hesap seçilebilir. Seçilen hesap başka bir IP'deyse buraya taşınır; seçimi kaldırılan hesap ana IP'ye döner. **Atamayı kaldır (ana IP'ye döndür)** de kullanılabilir.
3. **Uygula** (doğrulama kodu istenir).

**DNS:** DNS bu sunucudaysa hesabın bölgelerinde eski IP'yi gösteren A kayıtları yeni IP'ye kendiliğinden çevrilir (Cloudflare'e bağlı bölgeler de eşitlenir). DNS başka bir yerdeyse kayıtları orada güncelle; DNS yeni IP'yi göstermeden site o IP'den açılmaz.

**Geçiş süresi:** DNS kayıtları değişse de internetteki önbellekler eski IP'yi bir süre daha gösterir. Bu yüzden hesap özel bir IP'ye taşınınca site **2 saat boyunca eski adreste de** açılır, sonra yalnızca yeni IP'de kalır. Bu sürede ziyaretçiler hangi IP'ye giderse gitsin siteyi (sertifikasıyla) görür.

Hesap açarken de IP seçilebilir ([Hesaplar](hesaplar)).

## IP kaldırmak

**Kaldır**: IP havuzdan çıkarılır ve sunucudan silinir. Bu IP'ye atanmış hesap varsa önce onları başka IP'ye taşı. Adres sunucuda başka bir amaçla kullanılıyorsa **Sunucuda bırak, yalnızca havuzdan çıkar**'ı işaretle. Ana IP kaldırılamaz.
