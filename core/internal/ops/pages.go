package ops

// Sitelerin NonePanel sayfaları (karar #117): yeni site karşılama sayfası, askı sayfası, "bu adreste site yok" ve
// nginx'in kendi ürettiği hata sayfaları (403, 404, 50x). Düz HTML; satır içi CSS, JavaScript ve dış kaynak yok
// (sitenin CSP'sinden ve ağdan bağımsız). Açık/koyu tema ziyaretçinin sistem ayarından. İki dilli (TR + EN):
// ziyaretçi herhangi biri olabilir. nginx SSI ile istenen alan adı ve hata kodu sayfaya yazılır.
// NoneCore her açılışta yazar: sürüm güncellemesiyle sayfalar da güncellenir.
//
// Uygulamanın kendi hata sayfalarına dokunulmaz: error_page yalnızca nginx'in ürettiği yanıtlarda devreye girer
// (fastcgi_intercept_errors kapalı; WordPress'in 404'ü olduğu gibi gider).

import (
	"context"
	"fmt"
	"html"
	"os"
	"path/filepath"
	"strings"
)

const (
	pagesDir      = "/usr/share/nonepanel/pages"
	defaultSite   = "/usr/share/nonepanel/default-site"
	pagesLocation = "/__nonepanel/"
	welcomeMarker = "np-welcome" // Git yayını (#111) bu işaretle varsayılan sayfayı tanır
)

const pageCSS = `:root{color-scheme:dark;--bg:#0E0D16;--card:#17151F;--line:#2A2736;--text:#F4F3F8;--muted:#A9A5BA;--accent:#F0353D;--soft:#211E2C}
@media (prefers-color-scheme:light){:root{color-scheme:light;--bg:#ECEBF1;--card:#F7F6FA;--line:#D9D6E2;--text:#1B1925;--muted:#575366;--accent:#C81E25;--soft:#E9E7EF}}
*{box-sizing:border-box}html,body{height:100%}
body{margin:0;font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;background:var(--bg);color:var(--text);display:grid;place-items:center;padding:24px;-webkit-font-smoothing:antialiased}
main{width:min(560px,100%);background:var(--card);border:1px solid var(--line);border-radius:24px;padding:40px 36px;box-shadow:0 30px 80px rgba(0,0,0,.18)}
.mark{display:flex;align-items:center;gap:12px;margin-bottom:28px}
.ring{width:36px;height:36px;border-radius:50%;border:6px solid var(--accent);flex:none}
.code{font:700 13px/1 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.08em;color:var(--accent);background:var(--soft);padding:7px 10px;border-radius:999px}
h1{font-size:28px;line-height:1.2;letter-spacing:-.4px;margin:0 0 12px}
p{margin:0 0 10px;color:var(--muted);font-size:15px;line-height:1.6}
.host{font:600 14px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;color:var(--text);background:var(--soft);padding:2px 8px;border-radius:8px;word-break:break-all}
.en{margin-top:24px;padding-top:20px;border-top:1px solid var(--line)}
.en h2{font-size:16px;margin:0 0 6px}.en p{font-size:14px}
code{font:13px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;background:var(--soft);padding:2px 6px;border-radius:6px;color:var(--text)}
ol{margin:6px 0 0;padding-left:20px;color:var(--muted);font-size:14px;line-height:1.8}
footer{margin-top:28px;font-size:12px;color:var(--muted);display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}`

// page tek bir sayfa; trBody/enBody HTML (güvenilir, kodda yazılı). ssi=true ise SSI değişkenleri kullanılabilir.
func page(title, code, trTitle, trBody, enTitle, enBody, foot string) string {
	var b strings.Builder
	// satır sonları yöneticinin sayfayı panelde düzenleyebilmesi için (karar #131)
	b.WriteString("<!doctype html>\n<html lang=\"tr\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n<meta name=\"robots\" content=\"noindex\">\n")
	fmt.Fprintf(&b, "<title>%s</title>\n<style>\n%s\n</style>\n</head>\n<body>\n<main>\n", title, pageCSS)
	fmt.Fprintf(&b, "<div class=\"mark\"><span class=\"ring\" aria-hidden=\"true\"></span>%s</div>\n", code)
	fmt.Fprintf(&b, "<h1>%s</h1>\n%s\n<div class=\"en\" lang=\"en\">\n<h2>%s</h2>\n%s\n</div>\n", trTitle, trBody, enTitle, enBody)
	if foot != "" {
		fmt.Fprintf(&b, "<footer>%s</footer>\n", foot)
	}
	b.WriteString("</main>\n</body>\n</html>\n")
	return b.String()
}

