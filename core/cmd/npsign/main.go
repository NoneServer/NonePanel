// npsign: NonePanel yayın imzalama aracı (karar #126). Yalnızca geliştiricinin bilgisayarında çalışır;
// sunuculara kurulmaz. Özel anahtar depoya girmez, çevrimdışı saklanır.
//
//	npsign keygen <anahtar-dosyası>           yeni anahtar üretir (dosya 0600), açık anahtarı yazar
//	npsign pub <anahtar-dosyası>              açık anahtar satırı ve PEM'i
//	npsign manifest -key K -file PAKET -version V -url ADRES -out KLASÖR [-security] [-min V] [-notes-tr F] [-notes-en F]
//	npsign verify <nonepanel.json> <nonepanel.json.sig> <anahtarlar-dosyası>
package main

import (
	"crypto/ed25519"
	"crypto/rand"
	"crypto/sha256"
	"crypto/x509"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"encoding/pem"
	"errors"
	"flag"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/release"
)

const privPrefix = "np1-private:"

func main() {
	if len(os.Args) < 2 {
		usage()
	}
	var err error
	switch os.Args[1] {
	case "keygen":
		err = keygen(os.Args[2:])
	case "pub":
		err = pub(os.Args[2:])
	case "manifest":
		err = manifest(os.Args[2:])
	case "verify":
		err = verify(os.Args[2:])
	default:
		usage()
	}
	if err != nil {
		fmt.Fprintln(os.Stderr, "HATA:", err)
		os.Exit(1)
	}
}

func usage() {
	fmt.Fprintln(os.Stderr, "kullanım: npsign keygen|pub|manifest|verify (ayrıntı: core/cmd/npsign/main.go)")
	os.Exit(2)
}

func keygen(a []string) error {
	if len(a) != 1 {
		usage()
	}
	if _, err := os.Stat(a[0]); err == nil {
		return errors.New("dosya zaten var; üzerine yazılmaz: " + a[0])
	}
	pk, sk, err := ed25519.GenerateKey(rand.Reader)
	if err != nil {
		return err
	}
	if err := os.MkdirAll(filepath.Dir(a[0]), 0o700); err != nil {
		return err
	}
	if err := os.WriteFile(a[0], []byte(privPrefix+base64.StdEncoding.EncodeToString(sk.Seed())+"\n"), 0o600); err != nil {
		return err
	}
	fmt.Println("Özel anahtar:", a[0], "(yedekle, kimseyle paylaşma, depoya koyma)")
	return printPub(pk)
}

func loadKey(path string) (ed25519.PrivateKey, error) {
	b, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	s := strings.TrimSpace(string(b))
	if !strings.HasPrefix(s, privPrefix) {
		return nil, errors.New("anahtar dosyası tanınmadı")
	}
	seed, err := base64.StdEncoding.DecodeString(strings.TrimPrefix(s, privPrefix))
	if err != nil || len(seed) != ed25519.SeedSize {
		return nil, errors.New("anahtar dosyası bozuk")
	}
	return ed25519.NewKeyFromSeed(seed), nil
}

func pub(a []string) error {
	if len(a) != 1 {
		usage()
	}
	sk, err := loadKey(a[0])
	if err != nil {
		return err
	}
	return printPub(sk.Public().(ed25519.PublicKey))
}

func printPub(pk ed25519.PublicKey) error {
	der, err := x509.MarshalPKIXPublicKey(pk)
	if err != nil {
		return err
	}
	fmt.Println("Açık anahtar satırı (packaging/release-keys.txt):")
	fmt.Println(release.KeyLine(pk))
	fmt.Println("PEM (installer/get.sh):")
	fmt.Print(string(pem.EncodeToMemory(&pem.Block{Type: "PUBLIC KEY", Bytes: der})))
	return nil
}

func manifest(a []string) error {
	fs := flag.NewFlagSet("manifest", flag.ExitOnError)
	key := fs.String("key", "", "özel anahtar dosyası")
	file := fs.String("file", "", "paket (tar.gz)")
	ver := fs.String("version", "", "sürüm")
	url := fs.String("url", "", "paketin indirileceği adres (sürüme özel)")
	out := fs.String("out", "", "çıktı klasörü")
	sec := fs.Bool("security", false, "güvenlik düzeltmesi içeriyor")
	minv := fs.String("min", "", "en düşük kaynak sürüm")
	ntr := fs.String("notes-tr", "", "Türkçe sürüm notları dosyası")
	nen := fs.String("notes-en", "", "İngilizce sürüm notları dosyası")
	_ = fs.Parse(a)
	if *key == "" || *file == "" || *ver == "" || *url == "" || *out == "" {
		fs.Usage()
		os.Exit(2)
	}
	sk, err := loadKey(*key)
	if err != nil {
		return err
	}
	f, err := os.Open(*file)
	if err != nil {
		return err
	}
	h := sha256.New()
	n, err := io.Copy(h, f)
	f.Close()
	if err != nil {
		return err
	}
	m := release.Manifest{Product: "nonepanel", Version: *ver, Date: time.Now().UTC().Format(time.RFC3339),
		URL: *url, File: filepath.Base(*file), SHA256: hex.EncodeToString(h.Sum(nil)), Size: n, Security: *sec, MinVersion: *minv}
	for lang, p := range map[string]string{"tr": *ntr, "en": *nen} {
		if p == "" {
			continue
		}
		b, err := os.ReadFile(p)
		if err != nil {
			return err
		}
		if m.Notes == nil {
			m.Notes = map[string]string{}
		}
		m.Notes[lang] = strings.TrimSpace(string(b))
	}
	if err := m.Check(); err != nil {
		return err
	}
	data, err := json.MarshalIndent(m, "", "  ")
	if err != nil {
		return err
	}
	data = append(data, '\n')
	if err := os.WriteFile(filepath.Join(*out, "nonepanel.json"), data, 0o644); err != nil {
		return err
	}
	if err := os.WriteFile(filepath.Join(*out, "nonepanel.json.sig"), []byte(release.Sign(sk, data)), 0o644); err != nil {
		return err
	}
	fmt.Printf("imzalandı: %s %s (anahtar %s)\n", m.Version, m.SHA256[:12], release.KeyID(sk.Public().(ed25519.PublicKey)))
	return nil
}

func verify(a []string) error {
	if len(a) != 3 {
		usage()
	}
	data, err := os.ReadFile(a[0])
	if err != nil {
		return err
	}
	sig, err := os.ReadFile(a[1])
	if err != nil {
		return err
	}
	kb, err := os.ReadFile(a[2])
	if err != nil {
		return err
	}
	keys, err := release.ParseKeys(string(kb))
	if err != nil {
		return err
	}
	m, kid, err := release.Verify(data, string(sig), keys)
	if err != nil {
		return err
	}
	fmt.Printf("geçerli: %s (anahtar %s)\n", m.Version, kid)
	return nil
}
