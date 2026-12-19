package ops

// Sunucu sayfalarını düzenleme (karar #131): yönetici 403, 404, 50x, askı, "bu adreste site yok" (sunucu adı/IP ve
// tanımsız alan adları), panel yanıt vermiyor ve yeni site karşılama sayfasını değiştirebilir, varsayılanı görebilir
// ve varsayılana dönebilir. Değiştirilen sayfalar /etc/nonepanel/pages/<ad>.html'de durur; NoneCore açılışta ve her
// kayıtta /usr/share/nonepanel/pages'e yazar (sürüm güncellemesi yöneticinin sayfasının üzerine yazmaz).

import (
	"context"
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"time"
	"unicode/utf8"

	"noneserver.com/nonecore/internal/fm"
)

const welcomeVar = "{{alan_adi}}"

var pageOverrideDir = "/etc/nonepanel/pages"

var pageNames = []string{"welcome", "no-site", "404", "403", "50x", "suspended", "panel-down"}

func pageDefault(name string) string {
	if name == "welcome" {
		return welcomeTemplateDefault()
	}
	return errorPages()[name+".html"]
}

func pageCurrent(name string) string {
	if b, err := os.ReadFile(filepath.Join(pageOverrideDir, name+".html")); err == nil && len(b) > 0 {
		return string(b)
	}
	return pageDefault(name)
}

func init() {
	register(Op{Name: "pages.list", ReadOnly: true, Run: pagesList})
	register(Op{Name: "pages.set", Run: pagesSet})
}

func pagesList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	out := []map[string]any{}
	for _, n := range pageNames {
		_, err := os.Stat(filepath.Join(pageOverrideDir, n+".html"))
		out = append(out, map[string]any{"name": n, "custom": err == nil, "html": pageCurrent(n), "default": pageDefault(n)})
	}
	return map[string]any{"pages": out, "variable": welcomeVar}, nil
}

func pagesSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Name          string `json:"name"`
		HTML          string `json:"html"`
		ApplyExisting bool   `json:"apply_existing"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if !slicesContains(pageNames, p.Name) {
		return nil, Errf("invalid_params", "bilinmeyen sayfa: %s", p.Name)
	}
	if len(p.HTML) > 256<<10 || !utf8.ValidString(p.HTML) || strings.ContainsRune(p.HTML, 0) {
		return nil, Errf("invalid_params", "sayfa en fazla 256 KB, geçerli UTF-8 metin olmalı")
	}
	f := filepath.Join(pageOverrideDir, p.Name+".html")
	h := strings.TrimSpace(p.HTML)
	if h == "" || h == strings.TrimSpace(pageDefault(p.Name)) {
		_ = os.Remove(f) // varsayılana dön
	} else {
		_ = os.MkdirAll(pageOverrideDir, 0o755)
		if err := writeFileAtomic(f, []byte(p.HTML), 0o644); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	}
	EnsurePages()
	updated := 0
	if p.Name == "welcome" && p.ApplyExisting {
		updated = welcomeApplyExisting(ctx)
	}
	return map[string]any{"name": p.Name, "custom": h != "" && h != strings.TrimSpace(pageDefault(p.Name)), "updated_sites": updated}, nil
}

// welcomeApplyExisting hâlâ karşılama sayfasını gösteren (sahibi değiştirmemiş) sitelerin index.html'ini yeni
// şablonla yazar; dosya hesap kullanıcısı olarak yazılır
func welcomeApplyExisting(ctx context.Context) int {
	states, err := allStates()
	if err != nil {
		return 0
	}
	n := 0
	for _, s := range states {
		for _, st := range s.sites() {
			rel, err := filepath.Rel(filepath.Join(homeRoot, s.Username), filepath.Join(st.Root, "index.html"))
			if err != nil || strings.HasPrefix(rel, "..") {
				continue
			}
			raw, e := runFM(ctx, s, fm.Request{Op: "read", Path: rel}, nil, nil, 20*time.Second)
			if e != nil {
				continue
			}
			var r struct {
				Content string `json:"content"`
			}
			_ = json.Unmarshal(raw, &r)
			if !isWelcome([]byte(r.Content)) {
				continue
			}
			c := welcomeFor(st.Host)
			if _, e := runFM(ctx, s, fm.Request{Op: "write", Path: rel, Content: &c}, nil, nil, 20*time.Second); e == nil {
				n++
			}
		}
	}
	return n
}
