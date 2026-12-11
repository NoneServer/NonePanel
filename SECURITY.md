# Güvenlik politikası

NonePanel sunucuda root yetkisiyle çalışan bir bileşen (NoneCore) içerir; güvenlik bildirimlerini ciddiye alıyoruz.

## Açık bildirmek

- Lütfen **herkese açık issue açma**.
- GitHub'da bu deponun **Security → Report a vulnerability** bağlantısını kullan (özel bildirim), ya da
  **security@noneserver.com** adresine yaz.
- Mümkünse: etkilenen sürüm, adımlar, beklenen / gerçekleşen davranış, kavram kanıtı.

İlk yanıt hedefi 72 saat. Düzeltme yayınlanınca bildirene (istersen adıyla) teşekkür edilir.

## Desteklenen sürümler

Yalnızca son yayınlanan sürüm güvenlik düzeltmesi alır. Panel içinden **Güncellemeler** sayfasıyla güncelleyebilirsin.

## Kapsam

NoneCore, panel, kurulum betikleri ve paketler. Üçüncü taraf bileşenlerin (nginx, MariaDB, PHP, phpMyAdmin)
kendi açıkları ilgili projeye bildirilmeli; NonePanel tarafındaki yanlış yapılandırmalar kapsamdadır.
