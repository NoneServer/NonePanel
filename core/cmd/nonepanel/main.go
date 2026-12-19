// nonepanel — NonePanel sunucu yönetim komutu (root).
//
//	nonepanel status            sunucu özeti
//	nonepanel php               PHP sürümleri
//	nonepanel preflight         kurulum uygunluk kontrolü
//	nonepanel audit [-n 20]     son audit kayıtları
//	nonepanel ops               NoneCore'un kabul ettiği işlemler
//	nonepanel update [...]      NonePanel'in kendi güncellemesi ve geri alma (panel açılmasa da SSH'tan)
//	nonepanel version           sürümler
//
// Her komut --json ile makine okunur çıktı verir.
package main

import (
	"bufio"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"os"
	"os/exec"
	"sort"
	"strings"

	"noneserver.com/nonecore/internal/client"
	"noneserver.com/nonecore/internal/ops"
)

const (
	preflightPath = "/usr/libexec/nonepanel/preflight.sh"
	auditPath     = "/var/log/nonepanel/audit.jsonl"
)

var (
	asJSON bool
	color  = isTTY()
)

func main() {
	args := os.Args[1:]
	// --json her yerde kabul edilsin
	var rest []string
	for _, a := range args {
		if a == "--json" || a == "-json" {
			asJSON, color = true, false
			continue
		}
		rest = append(rest, a)
	}
	if len(rest) == 0 {
		usage(0)
	}
	cmd, cargs := rest[0], rest[1:]
	var err error
	switch cmd {
	case "status":
		err = cmdStatus()
	case "php":
		err = cmdPHP()
	case "preflight":
		err = cmdPreflight()
	case "audit":
		err = cmdAudit(cargs)
	case "ops":
		err = cmdOps()
	case "update":
		err = cmdUpdate(cargs)
	case "version", "-v", "--version":
		err = cmdVersion()
	case "repair", "uninstall":
		err = fmt.Errorf("%q henüz hazır değil (Faz 7)", cmd)
	case "help", "-h", "--help":
		usage(0)
	default:
		fmt.Fprintf(os.Stderr, "bilinmeyen komut: %s\n\n", cmd)
		usage(2)
	}
	if err != nil {
		fmt.Fprintln(os.Stderr, paint(red, "hata: ")+err.Error())
		if errors.Is(err, client.ErrNotRunning) {
			os.Exit(3)
		}
		os.Exit(1)
	}
}

func usage(code int) {
	fmt.Print(`NonePanel ` + ops.Version + `

Kullanım: nonepanel <komut> [--json]

  status       Sunucu özeti (CPU, RAM, disk, servisler)
  php          Kurulu PHP sürümleri
  preflight    Kurulum uygunluk kontrolü
  audit [-n N] Son N audit kaydı (varsayılan 20)
  ops          NoneCore'un kabul ettiği işlemler
  update       NonePanel güncellemesi: update (durum) | update check | update apply | update rollback <nokta>
  version      Sürüm bilgisi
`)
	os.Exit(code)
}

func nc() *client.Client { return client.New("") }

// ---------------------------------------------------------------- status

func cmdStatus() error {
	var s ops.SystemInfo
	if err := nc().Call("system.info", nil, &s); err != nil {
		return err
	}
	if asJSON {
		return printJSON(s)
	}
	fmt.Printf("%s\n\n", paint(bold, "NonePanel — "+s.Hostname))
	row("İşletim sistemi", s.OS)
	row("Kernel", s.Kernel)
	row("CPU seviyesi", fmt.Sprintf("x86-64-%s  (PHP modu: %s)", s.CPULevel, phpModeText(s.PHPMode)))
	row("CPU çekirdek", fmt.Sprint(s.Resources.CPUCores))
	ram := fmt.Sprintf("%d MB", s.Resources.RAMMB)
	if s.Resources.RAMMB < 2048 {
		ram = paint(yellow, ram+"  ⚠ düşük")
	}
	row("RAM", ram)
	row("Disk boş", fmt.Sprintf("/ %d GB   /home %d GB", s.Resources.DiskRootFreeGB, s.Resources.DiskHomeFreeGB))
	row("Çalışma süresi", humanDuration(s.UptimeSeconds))
	row("NoneCore", s.NonecoreVersion)

	fmt.Printf("\n%s\n", paint(bold, "Servisler"))
	names := make([]string, 0, len(s.Services))
	for n := range s.Services {
		names = append(names, n)
	}
	sort.Strings(names)
	for _, n := range names {
		fmt.Printf("  %-12s %s\n", n, stateText(s.Services[n]))
	}
	return nil
}

// ---------------------------------------------------------------- php

