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
	"regexp"
	"strings"
)

const (
	pagesDir      = "/usr/share/nonepanel/pages"
	defaultSite   = "/usr/share/nonepanel/default-site"
	pagesLocation = "/__nonepanel/"
	welcomeMarker = "np-welcome" // Git yayını (#111) bu işaretle varsayılan sayfayı tanır
)

const pageCSS = `:root{color-scheme:dark;--bg:#0B0A12;--card:rgba(23,21,31,.72);--line:rgba(255,255,255,.08);--text:#F4F3F8;--muted:#A9A5BA;--accent:#F0353D;--accent2:#7B5CFF;--soft:rgba(255,255,255,.06);--grid:rgba(255,255,255,.035)}
@media (prefers-color-scheme:light){:root{color-scheme:light;--bg:#F1EFF6;--card:rgba(255,255,255,.78);--line:rgba(20,18,31,.09);--text:#1B1925;--muted:#575366;--accent:#C81E25;--accent2:#5B3FE0;--soft:rgba(20,18,31,.05);--grid:rgba(20,18,31,.045)}}
*{box-sizing:border-box}html,body{height:100%}
body{margin:0;font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;background:var(--bg);color:var(--text);display:grid;place-items:center;padding:24px;-webkit-font-smoothing:antialiased;overflow-x:hidden;position:relative}
body::before{content:"";position:fixed;inset:0;background-image:linear-gradient(var(--grid) 1px,transparent 1px),linear-gradient(90deg,var(--grid) 1px,transparent 1px);background-size:44px 44px;-webkit-mask-image:radial-gradient(ellipse at 50% 40%,#000 30%,transparent 75%);mask-image:radial-gradient(ellipse at 50% 40%,#000 30%,transparent 75%);pointer-events:none}
.glow{position:fixed;width:520px;height:520px;border-radius:50%;filter:blur(90px);opacity:.38;pointer-events:none;animation:drift 18s ease-in-out infinite alternate}
.glow.a{background:var(--accent);top:-180px;left:-140px}.glow.b{background:var(--accent2);bottom:-200px;right:-160px;animation-delay:-9s;opacity:.3}
@keyframes drift{0%{transform:translate(0,0) scale(1)}50%{transform:translate(60px,40px) scale(1.12)}100%{transform:translate(-30px,70px) scale(.95)}}
main{position:relative;z-index:1;width:min(600px,100%);background:var(--card);border:1px solid var(--line);border-radius:28px;padding:40px 38px 34px;box-shadow:0 40px 120px rgba(0,0,0,.35);-webkit-backdrop-filter:blur(18px) saturate(140%);backdrop-filter:blur(18px) saturate(140%);overflow:hidden;animation:rise .7s cubic-bezier(.2,.8,.2,1) both}
main::before{content:"";position:absolute;left:0;right:0;top:0;height:2px;background:linear-gradient(90deg,transparent,var(--accent),var(--accent2),transparent);background-size:200% 100%;animation:shine 4s linear infinite}
@keyframes rise{from{opacity:0;transform:translateY(18px) scale(.98)}to{opacity:1;transform:none}}
@keyframes shine{from{background-position:200% 0}to{background-position:-200% 0}}
.mark{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:26px}
.brand{display:flex;align-items:center;gap:10px;font-size:18px;font-weight:300;letter-spacing:-.2px}.brand b{font-weight:700}.brand i{font-style:normal;font-weight:700;color:var(--accent)}
.logo{width:38px;height:38px;flex:none;filter:drop-shadow(0 6px 18px rgba(240,53,61,.35))}
.logo .orb{transform-origin:32px 32px;animation:spin 9s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.code{font:700 12px/1 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.08em;color:var(--accent);background:var(--soft);border:1px solid var(--line);padding:7px 11px;border-radius:999px;white-space:nowrap}
.big{font-size:clamp(84px,18vw,132px);font-weight:800;line-height:.9;letter-spacing:-6px;margin:0 0 14px;background:linear-gradient(135deg,var(--accent) 10%,var(--accent2) 90%);-webkit-background-clip:text;background-clip:text;color:transparent;filter:drop-shadow(0 10px 40px rgba(240,53,61,.25))}
.hero{display:grid;place-items:center;margin:0 0 18px}.hero svg{width:96px;height:96px}
.hero .r1{transform-origin:50px 50px;animation:spin 14s linear infinite}.hero .r2{transform-origin:50px 50px;animation:spin 9s linear infinite reverse}
.hero .core{animation:pulse 2.6s ease-in-out infinite;transform-origin:50px 50px}
@keyframes pulse{0%,100%{transform:scale(1);opacity:1}50%{transform:scale(1.08);opacity:.85}}
h1{font-size:28px;line-height:1.2;letter-spacing:-.5px;margin:0 0 12px}
p{margin:0 0 10px;color:var(--muted);font-size:15px;line-height:1.65}
.host{font:600 14px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;color:var(--text);background:var(--soft);border:1px solid var(--line);padding:2px 8px;border-radius:8px;word-break:break-all}
.en{margin-top:24px;padding-top:20px;border-top:1px solid var(--line)}
.en h2{font-size:16px;margin:0 0 6px}.en p{font-size:14px}
code{font:13px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;background:var(--soft);padding:2px 6px;border-radius:6px;color:var(--text)}
ol{margin:6px 0 0;padding-left:20px;color:var(--muted);font-size:14px;line-height:1.8}
footer{margin-top:28px;font-size:12px;color:var(--muted);display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
@media (max-width:520px){main{padding:30px 22px 26px}.big{letter-spacing:-4px}}
@media (prefers-reduced-motion:reduce){*,*::before{animation:none!important}}`

