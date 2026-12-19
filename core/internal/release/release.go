// Package release NonePanel sürüm bildirimi (manifest) ve imzası (karar #126).
//
// Yayın, geliştiricinin bilgisayarında çevrimdışı tutulan Ed25519 anahtarıyla imzalanır. Sunucular yalnızca
// NoneCore'a derlemede gömülen açık anahtarlardan biriyle imzalanmış bildirimi kabul eder; paket dosyasının
// SHA-256 özeti ve boyutu imzalı bildirimin içindedir. Böylece indirme adresi (alan adı, GitHub) ele geçirilse de
// sahte sürüm kurulamaz (karar #21).
//
// Biçimler:
//
//	açık anahtar satırı : np1:<anahtar kimliği, 16 hex>:<base64 açık anahtar>
//	imza dosyası        : np1 <anahtar kimliği> <base64 imza>\n
package release

import (
	"crypto/ed25519"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"regexp"
	"strconv"
	"strings"
)

// Manifest yayınlanan sürümün bildirimi (nonepanel.json)
type Manifest struct {
	Product    string            `json:"product"`               // "nonepanel"
	Version    string            `json:"version"`               // 0.2.0
	Date       string            `json:"date"`                  // RFC3339
	URL        string            `json:"url"`                   // paket adresi (sürüme özel, değişmez)
	File       string            `json:"file"`                  // paket dosya adı
	SHA256     string            `json:"sha256"`                // paket özeti
	Size       int64             `json:"size"`                  // bayt
	Security   bool              `json:"security"`              // güvenlik düzeltmesi içeriyor mu
	MinVersion string            `json:"min_version,omitempty"` // bundan eski kurulumlar önce ara sürüme geçmeli
	Notes      map[string]string `json:"notes,omitempty"`       // dil → sürüm notları (düz metin)
}

var (
	reKeyLine = regexp.MustCompile(`^np1:([0-9a-f]{16}):([A-Za-z0-9+/=]{43,44})$`)
	reSigLine = regexp.MustCompile(`^np1 ([0-9a-f]{16}) ([A-Za-z0-9+/=]{86,88})$`)
	reVersion = regexp.MustCompile(`^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?(\+[0-9A-Za-z.]+)?$`)
	reSHA     = regexp.MustCompile(`^[0-9a-f]{64}$`)
)

// KeyID açık anahtarın kısa kimliği (SHA-256'nın ilk 8 baytı)
func KeyID(pub ed25519.PublicKey) string {
	h := sha256.Sum256(pub)
	return hex.EncodeToString(h[:8])
}

// KeyLine açık anahtarı np1 satırı olarak yazar
func KeyLine(pub ed25519.PublicKey) string {
	return "np1:" + KeyID(pub) + ":" + base64.StdEncoding.EncodeToString(pub)
}

// ParseKeys virgül, boşluk ya da satırla ayrılmış np1 satırlarını okur; # ile başlayanlar yorumdur
func ParseKeys(s string) (map[string]ed25519.PublicKey, error) {
	out := map[string]ed25519.PublicKey{}
	var lines []string
	for _, l := range strings.FieldsFunc(s, func(r rune) bool { return r == '\n' || r == ',' }) {
		if i := strings.IndexByte(l, '#'); i >= 0 {
			l = l[:i]
		}
		lines = append(lines, strings.Fields(l)...)
	}
	for _, line := range lines {
		m := reKeyLine.FindStringSubmatch(line)
		if m == nil {
			return nil, fmt.Errorf("geçersiz anahtar satırı: %.40s", line)
		}
		b, err := base64.StdEncoding.DecodeString(m[2])
		if err != nil || len(b) != ed25519.PublicKeySize {
			return nil, fmt.Errorf("geçersiz anahtar: %s", m[1])
		}
		if KeyID(b) != m[1] {
			return nil, fmt.Errorf("anahtar kimliği tutmuyor: %s", m[1])
		}
		out[m[1]] = b
	}
	return out, nil
}

// Sign bildirimin baytlarını imzalar ve imza dosyasının içeriğini döndürür
func Sign(priv ed25519.PrivateKey, data []byte) string {
	pub := priv.Public().(ed25519.PublicKey)
	return "np1 " + KeyID(pub) + " " + base64.StdEncoding.EncodeToString(ed25519.Sign(priv, data)) + "\n"
}