const ssiHost = `<span class="host"><!--# echo var="host" default="" --></span>`

func errorPages() map[string]string {
	codeSSI := `<span class="code">HTTP <!--# echo var="status" default="5xx" --></span>`
	return map[string]string{
		"403.html": page("403 · Erişim engellendi", `<span class="code">HTTP 403</span>`,
			"Bu sayfaya erişim engellendi",
			`<p>`+ssiHost+` bu isteği reddetti. Gizli bir dosyaya, klasör listesine ya da güvenlik kurallarının engellediği bir adrese erişilmeye çalışılmış olabilir.</p><p>Bir hata olduğunu düşünüyorsan site sahibine haber ver.</p>`,
			"Access to this page is forbidden",
			`<p>The site refused this request. You may have requested a hidden file, a directory listing or an address blocked by the security rules. If you think this is a mistake, contact the site owner.</p>`, ""),
		"404.html": page("404 · Sayfa bulunamadı", `<span class="code">HTTP 404</span>`,
			"Aradığın sayfa bulunamadı",
			`<p>`+ssiHost+` üzerinde bu adreste bir sayfa ya da dosya yok. Adres yanlış yazılmış ya da sayfa taşınmış olabilir.</p>`,
			"Page not found",
			`<p>There is no page or file at this address. The link may be mistyped or the page may have moved.</p>`, ""),
		"50x.html": page("Site geçici olarak yanıt veremiyor", codeSSI,
			"Site şu an yanıt veremiyor",
			`<p>`+ssiHost+` isteği işlerken bir sorun oluştu. Genellikle birkaç dakika içinde kendiliğinden düzelir; sayfayı biraz sonra yenile.</p><p>Sorun sürerse site sahibine haber ver.</p>`,
			"The site is temporarily unavailable",
			`<p>Something went wrong while handling the request. This usually resolves itself within a few minutes; please refresh the page shortly. If it persists, contact the site owner.</p>`, ""),
		"suspended.html": page("Hizmet askıya alındı", `<span class="code">HTTP 503</span>`,
			"Bu site geçici olarak askıya alındı",
			`<p>`+ssiHost+` barındırma sağlayıcısı tarafından askıya alındı. Site sahibiysen barındırma sağlayıcınla iletişime geç.</p>`,
			"This site has been suspended",
			`<p>The hosting service for this site has been suspended by the provider. If you own the site, please contact your hosting provider.</p>`, ""),
		// panelin PHP-FPM'i çalışmıyorsa (Laravel hiç çalışamaz) panel nginx'i bunu gösterir
		"panel-down.html": page("Panel yanıt vermiyor", `<span class="code">NonePanel · HTTP <!--# echo var="status" default="502" --></span>`,
			"Panel şu an yanıt veremiyor",
			`<p>Panelin PHP servisi çalışmıyor ya da yeniden başlatılıyor. Sunucudaki siteler bundan etkilenmez. Birkaç saniye sonra sayfayı yenile.</p><p>Sürerse sunucuya SSH ile bağlanıp şunu çalıştır: <code>systemctl restart php84-php-fpm</code></p>`,
			"The panel is not responding",
			`<p>The panel's PHP service is not running or is restarting. Hosted sites are not affected. Refresh in a few seconds. If it persists, connect over SSH and run <code>systemctl restart php84-php-fpm</code>.</p>`, ""),
		"no-site.html": page("Bu adreste bir site yok", `<span class="code">NonePanel</span>`,
			"Bu adreste bir site yok",
			`<p>`+ssiHost+` bu sunucuda tanımlı değil. Alan adının DNS kaydı yanlış sunucuyu gösteriyor olabilir ya da site henüz eklenmemiş olabilir.</p>`,
			"No site at this address",
			`<p>This domain is not configured on this server. Its DNS record may point to the wrong server, or the site has not been added yet.</p>`, ""),
	}
}

