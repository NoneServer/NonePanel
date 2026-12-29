// NoneCore — NonePanel sunucu agent'ı.
//
//	nonecore serve [-config /etc/nonepanel/nonecore.json]
//	nonecore call <op> ['<params-json>'] [-socket /run/nonecore/nonecore.sock]
//	nonecore version
package main

import (
	"bytes"
	"context"
	"encoding/json"
	"flag"
	"fmt"
	"log"
	"os"
	"os/signal"
	"syscall"

	"noneserver.com/nonecore/internal/audit"
	"noneserver.com/nonecore/internal/client"
	"noneserver.com/nonecore/internal/config"
	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/ops"
	"noneserver.com/nonecore/internal/ptyhost"
	"noneserver.com/nonecore/internal/scanner"
	"noneserver.com/nonecore/internal/server"
)

func main() {
	log.SetFlags(0)
	if len(os.Args) < 2 {
		usage()
	}
	switch os.Args[1] {
	case "serve":
		serve(os.Args[2:])
	case "call":
		call(os.Args[2:])
	case "fm":
		fm.Main() // dosya yöneticisi işçisi (karar #93): yalnızca hesap kullanıcısı olarak
	case "component-setup":
		os.Exit(ops.ComponentSetup(os.Args[2:])) // bileşen kurulumu (karar #98): systemd birimi içinde
	case "sendmail":
		os.Exit(ops.SendmailClient(os.Args[2:])) // PHP mail() (karar #144): hesap kullanıcısı olarak, PHP'nin sendmail_path'i
	case "cronrun":
		os.Exit(ops.CronRun(os.Args[2:])) // müşteri zamanlanmış görevi (karar #96): crond çalıştırır
	case "scanwork":
		scanner.Main() // tarama işçisi (karar #102): hesap kullanıcısı olarak, kafeste
	case "scan-run":
		os.Exit(ops.ScanRun(os.Args[2:])) // tarama işi (karar #102): systemd birimi içinde
	case "scan-cron":
		os.Exit(ops.ScanCron(os.Args[2:])) // zamanlanmış tarama (karar #102): crond çalıştırır
	case "selfupdate-run":
		os.Exit(ops.SelfUpdateRun(os.Args[2:])) // NonePanel güncellemesi / geri alma (karar #126): systemd birimi içinde
	case "migrate-run":
		os.Exit(ops.MigrateRun(os.Args[2:])) // eski sunucudan taşıma işi (karar #122): systemd birimi içinde
	case "waf-guard":
		os.Exit(ops.WafGuard(os.Args[2:])) // WAF koruyucusu (karar #103): nginx ExecStartPre
	case "pty":
		ptyhost.Main(os.Args[2:]) // web terminali kabuk tarafı (karar #94): kafesli birimin içinde
	case "version", "-v", "--version":
		fmt.Println("nonecore", ops.Version)
	default:
		usage()
	}
}

func usage() {
	fmt.Fprintln(os.Stderr, "kullanım:\n  nonecore serve [-config yol]\n  nonecore call <op> ['{json}'] [-socket yol]\n  nonecore version")
	os.Exit(2)
}

func serve(args []string) {
	fs := flag.NewFlagSet("serve", flag.ExitOnError)
	cfgPath := fs.String("config", "/etc/nonepanel/nonecore.json", "ayar dosyası")
	_ = fs.Parse(args)

	if os.Geteuid() != 0 {
		log.Fatal("nonecore root olarak çalışmalı")
	}
	cfg, err := config.Load(*cfgPath)
	if err != nil {
		log.Fatalf("ayar: %v", err)
	}
	ops.AuditPath = cfg.AuditLog
	al, err := audit.Open(cfg.AuditLog)
	if err != nil {
		log.Fatalf("audit log: %v", err)
	}
	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()
	log.Printf("nonecore %s başlıyor, işlemler: %v", ops.Version, ops.Names())
	ops.EnsurePages()        // sitelerin hata/askı/karşılama sayfaları (#117)
	ops.EnsurePathPerms()    // hesaplar diğer hesapların yapılandırmalarını ve panel dosyalarını listeleyemesin (#120)
	ops.EnsureWafLogrotate() // WAF günlüğü döndürülebilsin (0.1.4)
	if err := ops.SyncAccounts(ctx); err != nil {
		log.Printf("UYARI: hesap ağ kuralları yüklenemedi: %v", err)
	}
	ops.StartRenewer(ctx)
	ops.StartFTPSNI(ctx)        // FTPS alan adı sertifikası
	ops.StartWatchdog(ctx)      // Bekçi: çöken servisi toparlar
	go ops.EnsureOOMPolicy(ctx) // bellek tükenince önce hesap süreçleri seçilsin
	ops.StartAutoSSL(ctx)
	ops.StartIPGrace(ctx)
	ops.StartMetrics(ctx) // izleme geçmişi (#123)
	ops.StartMailPolicy(ctx)
	ops.StartSelfUpdateCheck(ctx)
	ops.StartStats(ctx)  // ziyaretçi istatistikleri (#128)
	ops.EnsureWebUp(ctx) // açılışta nginx başlayamadıysa bir kez dene (#120)
	ops.StartHousekeeping(ctx)
	ops.StartPmaCleaner(ctx)
	ops.StartFirewallJanitor(ctx)
	ops.StartAutoban(ctx)
	ops.StartGeo(ctx)
	ops.StartBackup(ctx)
	ops.StartCloudflare(ctx)
	ops.StartTerminal(ctx)
	if err := server.New(cfg, al).Run(ctx); err != nil {
		log.Fatal(err)
	}
	log.Print("nonecore durdu")
}

func call(args []string) {
	fs := flag.NewFlagSet("call", flag.ExitOnError)
	sock := fs.String("socket", client.DefaultSocket, "socket yolu")
	rid := fs.String("request-id", "", "request_id (boşsa üretilir)")
	// bayraklar op'tan önce veya sonra gelebilsin
	var pos []string
	for len(args) > 0 {
		_ = fs.Parse(args)
		if fs.NArg() == 0 {
			break
		}
		pos = append(pos, fs.Arg(0))
		args = fs.Args()[1:]
	}
	if len(pos) < 1 || len(pos) > 2 {
		usage()
	}
	params := "{}"
	if len(pos) == 2 {
		params = pos[1]
	}
	r, raw, err := client.New(*sock).Raw(pos[0], params, *rid)
	if err != nil {
		log.Fatalf("hata: %v", err)
	}
	var pretty bytes.Buffer
	if json.Indent(&pretty, raw, "", "  ") == nil {
		fmt.Println(pretty.String())
	} else {
		fmt.Println(string(raw))
	}
	if !r.OK {
		os.Exit(1)
	}
}
