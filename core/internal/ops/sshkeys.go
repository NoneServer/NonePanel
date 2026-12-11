package ops

// Root SSH anahtarları (karar #77): /root/.ssh/authorized_keys panelden yönetilir; sunucuya girmek
// için PuTTY/terminal ile anahtar kopyalamaya gerek kalmaz. Panel ya hazır bir açık anahtarı ekler
// ya da sunucuda yeni bir Ed25519 anahtar çifti üretir: açık anahtar eklenir, özel anahtar
// (OpenSSH ve PuTTY .ppk biçiminde) YALNIZCA bir kez döner, sunucuda saklanmaz.

import (
	"bufio"
	"bytes"
	"context"
	"crypto/ed25519"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/binary"
	"encoding/hex"
	"encoding/json"
	"encoding/pem"
	"fmt"
	"os"
	"regexp"
	"strings"
	"time"

	"golang.org/x/crypto/ssh"
)

var (
	rootAuthKeys = "/root/.ssh/authorized_keys"
	reKeyComment = regexp.MustCompile(`^[\p{L}\p{N} @._+:()-]{0,64}$`)
)

type sshKeyInfo struct {
	Type        string `json:"type"`
	Bits        int    `json:"bits,omitempty"`
	Fingerprint string `json:"fingerprint"`
	Comment     string `json:"comment"`
	Options     bool   `json:"options"`
}

func init() {
	register(Op{Name: "ssh.keys.list", ReadOnly: true, Run: sshKeysList})
	register(Op{Name: "ssh.keys.add", Run: sshKeysAdd})
	register(Op{Name: "ssh.keys.generate", Run: sshKeysGenerate})
	register(Op{Name: "ssh.keys.remove", Run: sshKeysRemove})
}

type authLine struct {
	raw  string
	key  ssh.PublicKey
	info sshKeyInfo
}

func readAuthKeys() ([]authLine, error) {
	b, err := os.ReadFile(rootAuthKeys)
	if os.IsNotExist(err) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	var out []authLine
	sc := bufio.NewScanner(bytes.NewReader(b))
	sc.Buffer(make([]byte, 64*1024), 1<<20)
	for sc.Scan() {
		line := strings.TrimSpace(sc.Text())
		if line == "" || strings.HasPrefix(line, "#") {
			out = append(out, authLine{raw: sc.Text()})
			continue
		}
		pk, comment, opts, _, err := ssh.ParseAuthorizedKey([]byte(line))
		if err != nil {
			out = append(out, authLine{raw: sc.Text()}) // tanınmayan satır olduğu gibi korunur
			continue
		}
		out = append(out, authLine{raw: sc.Text(), key: pk, info: keyInfo(pk, comment, len(opts) > 0)})
	}
	return out, sc.Err()
}

func keyInfo(pk ssh.PublicKey, comment string, opts bool) sshKeyInfo {
	i := sshKeyInfo{Type: pk.Type(), Fingerprint: ssh.FingerprintSHA256(pk), Comment: comment, Options: opts}
	if ck, ok := pk.(ssh.CryptoPublicKey); ok {
		switch k := ck.CryptoPublicKey().(type) {
		case interface{ Size() int }:
			i.Bits = k.Size() * 8
		case ed25519.PublicKey:
			i.Bits = 256
		}
	}
	return i
}

func writeAuthKeys(lines []authLine) error {
	if err := os.MkdirAll("/root/.ssh", 0o700); err != nil {
		return err
	}
	_ = os.Chmod("/root/.ssh", 0o700)
	var b strings.Builder
	for _, l := range lines {
		b.WriteString(l.raw)
		b.WriteString("\n")
	}
	if err := writeFileAtomic(rootAuthKeys, []byte(b.String()), 0o600); err != nil {
		return err
	}
	return nil
}

func keyCount(lines []authLine) int {
	n := 0
	for _, l := range lines {
		if l.key != nil {
			n++
		}
	}
	return n
}

func sshKeysList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	lines, err := readAuthKeys()
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	keys := []sshKeyInfo{}
	for _, l := range lines {
		if l.key != nil {
			keys = append(keys, l.info)
		}
	}
	return map[string]any{"keys": keys}, nil
}

func cleanComment(c string) (string, *Error) {
	c = strings.TrimSpace(c)
	if !reKeyComment.MatchString(c) {
		return "", Errf("invalid_params", "açıklamada yalnızca harf, rakam, boşluk ve @ . _ + : ( ) - kullanılabilir (en fazla 64)")
	}
	return c, nil
}

