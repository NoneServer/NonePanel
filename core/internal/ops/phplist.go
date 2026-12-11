package ops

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
)

type PHPInstall struct {
	Version    string `json:"version"` // 8.4
	Source     string `json:"source"`  // remi | appstream
	Binary     string `json:"binary"`
	FPMService string `json:"fpm_service"`
	FPMState   string `json:"fpm_state"`
	Usable     bool   `json:"usable"` // v2 CPU'da Remi derlemeleri çalışmaz
}

type PHPList struct {
	Mode     string       `json:"mode"`
	CPULevel string       `json:"cpu_level"`
	Versions []PHPInstall `json:"versions"`
}

var reRemiDir = regexp.MustCompile(`^/opt/remi/php([5-9])([0-9])/root/usr/bin/php$`)

func init() {
	register(Op{Name: "php.list", ReadOnly: true, Run: phpList})
}

func phpList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	lvl := CPULevel()
	out := PHPList{Mode: phpMode(lvl), CPULevel: lvl, Versions: []PHPInstall{}}

	bins, _ := filepath.Glob("/opt/remi/php[0-9][0-9]/root/usr/bin/php")
	for _, b := range bins {
		m := reRemiDir.FindStringSubmatch(b)
		if m == nil {
			continue
		}
		svc := "php" + m[1] + m[2] + "-php-fpm"
		out.Versions = append(out.Versions, PHPInstall{
			Version:    m[1] + "." + m[2],
			Source:     "remi",
			Binary:     b,
			FPMService: svc,
			FPMState:   serviceState(ctx, svc),
			Usable:     out.Mode == "full",
		})
	}

	if _, err := os.Stat("/usr/bin/php"); err == nil {
		r, err := execx.Run(ctx, 5*time.Second, "/usr/bin/rpm", "-q", "--qf", "%{VERSION}", "php-cli")
		if err == nil && r.ExitCode == 0 {
			parts := strings.SplitN(strings.TrimSpace(r.Stdout), ".", 3)
			if len(parts) >= 2 {
				out.Versions = append(out.Versions, PHPInstall{
					Version: parts[0] + "." + parts[1], Source: "appstream", Binary: "/usr/bin/php",
					FPMService: "php-fpm", FPMState: serviceState(ctx, "php-fpm"), Usable: true,
				})
			}
		}
	}
	sort.Slice(out.Versions, func(i, j int) bool { return out.Versions[i].Version < out.Versions[j].Version })
	return out, nil
}

func serviceState(ctx context.Context, svc string) string {
	r, err := execx.Run(ctx, 5*time.Second, "/usr/bin/systemctl", "is-active", svc+".service")
	if s := strings.TrimSpace(r.Stdout); err == nil && s != "" {
		return s
	}
	return "unknown"
}
