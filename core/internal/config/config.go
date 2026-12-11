// Package config NoneCore ayar dosyasını okur (/etc/nonepanel/nonecore.json).
package config

import (
	"bytes"
	"encoding/json"
	"fmt"
	"os"
)

type Config struct {
	SocketPath string `json:"socket_path"` // yerel CLI için Unix socket
	ListenAddr string `json:"listen_addr"` // panel için mTLS adresi, boşsa kapalı
	TLSCert    string `json:"tls_cert"`
	TLSKey     string `json:"tls_key"`
	ClientCA   string `json:"client_ca"` // yalnızca bu CA'nın imzaladığı istemciler kabul edilir
	AuditLog   string `json:"audit_log"`
}

func Default() Config {
	return Config{
		SocketPath: "/run/nonecore/nonecore.sock",
		TLSCert:    "/etc/nonepanel/pki/node.crt",
		TLSKey:     "/etc/nonepanel/pki/node.key",
		ClientCA:   "/etc/nonepanel/pki/ca.crt",
		AuditLog:   "/var/log/nonepanel/audit.jsonl",
	}
}

// Load dosya yoksa varsayılanları döndürür; varsa üzerine yazar.
func Load(path string) (Config, error) {
	c := Default()
	b, err := os.ReadFile(path)
	if os.IsNotExist(err) {
		return c, nil
	}
	if err != nil {
		return c, err
	}
	dec := json.NewDecoder(bytes.NewReader(b))
	dec.DisallowUnknownFields()
	if err := dec.Decode(&c); err != nil {
		return c, fmt.Errorf("%s: %w", path, err)
	}
	return c, nil
}