func cmdPHP() error {
	var l ops.PHPList
	if err := nc().Call("php.list", nil, &l); err != nil {
		return err
	}
	if asJSON {
		return printJSON(l)
	}
	fmt.Printf("PHP modu: %s  (CPU x86-64-%s)\n\n", phpModeText(l.Mode), l.CPULevel)
	if len(l.Versions) == 0 {
		fmt.Println("  Kurulu PHP yok.")
		return nil
	}
	fmt.Printf("  %-8s %-10s %-22s %s\n", "SÜRÜM", "KAYNAK", "FPM SERVİSİ", "DURUM")
	for _, v := range l.Versions {
		st := stateText(v.FPMState)
		if !v.Usable {
			st = paint(red, "kullanılamaz (CPU v3 gerekli)")
		}
		fmt.Printf("  %-8s %-10s %-22s %s\n", v.Version, v.Source, v.FPMService, st)
	}
	return nil
}

// ---------------------------------------------------------------- preflight

func cmdPreflight() error {
	if _, err := os.Stat(preflightPath); err != nil {
		return fmt.Errorf("preflight betiği bulunamadı: %s", preflightPath)
	}
	c := exec.Command("/usr/bin/bash", preflightPath)
	c.Stdout, c.Stderr = os.Stdout, os.Stderr
	if err := c.Run(); err != nil {
		var ee *exec.ExitError
		if errors.As(err, &ee) {
			os.Exit(ee.ExitCode())
		}
		return err
	}
	return nil
}

// ---------------------------------------------------------------- audit

type auditLine struct {
	At        string          `json:"at"`
	Op        string          `json:"op"`
	Transport string          `json:"transport"`
	Peer      string          `json:"peer"`
	Result    string          `json:"result"`
	ErrorCode string          `json:"error_code"`
	Params    json.RawMessage `json:"params"`
	Duration  int64           `json:"duration_ms"`
}

func cmdAudit(args []string) error {
	fs := flag.NewFlagSet("audit", flag.ContinueOnError)
	n := fs.Int("n", 20, "kayıt sayısı")
	if err := fs.Parse(args); err != nil {
		return err
	}
	if *n < 1 || *n > 10000 {
		return fmt.Errorf("-n 1 ile 10000 arasında olmalı")
	}
	f, err := os.Open(auditPath)
	if err != nil {
		return err
	}
	defer f.Close()
	ring := make([]string, 0, *n)
	sc := bufio.NewScanner(f)
	sc.Buffer(make([]byte, 256*1024), 1024*1024)
	for sc.Scan() {
		if len(ring) == *n {
			ring = ring[1:]
		}
		ring = append(ring, sc.Text())
	}
	if asJSON {
		fmt.Println("[" + strings.Join(ring, ",") + "]")
		return nil
	}
	fmt.Printf("  %-19s %-12s %-7s %-8s %-9s %s\n", "ZAMAN (UTC)", "İŞLEM", "KANAL", "KİM", "SONUÇ", "DETAY")
	for _, l := range ring {
		var a auditLine
		if json.Unmarshal([]byte(l), &a) != nil {
			continue
		}
		t := a.At
		if len(t) >= 19 {
			t = strings.Replace(t[:19], "T", " ", 1)
		}
		res := a.Result
		switch a.Result {
		case "success":
			res = paint(green, "başarılı ")
		case "failure":
			res = paint(red, "hata     ")
		case "rejected":
			res = paint(yellow, "reddedildi")
		case "replay":
			res = paint(dim, "tekrar   ")
		}
		detail := a.ErrorCode
		if detail == "" && len(a.Params) > 2 {
			detail = string(a.Params)
		}
		if len(detail) > 50 {
			detail = detail[:47] + "..."
		}
		op := a.Op
		if op == "" {
			op = "—"
		}
		fmt.Printf("  %-19s %-12s %-7s %-8s %s %s\n", t, trunc(op, 12), a.Transport, trunc(a.Peer, 8), res, detail)
	}
	return nil
}

// ---------------------------------------------------------------- ops / version

func cmdOps() error {
	_, list, err := nc().Health()
	if err != nil {
		return err
	}
	if asJSON {
		return printJSON(list)
	}
	fmt.Println("NoneCore'un kabul ettiği işlemler (beyaz liste):")
	for _, o := range list {
		fmt.Println("  •", o)
	}
	return nil
}

func cmdVersion() error {
	coreV, _, err := nc().Health()
	if err != nil {
		coreV = "erişilemiyor (" + err.Error() + ")"
	}
	if asJSON {
		return printJSON(map[string]string{"nonepanel": ops.Version, "nonecore": coreV})
	}
	fmt.Printf("nonepanel  %s\nnonecore   %s\n", ops.Version, coreV)
	return nil
}

