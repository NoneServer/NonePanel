---
title: Yapay zekâ asistanı
section: Başlangıç
order: 13
routes: ai.index
summary: Kendi Claude, Gemini ya da OpenAI anahtarınla sunucuyu soru sorarak inceleme ve onaylı değişiklikler.
---
Asistan, sunucuyla ilgili soruları yanıtlar: günlüklere, servislere ve ayarlara kendisi bakar. Değişiklikleri yalnızca senin onayınla yapar. Panelin bu kılavuzunu da okuyabilir; "şu ayar nerede?" gibi soruları da sorabilirsin.

## Bağlamak

Asistan, seçtiğin yapay zekâ sağlayıcısını (Anthropic Claude, Google Gemini ya da OpenAI) **kendi API anahtarınla** kullanır; ücreti varsa sağlayıcıya sen ödersin, NonePanel ücret almaz.

1. **Anahtarı bağla** (ya da **Ayarlar**).
2. **Sağlayıcı** seç. "Anahtarı buradan al" bağlantısı sağlayıcının anahtar sayfasını açar.
3. **API anahtarı**'nı yapıştır, **Modelleri getir**, listeden **Model** seç. **Yedek model (isteğe bağlı)**: seçili model aşırı yoğun olduğunda (503, kota) bu modelle denenir; ücretsiz modeller sık yoğunlaştığı için hafif bir model seçmen önerilir (ör. Gemini Flash-Lite). Panel önerileni kendisi seçer.
4. **API adresi** (isteğe bağlı, yalnızca OpenAI): OpenAI uyumlu başka bir servis (ör. OpenRouter) için. Boşsa OpenAI.
5. **Asistan değişiklik önerebilsin:** açıksa değişiklik önerebilir (her biri önce sana gösterilir); kapalıyken yalnızca bakar ve anlatır.
6. **Kaydet**.

Anahtar sunucuda şifreli saklanır ve tarayıcıya geri gönderilmez. **Anahtarı sil** ile kaldırılır.

> Ücretsiz katmandaki Gemini anahtarlarında Google, gönderilen içeriği ürünlerini geliştirmek için kullanabilir. Sunucu bilgilerin için faturalandırması açık bir anahtar kullanman önerilir.

## Gizlilik ve güvenlik

- Sorduğun sorular ve asistanın baktığı bilgiler (günlük satırları, ayarlar, dosya içerikleri) seçtiğin sağlayıcıya gönderilir. Parola ve anahtar gibi gizli değerler gönderilmeden önce **maskelenir**.
- Değişiklik yapan her işlem (servisi yeniden başlatma, SSL alma, IP engeli kaldırma…) önce sana bir kart olarak gösterilir: **Onayla** ya da **Reddet**. Onaylamadan yapılmaz.
- **Silme işlemleri asistana hiç açık değildir.**
- Asistanın yaptığı işlemler [Audit kayıtları](audit)'na "· AI" ekiyle yazılır.

## Kullanmak

- **Asistan sayfası:** sohbet listesi solda, sohbet sağda. **Yeni sohbet**. Hazır örnek sorular: "Sunucunun genel durumu nasıl?", "Son bir saatte sistem günlüklerinde hata var mı?", "Sertifikası 20 gün içinde bitecek site var mı?", "Şu an engellenen IP adresleri ve nedenleri neler?".
- **Her sayfada:** sağ alttaki asistan düğmesi asistanı yan panel olarak açar. Sayfalar arasında geçerken açık kalır ve bulunduğun sayfayı bilir; "bu sayfadaki hata ne?" diye sorabilirsin.
- Mesaj yazıp **Enter** ile gönder; **Shift+Enter** alt satır. Mesaj en fazla 8000 karakter.
- Asistan bir araç kullanırken ne yaptığı kısaca gösterilir (ör. "Sistem günlükleri okunuyor"). Her yanıtın altında harcanan token sayısı yazar.
- Bekleyen bir onay varken yeni mesaj gönderilemez; önce onayla ya da reddet.

Sohbetler 90 gün saklanır. **Sohbeti sil** sohbeti kalıcı olarak siler; asistanın yaptığı işlemler audit kayıtlarında kalır.

Aynı araçları panel dışındaki bir yapay zekâ istemcisinden kullanmak için: [API anahtarları ve MCP](api-mcp).