// ErrSignature imza yok, bilinmeyen anahtar ya da tutmuyor
var ErrSignature = errors.New("imza doğrulanamadı")

// Verify imzayı güvenilen anahtarlarla doğrular, bildirimi ayrıştırıp alanlarını denetler
func Verify(data []byte, sig string, keys map[string]ed25519.PublicKey) (*Manifest, string, error) {
	m := reSigLine.FindStringSubmatch(strings.TrimSpace(sig))
	if m == nil {
		return nil, "", ErrSignature
	}
	pub, ok := keys[m[1]]
	if !ok {
		return nil, m[1], fmt.Errorf("%w: güvenilmeyen anahtar %s", ErrSignature, m[1])
	}
	s, err := base64.StdEncoding.DecodeString(m[2])
	if err != nil || len(s) != ed25519.SignatureSize || !ed25519.Verify(pub, data, s) {
		return nil, m[1], ErrSignature
	}
	var man Manifest
	dec := json.NewDecoder(strings.NewReader(string(data)))
	dec.DisallowUnknownFields()
	if err := dec.Decode(&man); err != nil {
		return nil, m[1], fmt.Errorf("bildirim okunamadı: %v", err)
	}
	if err := man.Check(); err != nil {
		return nil, m[1], err
	}
	return &man, m[1], nil
}

// Check alanların biçimini denetler
func (m *Manifest) Check() error {
	switch {
	case m.Product != "nonepanel":
		return errors.New("bildirim bu ürüne ait değil")
	case !reVersion.MatchString(m.Version):
		return errors.New("geçersiz sürüm")
	case m.MinVersion != "" && !reVersion.MatchString(m.MinVersion):
		return errors.New("geçersiz en düşük sürüm")
	case !strings.HasPrefix(m.URL, "https://") && !strings.HasPrefix(m.URL, "file:///"):
		return errors.New("paket adresi https olmalı")
	case !reSHA.MatchString(m.SHA256):
		return errors.New("geçersiz özet")
	case m.Size <= 0 || m.Size > 2<<30:
		return errors.New("geçersiz boyut")
	}
	return nil
}

// ValidVersion sürüm biçimi uygun mu
func ValidVersion(v string) bool { return reVersion.MatchString(v) }

// Compare a<b → -1, a==b → 0, a>b → 1 (SemVer; ön sürüm < kararlı; ek bilgi yalnızca eşitlikte, metin olarak)
func Compare(a, b string) int {
	ac, apre, abuild := splitVer(a)
	bc, bpre, bbuild := splitVer(b)
	for i := 0; i < 3; i++ {
		if ac[i] != bc[i] {
			if ac[i] < bc[i] {
				return -1
			}
			return 1
		}
	}
	if c := comparePre(apre, bpre); c != 0 {
		return c
	}
	return strings.Compare(abuild, bbuild)
}

func splitVer(v string) ([3]int, string, string) {
	var core [3]int
	build := ""
	if i := strings.IndexByte(v, '+'); i >= 0 {
		v, build = v[:i], v[i+1:]
	}
	pre := ""
	if i := strings.IndexByte(v, '-'); i >= 0 {
		v, pre = v[:i], v[i+1:]
	}
	for i, p := range strings.SplitN(v, ".", 3) {
		core[i], _ = strconv.Atoi(p)
	}
	return core, pre, build
}

func comparePre(a, b string) int {
	switch {
	case a == b:
		return 0
	case a == "":
		return 1
	case b == "":
		return -1
	}
	as, bs := strings.Split(a, "."), strings.Split(b, ".")
	for i := 0; i < len(as) && i < len(bs); i++ {
		an, aerr := strconv.Atoi(as[i])
		bn, berr := strconv.Atoi(bs[i])
		switch {
		case aerr == nil && berr == nil:
			if an != bn {
				if an < bn {
					return -1
				}
				return 1
			}
		case aerr == nil:
			return -1
		case berr == nil:
			return 1
		default:
			if c := strings.Compare(as[i], bs[i]); c != 0 {
				return c
			}
		}
	}
	switch {
	case len(as) < len(bs):
		return -1
	case len(as) > len(bs):
		return 1
	}
	return 0
}
