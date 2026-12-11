// Package client NoneCore'a Unix socket üzerinden bağlanan ortak istemcidir.
// nonecore call ve nonepanel CLI tarafından kullanılır.
package client

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"os"
	"syscall"
	"time"
)

const DefaultSocket = "/run/nonecore/nonecore.sock"

type Client struct {
	http *http.Client
}

type OpError struct {
	Code    string `json:"code"`
	Message string `json:"message"`
}

func (e *OpError) Error() string { return e.Code + ": " + e.Message }

type Response struct {
	RequestID string          `json:"request_id"`
	OK        bool            `json:"ok"`
	Result    json.RawMessage `json:"result,omitempty"`
	Error     *OpError        `json:"error,omitempty"`
	Replay    bool            `json:"replay,omitempty"`
}

// ErrNotRunning NoneCore servisinin çalışmadığını belirtir.
var ErrNotRunning = errors.New("NoneCore çalışmıyor (systemctl status nonecore)")

// ErrNotRoot socket'e root dışında erişim denemesi.
var ErrNotRoot = errors.New("bu komut root yetkisi gerektirir")

func New(socket string) *Client {
	if socket == "" {
		socket = DefaultSocket
	}
	return &Client{http: &http.Client{
		Timeout: 6 * time.Minute,
		Transport: &http.Transport{DialContext: func(ctx context.Context, _, _ string) (net.Conn, error) {
			return (&net.Dialer{Timeout: 3 * time.Second}).DialContext(ctx, "unix", socket)
		}},
	}}
}

func mapDialErr(err error) error {
	switch {
	case errors.Is(err, os.ErrNotExist), errors.Is(err, syscall.ECONNREFUSED), errors.Is(err, syscall.ENOENT):
		return ErrNotRunning
	case errors.Is(err, os.ErrPermission), errors.Is(err, syscall.EACCES):
		return ErrNotRoot
	}
	return err
}

// Raw işlemi çalıştırır ve yanıtı olduğu gibi döndürür.
func (c *Client) Raw(op string, params any, requestID string) (*Response, []byte, error) {
	if requestID == "" {
		requestID = NewUUID()
	}
	p, err := toRaw(params)
	if err != nil {
		return nil, nil, err
	}
	body, _ := json.Marshal(map[string]any{"op": op, "request_id": requestID, "params": p})
	resp, err := c.http.Post("http://nonecore/v1/op", "application/json", bytes.NewReader(body))
	if err != nil {
		return nil, nil, mapDialErr(err)
	}
	defer resp.Body.Close()
	out, err := io.ReadAll(resp.Body)
	if err != nil {
		return nil, nil, err
	}
	var r Response
	if err := json.Unmarshal(out, &r); err != nil {
		return nil, out, fmt.Errorf("geçersiz yanıt (HTTP %d): %s", resp.StatusCode, out)
	}
	return &r, out, nil
}

// Call işlemi çalıştırır, başarılıysa sonucu dst'ye çözer.
func (c *Client) Call(op string, params any, dst any) error {
	r, _, err := c.Raw(op, params, "")
	if err != nil {
		return err
	}
	if !r.OK {
		if r.Error != nil {
			return r.Error
		}
		return errors.New("bilinmeyen hata")
	}
	if dst != nil {
		return json.Unmarshal(r.Result, dst)
	}
	return nil
}

// Health NoneCore sürümünü ve işlem listesini döndürür.
func (c *Client) Health() (version string, ops []string, err error) {
	resp, err := c.http.Get("http://nonecore/v1/health")
	if err != nil {
		return "", nil, mapDialErr(err)
	}
	defer resp.Body.Close()
	var h struct {
		Version string   `json:"version"`
		Ops     []string `json:"ops"`
	}
	if err := json.NewDecoder(resp.Body).Decode(&h); err != nil {
		return "", nil, err
	}
	return h.Version, h.Ops, nil
}

func toRaw(v any) (json.RawMessage, error) {
	switch t := v.(type) {
	case nil:
		return json.RawMessage("{}"), nil
	case json.RawMessage:
		return t, nil
	case string:
		if !json.Valid([]byte(t)) {
			return nil, fmt.Errorf("parametreler geçerli JSON değil")
		}
		return json.RawMessage(t), nil
	default:
		return json.Marshal(v)
	}
}

func NewUUID() string {
	var b [16]byte
	_, _ = rand.Read(b[:])
	b[6] = b[6]&0x0f | 0x40
	b[8] = b[8]&0x3f | 0x80
	return fmt.Sprintf("%x-%x-%x-%x-%x", b[0:4], b[4:6], b[6:8], b[8:10], b[10:16])
}
