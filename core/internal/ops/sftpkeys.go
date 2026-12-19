package ops

// Hesapların SFTP için SSH anahtarları (karar #130): ~/.ssh/authorized_keys hesap kullanıcısı olarak okunur ve
// yazılır (dosya işçisi). Her anahtarın başına "restrict" eklenir (yönlendirme, tünel, terminal kapalı; SFTP
// zaten kafesli ve internal-sftp'ye zorlanmış). En fazla 20 anahtar.

import (
	"context"
	"encoding/json"
	"strings"
	"time"

	"golang.org/x/crypto/ssh"

	"noneserver.com/nonecore/internal/fm"
)

const sftpKeysFile = ".ssh/authorized_keys"

type sftpKey struct {
	Type        string `json:"type"`
	Fingerprint string `json:"fingerprint"`
	Comment     string `json:"comment"`
	line        string
}

func init() {
	register(Op{Name: "sftp.keys.list", ReadOnly: true, Run: sftpKeysList})
	register(Op{Name: "sftp.keys.add", Run: sftpKeysAdd})
	register(Op{Name: "sftp.keys.remove", Run: sftpKeysRemove})
}

func sftpKeysRead(ctx context.Context, st AccountState) ([]sftpKey, *Error) {
	raw, e := runFM(ctx, st, fm.Request{Op: "read", Path: sftpKeysFile}, nil, nil, 20*time.Second)
	if e != nil {
		if e.Code == "not_found" {
			return []sftpKey{}, nil
		}
		return nil, e
	}
	var r struct {
		Content string `json:"content"`
	}
	_ = json.Unmarshal(raw, &r)
	out := []sftpKey{}
	for _, l := range strings.Split(r.Content, "\n") {
		l = strings.TrimSpace(l)
		if l == "" || strings.HasPrefix(l, "#") {
			continue
		}
		pk, comment, _, _, err := ssh.ParseAuthorizedKey([]byte(l))
		if err != nil {
			continue
		}
		out = append(out, sftpKey{Type: pk.Type(), Fingerprint: ssh.FingerprintSHA256(pk), Comment: comment, line: l})
	}
	return out, nil
}

func sftpKeysWrite(ctx context.Context, st AccountState, keys []sftpKey) *Error {
	var b strings.Builder
	b.WriteString("# NonePanel: SFTP anahtarları (panelden yönetilir)\n")
	for _, k := range keys {
		b.WriteString(k.line + "\n")
	}
	c := b.String()
	_, _ = runFM(ctx, st, fm.Request{Op: "mkdir", Path: ".ssh"}, nil, nil, 20*time.Second)
	if _, e := runFM(ctx, st, fm.Request{Op: "write", Path: sftpKeysFile, Content: &c}, nil, nil, 20*time.Second); e != nil {
		if _, e2 := runFM(ctx, st, fm.Request{Op: "write", Path: sftpKeysFile, Content: &c, New: true}, nil, nil, 20*time.Second); e2 != nil {
			return e2
		}
	}
	_, _ = runFM(ctx, st, fm.Request{Op: "chmod", Path: sftpKeysFile, Mode: "0600"}, nil, nil, 20*time.Second)
	return nil
}

func sftpKeysList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	st, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	keys, e := sftpKeysRead(ctx, st)
	if e != nil {
		return nil, e
	}
	return map[string]any{"keys": keys, "max": 20}, nil
}

func sftpKeysAdd(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Key      string `json:"key"`
		Name     string `json:"name"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	st, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	in := strings.TrimSpace(p.Key)
	if strings.ContainsAny(in, "\r\n") || len(in) > 16384 {
		return nil, Errf("invalid_params", "tek satırlık bir açık anahtar yapıştır (ör. ssh-ed25519 AAAA… ad)")
	}
	pk, comment, opts, _, err := ssh.ParseAuthorizedKey([]byte(in))
	if err != nil {
		return nil, Errf("invalid_params", "açık anahtar tanınmadı; .pub dosyasının içeriğini yapıştır (özel anahtarı asla paylaşma)")
	}
	if len(opts) > 0 {
		return nil, Errf("invalid_params", "anahtar seçenek içeremez (from=, command= …)")
	}
	switch pk.Type() {
	case ssh.KeyAlgoED25519, ssh.KeyAlgoECDSA256, ssh.KeyAlgoECDSA384, ssh.KeyAlgoECDSA521, ssh.KeyAlgoSKED25519, ssh.KeyAlgoSKECDSA256:
	case ssh.KeyAlgoRSA:
		if ck, ok := pk.(ssh.CryptoPublicKey); ok {
			if rk, ok := ck.CryptoPublicKey().(interface{ Size() int }); ok && rk.Size()*8 < 2048 {
				return nil, Errf("invalid_params", "RSA anahtarı en az 2048 bit olmalı")
			}
		}
	default:
		return nil, Errf("invalid_params", "desteklenmeyen anahtar türü: %s", pk.Type())
	}
	name := strings.TrimSpace(p.Name)
	if name == "" {
		name = comment
	}
	name = strings.Map(func(r rune) rune {
		if r < 32 || r == 127 {
			return -1
		}
		return r
	}, name)
	if len([]rune(name)) > 60 {
		name = string([]rune(name)[:60])
	}
	keys, e := sftpKeysRead(ctx, st)
	if e != nil {
		return nil, e
	}
	fp := ssh.FingerprintSHA256(pk)
	for _, k := range keys {
		if k.Fingerprint == fp {
			return nil, Errf("conflict", "bu anahtar zaten ekli")
		}
	}
	if len(keys) >= 20 {
		return nil, Errf("limit", "en fazla 20 anahtar eklenebilir")
	}
	line := "restrict " + strings.TrimSpace(string(ssh.MarshalAuthorizedKey(pk)))
	if name != "" {
		line += " " + name
	}
	keys = append(keys, sftpKey{Type: pk.Type(), Fingerprint: fp, Comment: name, line: line})
	if e := sftpKeysWrite(ctx, st, keys); e != nil {
		return nil, e
	}
	return map[string]any{"fingerprint": fp, "type": pk.Type(), "comment": name}, nil
}

func sftpKeysRemove(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username    string `json:"username"`
		Fingerprint string `json:"fingerprint"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	st, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	keys, e := sftpKeysRead(ctx, st)
	if e != nil {
		return nil, e
	}
	out := keys[:0]
	found := false
	for _, k := range keys {
		if k.Fingerprint == p.Fingerprint {
			found = true
			continue
		}
		out = append(out, k)
	}
	if !found {
		return nil, Errf("not_found", "anahtar bulunamadı")
	}
	if e := sftpKeysWrite(ctx, st, out); e != nil {
		return nil, e
	}
	return map[string]any{"removed": p.Fingerprint}, nil
}