// checkKeyStrength zayıf ya da desteklenmeyen anahtar türlerini reddeder
func checkKeyStrength(pk ssh.PublicKey) *Error {
	switch pk.Type() {
	case ssh.KeyAlgoED25519, ssh.KeyAlgoECDSA256, ssh.KeyAlgoECDSA384, ssh.KeyAlgoECDSA521,
		ssh.KeyAlgoSKED25519, ssh.KeyAlgoSKECDSA256:
		return nil
	case ssh.KeyAlgoRSA:
		if keyInfo(pk, "", false).Bits < 2048 {
			return Errf("weak_key", "RSA anahtarı en az 2048 bit olmalı")
		}
		return nil
	}
	return Errf("invalid_params", "desteklenmeyen anahtar türü: %s", pk.Type())
}

func sshKeysAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		PublicKey string `json:"public_key"`
		Comment   string `json:"comment"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	in := strings.TrimSpace(p.PublicKey)
	if strings.Contains(in, "PRIVATE KEY") || strings.HasPrefix(in, "PuTTY-User-Key-File") {
		return nil, Errf("invalid_params", "bu bir özel anahtar; yalnızca açık anahtarı (ssh-ed25519 AAAA… ya da ssh-rsa AAAA…) yapıştır")
	}
	if strings.ContainsAny(in, "\r\n") {
		in = convertSSH2PublicKey(in)
	}
	pk, comment, opts, rest, err := ssh.ParseAuthorizedKey([]byte(in))
	if err != nil || len(bytes.TrimSpace(rest)) > 0 {
		return nil, Errf("invalid_params", "açık anahtar okunamadı; tek satır olarak yapıştır (ssh-ed25519 AAAA… açıklama)")
	}
	if len(opts) > 0 {
		return nil, Errf("invalid_params", "anahtar seçenekleri (from=, command= …) panelden eklenemez")
	}
	if e := checkKeyStrength(pk); e != nil {
		return nil, e
	}
	if strings.TrimSpace(p.Comment) != "" {
		comment = p.Comment
	}
	c, e := cleanComment(comment)
	if e != nil {
		return nil, e
	}
	return addRootKey(rctx, pk, c)
}

func addRootKey(rctx context.Context, pk ssh.PublicKey, comment string) (sshKeyInfo, *Error) {
	ctx, cancel := detached(rctx)
	defer cancel()
	sshMu.Lock()
	defer sshMu.Unlock()
	lines, err := readAuthKeys()
	if err != nil {
		return sshKeyInfo{}, Errf("failed", "%v", err)
	}
	fp := ssh.FingerprintSHA256(pk)
	for _, l := range lines {
		if l.key != nil && l.info.Fingerprint == fp {
			return sshKeyInfo{}, Errf("exists", "bu anahtar zaten ekli")
		}
	}
	if keyCount(lines) >= 50 {
		return sshKeyInfo{}, Errf("limit", "en fazla 50 anahtar eklenebilir")
	}
	line := strings.TrimSpace(string(ssh.MarshalAuthorizedKey(pk)))
	if comment != "" {
		line += " " + comment
	}
	lines = append(lines, authLine{raw: line, key: pk})
	if err := writeAuthKeys(lines); err != nil {
		return sshKeyInfo{}, Errf("failed", "%v", err)
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-R", "/root/.ssh")
	return keyInfo(pk, comment, false), nil
}

func sshKeysRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Fingerprint string `json:"fingerprint"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	sshMu.Lock()
	defer sshMu.Unlock()
	lines, err := readAuthKeys()
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	keep := []authLine{}
	found := false
	for _, l := range lines {
		if l.key != nil && l.info.Fingerprint == p.Fingerprint {
			found = true
			continue
		}
		keep = append(keep, l)
	}
	if !found {
		return nil, Errf("not_found", "anahtar bulunamadı")
	}
	if keyCount(keep) == 0 {
		// son anahtar: parolayla root girişi kapalıysa root kilitlenir
		cur := sshCurrent(ctx)
		if st := loadSSHState(); st.Pending != nil {
			cur = st.Pending.Next
		}
		if cur.RootLogin == "prohibit-password" || (cur.RootLogin == "yes" && !cur.PasswordAuth) {
			return nil, Errf("lockout", "bu root'un son anahtarı ve root parolayla giremiyor; silinirse sunucuya root olarak girilemez")
		}
	}
	if err := writeAuthKeys(keep); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"removed": p.Fingerprint}, nil
}