// ---------------------------------------------------------------- yardımcılar

const (
	reset  = "\033[0m"
	bold   = "\033[1m"
	dim    = "\033[2m"
	red    = "\033[31m"
	green  = "\033[32m"
	yellow = "\033[33m"
)

func paint(c, s string) string {
	if !color {
		return s
	}
	return c + s + reset
}

func row(k, v string) { fmt.Printf("  %-16s %s\n", k, v) }

func stateText(s string) string {
	switch s {
	case "active":
		return paint(green, "● çalışıyor")
	case "inactive":
		return paint(dim, "○ kapalı")
	case "failed":
		return paint(red, "✖ hata")
	default:
		return paint(yellow, "? "+s)
	}
}

func phpModeText(m string) string {
	if m == "full" {
		return paint(green, "tam (çoklu sürüm)")
	}
	return paint(yellow, "sınırlı (yalnızca AppStream)")
}

func humanDuration(sec int64) string {
	d, h, m := sec/86400, (sec%86400)/3600, (sec%3600)/60
	switch {
	case d > 0:
		return fmt.Sprintf("%d gün %d saat", d, h)
	case h > 0:
		return fmt.Sprintf("%d saat %d dk", h, m)
	default:
		return fmt.Sprintf("%d dk", m)
	}
}

func trunc(s string, n int) string {
	if r := []rune(s); len(r) > n {
		return string(r[:n-1]) + "…"
	}
	return s
}

func printJSON(v any) error {
	enc := json.NewEncoder(os.Stdout)
	enc.SetIndent("", "  ")
	return enc.Encode(v)
}

func isTTY() bool {
	fi, err := os.Stdout.Stat()
	return err == nil && fi.Mode()&os.ModeCharDevice != 0 && os.Getenv("NO_COLOR") == ""
}

// ---------------------------------------------------------------- update (karar #126)

func cmdUpdate(a []string) error {
	sub := "status"
	if len(a) > 0 {
		sub = a[0]
	}
	var st map[string]any
	switch sub {
	case "status", "check":
		op := "panel.update.status"
		if sub == "check" {
			op = "panel.update.check"
		}
		if err := nc().Call(op, nil, &st); err != nil {
			return err
		}
	case "apply":
		if err := nc().Call("panel.update.check", nil, &st); err != nil {
			return err
		}
		l, _ := st["latest"].(map[string]any)
		if st["available"] != true || l == nil {
			fmt.Println("NonePanel güncel.")
			return nil
		}
		var j map[string]any
		if err := nc().Call("panel.update.apply", map[string]any{"version": l["version"]}, &j); err != nil {
			return err
		}
		fmt.Printf("Güncelleme başladı (%v). İzlemek için: journalctl -fu %v\n", l["version"], j["unit"])
		return nil
	case "rollback":
		if len(a) != 2 {
			return errors.New("kullanım: nonepanel update rollback <nokta> (noktalar: nonepanel update)")
		}
		var j map[string]any
		if err := nc().Call("panel.update.rollback", map[string]any{"snapshot": a[1]}, &j); err != nil {
			return err
		}
		fmt.Printf("Geri dönülüyor. İzlemek için: journalctl -fu %v\n", j["unit"])
		return nil
	default:
		return fmt.Errorf("bilinmeyen alt komut: %s", sub)
	}
	if asJSON {
		return printJSON(st)
	}
	row("Kurulu sürüm", fmt.Sprint(st["current"]))
	if l, ok := st["latest"].(map[string]any); ok {
		v := fmt.Sprint(l["version"])
		if st["available"] == true {
			v = paint(yellow, v+"  ← kurulabilir: nonepanel update apply")
		}
		row("Son yayın", v)
	}
	if e, _ := st["error"].(string); e != "" {
		row("Denetim hatası", paint(red, e))
	}
	if j, ok := st["job"].(map[string]any); ok && j != nil {
		e, _ := j["error"].(string)
		row("Son iş", strings.TrimSpace(fmt.Sprintf("%v %v → %v: %v %s", j["kind"], j["from"], j["to"], j["status"], e)))
	}
	if sn, ok := st["snapshots"].([]any); ok && len(sn) > 0 {
		fmt.Println()
		fmt.Println(paint(bold, "Geri dönüş noktaları"))
		for _, x := range sn {
			m, _ := x.(map[string]any)
			fmt.Printf("  %v  sürüm %v  (%v öncesi, sonrasında %v değişiklik)\n", m["id"], m["version"], m["to"], m["changes"])
		}
	}
	return nil
}
