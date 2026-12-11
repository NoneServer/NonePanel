package ops

import (
	"encoding/json"
	"go/ast"
	"go/parser"
	"go/token"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"testing"
)

var reTurkish = regexp.MustCompile(`[çğıöşüÇĞİÖŞÜ]`)
var reVerb = regexp.MustCompile(`%(\[\d+\])?[-+# 0]*\d*(\.\d+)?[a-zA-Z%]`)

// messageFormats ops ve server kaynaklarındaki çevrilebilir mesaj biçimlerini toplar:
// Errf(kod, BİÇİM), errf(BİÇİM), T(ctx, BİÇİM), fail(ADIM, …) ve bu çağrılara
// doğrudan verilen Türkçe sabit dizgiler.
func messageFormats(t *testing.T) []string {
	t.Helper()
	set := map[string]bool{}
	files, _ := filepath.Glob("*.go")
	srv, _ := filepath.Glob("../server/*.go")
	for _, d := range []string{"../validate", "../execx"} {
		x, _ := filepath.Glob(d + "/*.go")
		srv = append(srv, x...)
	}
	fset := token.NewFileSet()
	for _, f := range append(files, srv...) {
		if strings.HasSuffix(f, "_test.go") {
			continue
		}
		af, err := parser.ParseFile(fset, f, nil, 0)
		if err != nil {
			t.Fatal(err)
		}
		ast.Inspect(af, func(n ast.Node) bool {
			call, ok := n.(*ast.CallExpr)
			if !ok {
				return true
			}
			name := ""
			switch fn := call.Fun.(type) {
			case *ast.Ident:
				name = fn.Name
			case *ast.SelectorExpr:
				name = fn.Sel.Name
			}
			kinds := map[string]int{"Errf": 1, "errf": 0, "T": 1, "fail": 0, "Errorf": 0, "logf": 0, "newMsg": 0, "progress": 0}
			if sel, ok := call.Fun.(*ast.SelectorExpr); ok && sel.Sel.Name == "Errorf" {
				if x, ok := sel.X.(*ast.Ident); !ok || x.Name != "msg" {
					return true
				}
			}
			idx, ok := kinds[name]
			if !ok || len(call.Args) <= idx {
				return true
			}
			for i, a := range call.Args {
				lit, ok := a.(*ast.BasicLit)
				if !ok || lit.Kind != token.STRING {
					continue
				}
				s, err := strconv.Unquote(lit.Value)
				if err != nil {
					continue
				}
				if i == idx || (i > idx && reTurkish.MatchString(s)) {
					if strings.TrimSpace(strings.Trim(s, "%v%s%d%q:() ")) != "" {
						set[s] = true
					}
				}
			}
			return true
		})
	}
	out := make([]string, 0, len(set))
	for k := range set {
		out = append(out, k)
	}
	sort.Strings(out)
	return out
}

func verbs(s string) []string {
	v := reVerb.FindAllString(s, -1)
	out := []string{}
	for _, x := range v {
		if x != "%%" {
			out = append(out, x[len(x)-1:])
		}
	}
	sort.Strings(out)
	return out
}

func TestCatalog(t *testing.T) {
	formats := messageFormats(t)
	missing := []string{}
	for _, f := range formats {
		en, ok := catalogEN[f]
		if !ok {
			if reTurkish.MatchString(f) || strings.Contains(f, " ") {
				missing = append(missing, f)
			}
			continue
		}
		if strings.Join(verbs(f), ",") != strings.Join(verbs(en), ",") && !strings.Contains(en, "%[") {
			t.Errorf("biçim fiilleri uyuşmuyor:\n  tr: %q\n  en: %q", f, en)
		}
	}
	if p := os.Getenv("I18N_DUMP"); p != "" {
		b, _ := json.MarshalIndent(missing, "", " ")
		_ = os.WriteFile(p, b, 0o644)
	}
	if len(missing) > 0 {
		t.Errorf("İngilizce kataloğunda %d biçim eksik (I18N_DUMP=dosya ile listele)", len(missing))
	}
}

func TestRenderEN(t *testing.T) {
	catalogEN["deneme %s: %v"] = "test %s: %v"
	catalogEN["iç hata"] = "inner error"
	defer delete(catalogEN, "deneme %s: %v")
	defer delete(catalogEN, "iç hata")
	e := Errf("x", "deneme %s: %v", "a", errf("iç hata"))
	if got := e.Localized("en").Message; got != "test a: inner error" {
		t.Fatalf("en: %q", got)
	}
	if e.Message != "deneme a: iç hata" {
		t.Fatalf("tr: %q", e.Message)
	}
}
