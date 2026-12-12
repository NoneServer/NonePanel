package scanner

import (
	"strings"
	"testing"
)

// Örnekler çalışma anında parçalardan kurulur: dosyanın kendisi web shell'e benzemesin
// (geliştirici bilgisayarındaki virüs tarayıcı test dosyasını siliyor).
var tok = strings.NewReplacer("{EV}", "ev"+"al", "{AS}", "as"+"sert", "{B64}", "base"+"64_decode", "{GZ}", "gz"+"inflate",
	"{R13}", "str_"+"rot13", "{SYS}", "sys"+"tem", "{G}", "$_"+"GET", "{P}", "$_"+"POST", "{R}", "$_"+"REQUEST",
	"{PR}", "preg_"+"replace", "{FM}", "Files"+"Man", "{O}", "<"+"?php")

func TestCheck(t *testing.T) {
	cases := []struct{ path, body, want string }{
		{"public_html/a.php", `{O} {EV}({B64}("ZWNobyAxOw=="));`, "NP.PHP.EvalEncoded"},
		{"public_html/a.php", `{O} @{EV}( {GZ}( {R13}($x)));`, "NP.PHP.EvalEncoded"},
		{"public_html/b.php", `{O} {SYS}({G}['c']);`, "NP.PHP.InputExec"},
		{"public_html/b.php", `{O} {AS}(stripslashes({R}[x]));`, "NP.PHP.InputExec"},
		{"public_html/c.php", `{O} $f="a"."b"; $f({P}['x']);`, "NP.PHP.VarFuncInput"},
		{"public_html/d.php", `{O} {PR}("/.*/e", {P}['x'], "");`, "NP.PHP.PregReplaceE"},
		{"public_html/e.php", `{O} $auth = 1; // {FM}`, "NP.PHP.KnownShell"},
		{"public_html/f.php", `{O} $x="` + strings.Repeat("QUJD", 600) + `"; {EV}($y);`, "NP.PHP.LongEncoded"},
		{"public_html/wp-content/uploads/2026/x.php", `{O} echo 1;`, "NP.PHP.InUploads"},
		{"public_html/wp-content/uploads/index.php", `{O} // Silence is golden.`, ""},
		{"public_html/wp-content/uploads/2026/logo.jpg", "GIF89a{O} echo 1;", "NP.PHP.Hidden"},
		{"public_html/favicon.ico", "{O} include 'x';", "NP.PHP.Hidden"},
		{"public_html/logo.jpg", "{O} echo 1;", ""},
		{"public_html/index.php", `{O} require __DIR__.'/wp-blog-header.php'; echo {B64}($x);`, ""},
		{"public_html/g.php", `{O} {PR}('/a/i', 'b', $s); $f = {P}['name'];`, ""},
	}
	for _, c := range cases {
		got, _ := Check(c.path, []byte(tok.Replace(c.body)))
		if got != c.want {
			t.Errorf("%s: %q bekleniyordu, %q geldi", c.path, c.want, got)
		}
	}
}