// pageLogo NonePanel işareti (dönen halka)
const pageLogo = `<svg class="logo" viewBox="0 0 64 64" aria-hidden="true"><rect width="64" height="64" rx="16" fill="#14121F"/><g class="orb"><circle cx="32" cy="32" r="17" fill="none" stroke="#F0353D" stroke-width="7" stroke-dasharray="80 27" stroke-linecap="round"/></g><rect x="25" y="27" width="14" height="3.5" rx="1.75" fill="#fff"/><rect x="25" y="34" width="9" height="3.5" rx="1.75" fill="#fff" opacity=".6"/></svg>`

// pageHero hata kodu olmayan sayfalarda (karşılama, site yok) büyük hareketli işaret
const pageHero = `<div class="hero" aria-hidden="true"><svg viewBox="0 0 100 100"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#F0353D"/><stop offset="1" stop-color="#7B5CFF"/></linearGradient></defs><g class="r1"><circle cx="50" cy="50" r="44" fill="none" stroke="url(#g)" stroke-width="2" stroke-dasharray="6 10" opacity=".55"/></g><g class="r2"><circle cx="50" cy="50" r="33" fill="none" stroke="url(#g)" stroke-width="7" stroke-dasharray="120 88" stroke-linecap="round"/></g><g class="core"><rect x="40" y="44" width="20" height="4.5" rx="2.25" fill="currentColor"/><rect x="40" y="52" width="13" height="4.5" rx="2.25" fill="currentColor" opacity=".55"/></g></svg></div>`

var reBigCode = regexp.MustCompile(`HTTP (\d{3})`)

// page tek bir sayfa; trBody/enBody HTML (güvenilir, kodda yazılı). Kodlu sayfalarda büyük renkli hata kodu,
// diğerlerinde hareketli işaret gösterilir (karar #139).
func page(title, code, trTitle, trBody, enTitle, enBody, foot string) string {
	big := ""
	if m := reBigCode.FindStringSubmatch(code); m != nil {
		big = m[1]
	} else if strings.Contains(code, `echo var="status"`) {
		big = `<!--# echo var="status" default="5xx" -->`
	}
	var b strings.Builder
	// satır sonları yöneticinin sayfayı panelde düzenleyebilmesi için (karar #131)
	b.WriteString("<!doctype html>\n<html lang=\"tr\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n<meta name=\"robots\" content=\"noindex\">\n")
	fmt.Fprintf(&b, "<title>%s</title>\n<style>\n%s\n</style>\n</head>\n<body>\n<div class=\"glow a\"></div><div class=\"glow b\"></div>\n<main>\n", title, pageCSS)
	fmt.Fprintf(&b, "<div class=\"mark\"><span class=\"brand\">%s<span>n<i>O</i>ne<b>panel</b></span></span>%s</div>\n", pageLogo, code)
	if big != "" {
		fmt.Fprintf(&b, "<div class=\"big\" aria-hidden=\"true\">%s</div>\n", big)
	} else {
		b.WriteString(pageHero + "\n")
	}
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
		"no-site.html": page("Bu adreste bir site yok", `<span class="code">SİTE YOK · NO SITE</span>`,
			"Bu adreste bir site yok",
			`<p>`+ssiHost+` bu sunucuda tanımlı değil. Alan adının DNS kaydı yanlış sunucuyu gösteriyor olabilir ya da site henüz eklenmemiş olabilir.</p>`,
			"No site at this address",
			`<p>This domain is not configured on this server. Its DNS record may point to the wrong server, or the site has not been added yet.</p>`, ""),
	}
}

// welcomeTemplateDefault yeni site karşılama sayfasının varsayılan şablonu; {{alan_adi}} sitenin adıyla değişir
func welcomeTemplateDefault() string {
	h := welcomeVar
	return strings.Replace(page(h+" · Yayında", `<span class="code">`+h+`</span>`,
		"Siten yayında!",
		`<p><span class="host">`+h+`</span> bu sunucuda hazır ve seni bekliyor. Dosyalarını yüklediğin anda bu sayfanın yerini senin siten alacak.</p>`,
		"You're live!",
		`<p>This domain is ready on this server. As soon as you upload your files, your site takes over this page.</p>`,
		""), "<head>", `<head><meta name="generator" content="`+welcomeMarker+`">`, 1)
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
	// NoneCore umask 077 ile çalışır: temiz kurulumda /usr/share/nonepanel'i ilk o oluşturursa 0700 kalır ve nginx
	// sayfalara ulaşamaz (403). Üst klasör de açıkça 0755 yapılır.
	for _, d := range []string{filepath.Dir(pagesDir), pagesDir, defaultSite} {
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