func sshKeysGenerate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Comment string `json:"comment"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c, e := cleanComment(p.Comment)
	if e != nil {
		return nil, e
	}
	if c == "" {
		c = "nonepanel-" + time.Now().Format("20060102")
	}
	pub, priv, err := ed25519.GenerateKey(rand.Reader)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	spk, err := ssh.NewPublicKey(pub)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	blk, err := ssh.MarshalPrivateKey(priv, c)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	info, e := addRootKey(rctx, spk, c)
	if e != nil {
		return nil, e
	}
	return map[string]any{"key": info, "openssh": string(pem.EncodeToMemory(blk)), "ppk": ppkEd25519(pub, priv, c),
		"public": strings.TrimSpace(string(ssh.MarshalAuthorizedKey(spk))) + " " + c}, nil
}

// ------------------------------------------------------------------ PuTTY .ppk (sürüm 3, şifresiz)

func sshString(b []byte) []byte {
	out := make([]byte, 4+len(b))
	binary.BigEndian.PutUint32(out, uint32(len(b)))
	copy(out[4:], b)
	return out
}

func b64Lines(b []byte) (int, string) {
	s := base64.StdEncoding.EncodeToString(b)
	var lines []string
	for len(s) > 64 {
		lines = append(lines, s[:64])
		s = s[64:]
	}
	lines = append(lines, s)
	return len(lines), strings.Join(lines, "\n")
}

// ppkEd25519 PuTTY 0.75+ biçimi. Özel blob: gizli skaler küçük-endian, işaretsiz
// (PuTTY eddsa_private_blob), yani tohumun baştaki anlamlı baytları.
func ppkEd25519(pub ed25519.PublicKey, priv ed25519.PrivateKey, comment string) string {
	const alg = "ssh-ed25519"
	pubBlob := append(sshString([]byte(alg)), sshString(pub)...)
	seed := priv.Seed()
	n := len(seed)
	for n > 0 && seed[n-1] == 0 {
		n--
	}
	privBlob := sshString(seed[:n])
	var macData []byte
	for _, part := range [][]byte{[]byte(alg), []byte("none"), []byte(comment), pubBlob, privBlob} {
		macData = append(macData, sshString(part)...)
	}
	m := hmac.New(sha256.New, []byte{})
	m.Write(macData)
	pn, pl := b64Lines(pubBlob)
	rn, rl := b64Lines(privBlob)
	return fmt.Sprintf("PuTTY-User-Key-File-3: %s\nEncryption: none\nComment: %s\nPublic-Lines: %d\n%s\nPrivate-Lines: %d\n%s\nPrivate-MAC: %s\n",
		alg, comment, pn, pl, rn, rl, hex.EncodeToString(m.Sum(nil)))
}

// convertSSH2PublicKey PuTTYgen'in "SSH2 PUBLIC KEY" (RFC 4716) biçimini tek satıra çevirir
func convertSSH2PublicKey(s string) string {
	if !strings.Contains(s, "BEGIN SSH2 PUBLIC KEY") {
		return strings.Join(strings.Fields(s), " ")
	}
	var body []string
	comment := ""
	cont := false
	for _, l := range strings.Split(strings.ReplaceAll(s, "\r", ""), "\n") {
		l = strings.TrimSpace(l)
		switch {
		case l == "" || strings.HasPrefix(l, "----"):
		case cont:
			cont = strings.HasSuffix(l, "\\")
		case strings.Contains(l, ":"):
			k, v, _ := strings.Cut(l, ":")
			if strings.EqualFold(strings.TrimSpace(k), "Comment") {
				comment = strings.Trim(strings.TrimSpace(v), `"`)
			}
			cont = strings.HasSuffix(l, "\\")
		default:
			body = append(body, l)
		}
	}
	blob, err := base64.StdEncoding.DecodeString(strings.Join(body, ""))
	if err != nil || len(blob) < 4 {
		return s
	}
	ln := binary.BigEndian.Uint32(blob[:4])
	if int(ln)+4 > len(blob) {
		return s
	}
	return string(blob[4:4+ln]) + " " + base64.StdEncoding.EncodeToString(blob) + " " + comment
}