// welcomeTemplateDefault yeni site karşılama sayfasının varsayılan şablonu; {{alan_adi}} sitenin adıyla değişir
func welcomeTemplateDefault() string {
	h := welcomeVar
	return strings.Replace(page(h+" · Site hazır", `<span class="code">`+h+`</span>`,
		"Siten hazır",
		`<p><span class="host">`+h+`</span> artık bu sunucuda yayında. Bu sayfa, sen kendi dosyalarını yükleyene kadar görünen geçici bir karşılama sayfasıdır.</p>
<ol><li>Dosyalarını panelin <b>Dosya yöneticisi</b>, SFTP ya da FTP ile <code>public_html</code> klasörüne yükle.</li><li>WordPress gibi bir uygulama kuracaksan önce panelden bir veritabanı oluştur.</li><li>Ücretsiz SSL sertifikasını panelde <b>Alan adları</b> sayfasından al.</li></ol>`,
		"Your site is ready",
		`<p>This domain is now live on this server. This temporary welcome page is shown until you upload your own files to the <code>public_html</code> folder (file manager, SFTP or FTP).</p>`,
		`<span>NonePanel</span><span>`+h+`</span>`), "<head>", `<head><meta name="generator" content="`+welcomeMarker+`">`, 1)
}

// welcomeFor yeni bir sitenin public_html/index.html'i (yöneticinin şablonu ya da varsayılan, alan adıyla; karar #131)
func welcomeFor(host string) string {
	out := strings.ReplaceAll(pageCurrent("welcome"), welcomeVar, html.EscapeString(host))
	if !strings.Contains(out, welcomeMarker) { // Git yayını (#111) karşılama sayfasını bu işaretle tanır
		out = "<!-- " + welcomeMarker + " -->\n" + out
	}
	return out
}

// isWelcome dosya NonePanel karşılama sayfası mı (eski sürümün "Site hazır" sayfası dahil)
func isWelcome(b []byte) bool {
	s := string(b)
	return strings.Contains(s, welcomeMarker) || strings.Contains(s, "<title>Site hazır</title>")
}

// EnsurePages sayfaları yazar (NoneCore açılışında)
func EnsurePages() {
	for _, d := range []string{pagesDir, defaultSite} {
		_ = os.MkdirAll(d, 0o755)
		_ = os.Chmod(d, 0o755)
	}
	for name := range errorPages() {
		_ = writeFileAtomic(filepath.Join(pagesDir, name), []byte(pageCurrent(strings.TrimSuffix(name, ".html"))), 0o644)
	}
	// varsayılan sunucu (tanımsız alan adları): eski kurulumlar default-site/index.html'i kullanır
	_ = writeFileAtomic(filepath.Join(defaultSite, "index.html"), []byte(pageCurrent("no-site")), 0o644)
	_ = run(context.Background(), "/usr/sbin/restorecon", "-R", pagesDir, defaultSite)
}

// sitePagesRules vhost'a eklenen hata sayfası kuralları (yalnızca nginx'in ürettiği yanıtlar)
func sitePagesRules(own map[string]string) string {
	var b strings.Builder
	def := map[string]string{"403": "403.html", "404": "404.html", "500": "50x.html", "502": "50x.html", "503": "50x.html", "504": "50x.html"}
	for _, code := range []string{"403", "404", "500", "502", "503", "504"} {
		if p := own[code]; p != "" { // sitenin kendi sayfası (karar #130)
			fmt.Fprintf(&b, "    error_page %s %s;\n", code, p)
		} else {
			fmt.Fprintf(&b, "    error_page %s %s%s;\n", code, pagesLocation, def[code])
		}
	}
	b.WriteString("    location ^~ " + pagesLocation + " { internal; ssi on; alias " + pagesDir + "/; }\n")
	return b.String()
}
