package ops

import (
	"testing"
)

func TestStatAdd(t *testing.T) {
	statsSalt = make([]byte, 32)
	mon := map[string]statMonth{}
	lines := []string{
		`203.0.113.5 - - [19/Dec/2026:10:00:01 +0300] "GET /hakkimizda?x=1 HTTP/2.0" 200 5120 "https://www.google.com/search?q=a" "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36" www.alpha.test`,
		`203.0.113.5 - - [19/Dec/2026:10:00:02 +0300] "GET /style.css HTTP/2.0" 200 900 "https://alpha.test/hakkimizda" "Mozilla/5.0 (Windows NT 10.0) Chrome/131.0 Safari/537.36" alpha.test`,
		`198.51.100.9 - - [19/Dec/2026:11:00:00 +0300] "GET /yok HTTP/1.1" 404 10 "-" "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1" alpha.test`,
		`66.249.66.1 - - [19/Dec/2026:12:00:00 +0300] "GET / HTTP/1.1" 200 100 "-" "Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)" alpha.test`,
		`198.51.100.9 - - [19/Dec/2026:12:30:00 +0300] "GET / HTTP/1.1" 200 300 "-" "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1" alpha.test`,
		`bozuk satır`,
	}
	n := 0
	for _, l := range lines {
		if statAdd(mon, l) {
			n++
		}
	}
	if n != 5 {
		t.Fatalf("tanınan satır %d", n)
	}
	d := mon["2026-12"]["2026-12-19"]["alpha.test"]
	if d == nil {
		t.Fatal("özet yok")
	}
	if d.Hits != 5 || d.Pages != 2 || d.Bots != 1 || len(d.ipset) != 2 || d.Bytes != 5120+900+10+100+300 {
		t.Fatalf("hits=%d pages=%d bots=%d ips=%d bytes=%d", d.Hits, d.Pages, d.Bots, len(d.ipset), d.Bytes)
	}
	if d.Paths["/hakkimizda"] != 1 || d.NotFound["/yok"] != 1 || d.Refs["google.com"] != 1 || d.Browser["Chrome"] != 1 || d.OS["iOS"] != 1 || d.BotNames["Googlebot"] != 1 {
		t.Fatalf("ayrıntılar: %+v %+v %+v %+v %+v %+v", d.Paths, d.NotFound, d.Refs, d.Browser, d.OS, d.BotNames)
	}
	if d.Status["2xx"] != 4 || d.Status["4xx"] != 1 {
		t.Fatalf("durum: %+v", d.Status)
	}
}
