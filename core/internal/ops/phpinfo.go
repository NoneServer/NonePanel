package ops

// PHP bilgisi (phpinfo karşılığı, karar #84): kurulu bir PHP sürümünün yapılandırması, eklentileri ve
// o sürümü kullanan hesapların havuz (PHP-FPM) ayarları. Değerler sürümün CLI ikilisinden okunur
// (aynı php.ini ve eklenti klasörü); hesap havuzlarının php_admin_value / php_admin_flag ezmeleri ayrıca listelenir.

import (
	"context"
	"encoding/json"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

// sabit betik: kullanıcı girdisi içermez
const phpInfoScript = `$o = [
 'version' => PHP_VERSION, 'zend' => zend_version(), 'os' => PHP_OS_FAMILY, 'arch' => php_uname('m'),
 'ini_file' => php_ini_loaded_file() ?: '', 'scanned' => array_values(array_filter(array_map('trim', explode(',', (string) php_ini_scanned_files())))),
 'extensions' => get_loaded_extensions(), 'zend_extensions' => get_loaded_extensions(true),
 'ini' => [], 'opcache' => function_exists('opcache_get_configuration') ? (bool) ini_get('opcache.enable') : null,
];
foreach (ini_get_all(null, true) as $k => $v) { $o['ini'][$k] = ['local' => $v['local_value'], 'global' => $v['global_value'], 'access' => $v['access']]; }
echo json_encode($o, JSON_PARTIAL_OUTPUT_ON_ERROR);`

var rePoolOverride = regexp.MustCompile(`^\s*php_admin_(value|flag)\[([a-zA-Z0-9_.]+)\]\s*=\s*(.*)$`)

func init() {
	register(Op{Name: "php.info", ReadOnly: true, Run: phpInfo})
}

type poolOverride struct {
	Account string            `json:"account"`
	Domain  string            `json:"domain"`
	Values  map[string]string `json:"values"`
}

func phpInfo(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Version string `json:"version"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.PHPVersion(p.Version); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if _, err := os.Stat(phpCLI(p.Version)); err != nil {
		return nil, Errf("not_found", "PHP %s sunucuda kurulu değil", p.Version)
	}
	r, err := execx.Run(ctx, 30*time.Second, phpCLI(p.Version), "-d", "display_errors=0", "-d", "error_reporting=0", "-r", phpInfoScript)
	if err != nil || r.ExitCode != 0 {
		return nil, Errf("failed", "PHP %s bilgisi okunamadı: %s", p.Version, strings.TrimSpace(r.Stderr))
	}
	var info map[string]any
	if err := json.Unmarshal([]byte(r.Stdout), &info); err != nil {
		return nil, Errf("failed", "PHP %s bilgisi okunamadı: %s", p.Version, err.Error())
	}
	// CLI bazı değerleri kendisi zorlar (ör. max_execution_time=0, output_buffering=0); sitelerde (FPM)
	// php.ini ve conf.d'deki değer geçerli: bunları dosyalardan oku
	cliForced := []string{"max_execution_time", "display_errors", "html_errors", "implicit_flush", "output_buffering", "register_argc_argv"}
	files := []string{}
	if f, ok := info["ini_file"].(string); ok && f != "" {
		files = append(files, f)
	}
	if sc, ok := info["scanned"].([]any); ok {
		for _, x := range sc {
			if f, ok := x.(string); ok {
				files = append(files, f)
			}
		}
	}
	if ini, ok := info["ini"].(map[string]any); ok {
		for _, k := range cliForced {
			re := regexp.MustCompile(`(?m)^\s*` + regexp.QuoteMeta(k) + `\s*=\s*("?)([^";\r\n]*)("?)`)
			val, found := "", false
			for _, f := range files {
				b, err := os.ReadFile(f)
				if err != nil {
					continue
				}
				if ms := re.FindAllStringSubmatch(string(b), -1); len(ms) > 0 {
					val, found = strings.TrimSpace(ms[len(ms)-1][2]), true
				}
			}
			if e, ok := ini[k].(map[string]any); ok && found {
				e["local"], e["global"] = val, val
			}
		}
	}
	// bu sürümü kullanan hesapların havuz ezmeleri
	overrides := []poolOverride{}
	if states, err := allStates(); err == nil {
		for _, s := range states {
			if s.PHP != p.Version {
				continue
			}
			o := poolOverride{Account: s.Username, Domain: s.Domain, Values: map[string]string{}}
			if b, err := os.ReadFile(filepath.Join(fpmConfDir, s.Username, "php-fpm.conf")); err == nil {
				for _, l := range strings.Split(string(b), "\n") {
					if m := rePoolOverride.FindStringSubmatch(l); m != nil {
						o.Values[m[2]] = strings.TrimSpace(m[3])
					}
				}
			}
			overrides = append(overrides, o)
		}
	}
	sort.Slice(overrides, func(i, j int) bool { return overrides[i].Domain < overrides[j].Domain })
	info["accounts"] = overrides
	info["fpm_binary"] = phpFPMBinary(p.Version)
	return info, nil
}
