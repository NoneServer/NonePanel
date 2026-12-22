package ops

import (
	"context"
	"regexp"
	"sort"
	"sync"
	"time"
)

// SiteApp tanıtım sitesinde gösterilen uygulama bilgisi
type SiteApp struct {
	Key     string `json:"key"`
	Title   string `json:"title"`
	Version string `json:"version,omitempty"`
	PHPMin  string `json:"php_min,omitempty"`
	Update  bool   `json:"update"`
}

// SiteInfo tanıtım sitelerinin okuduğu güncel bilgiler (info.json): uygulama kataloğu ve son
// sürümleri, kurulabilir PHP sürümleri. GitHub Actions'ta her gün yeniden üretilir; panel kullanmaz.
func SiteInfo(ctx context.Context) map[string]any {
	apps := make([]SiteApp, len(waDefs))
	var wg sync.WaitGroup
	for i, d := range waDefs {
		apps[i] = SiteApp{Key: d.Key, Title: d.Title, PHPMin: d.PHPMin, Update: d.Update}
		wg.Add(1)
		go func(i int, key string) {
			defer wg.Done()
			c, cancel := context.WithTimeout(ctx, 60*time.Second)
			defer cancel()
			// Drupal: drush yeni ana sürümü desteklemiyorsa kurulum bir önceki ana sürüme düşer;
			// hangi sürümün kurulacağı kurulum anında belli olur, sitede yanlış sürüm gösterilmesin
			if key == "drupal" {
				return
			}
			if r, err := waResolve(c, key); err == nil {
				apps[i].Version = r.Version
				if r.PHPMin != "" {
					apps[i].PHPMin = r.PHPMin
				}
			}
		}(i, d.Key)
	}
	php := sitePHP(ctx)
	wg.Wait()
	out := map[string]any{"apps": apps, "app_count": len(apps), "generated": time.Now().UTC().Format(time.RFC3339)}
	if len(php) > 0 {
		out["php"] = map[string]any{"versions": php, "min": php[0], "max": php[len(php)-1]}
	}
	return out
}

// sitePHP Remi deposunda (AlmaLinux 10) panelin kurabildiği PHP sürümleri
func sitePHP(ctx context.Context) []string {
	c, cancel := context.WithTimeout(ctx, 60*time.Second)
	defer cancel()
	b, err := waGet(c, "https://rpms.remirepo.net/enterprise/10/safe/x86_64/", 32<<20)
	if err != nil {
		return nil
	}
	seen := map[string]bool{}
	for _, m := range regexp.MustCompile(`php([5-9][0-9])-php-fpm-[0-9]`).FindAllStringSubmatch(string(b), -1) {
		v := m[1][:1] + "." + m[1][1:]
		if _, ok := phpEOL[v]; ok && !waVerLess(v, "7.4") {
			seen[v] = true
		}
	}
	vs := make([]string, 0, len(seen))
	for v := range seen {
		vs = append(vs, v)
	}
	sort.Slice(vs, func(i, j int) bool { return waVerLess(vs[i], vs[j]) })
	return vs
}
