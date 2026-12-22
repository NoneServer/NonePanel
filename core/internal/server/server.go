// Package server NoneCore'un iki girişini yönetir:
//   - Unix socket (yerel CLI, yalnızca root)
//   - mTLS TCP (panel, yalnızca bizim CA'mızın imzaladığı ve izinli CN'e sahip istemci)
package server

import (
	"context"
	"crypto/tls"
	"crypto/x509"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log"
	"net"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/audit"
	"noneserver.com/nonecore/internal/config"
	"noneserver.com/nonecore/internal/ops"
)

const (
	maxBody    = 1 << 20 // php.ini metin düzenleyici: en fazla 512 KB içerik + JSON kaçışları
	opTimeout  = 5 * time.Minute
	replayTTL  = 24 * time.Hour
	replayMax  = 10000
	transportS = "socket"
	transportT = "mtls"
)

var reRequestID = regexp.MustCompile(`^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$`)

type Request struct {
	Op        string          `json:"op"`
	RequestID string          `json:"request_id"`
	Params    json.RawMessage `json:"params"`
	Actor     string          `json:"actor,omitempty"` // panelin bildirdiği kullanıcı (e-posta · IP); bilgi amaçlı
	Lang      string          `json:"lang,omitempty"`  // "tr" (varsayılan) ya da "en": mesajların dili
}

type Response struct {
	RequestID string     `json:"request_id"`
	OK        bool       `json:"ok"`
	Result    any        `json:"result,omitempty"`
	Error     *ops.Error `json:"error,omitempty"`
	Replay    bool       `json:"replay,omitempty"`
}

type Server struct {
	cfg   config.Config
	audit *audit.Logger

	mu     sync.Mutex
	replay map[string]replayEntry
}

type replayEntry struct {
	at   time.Time
	op   string
	resp Response
}

type ctxKey int

const (
	keyTransport ctxKey = iota
	keyPeer
)

func New(cfg config.Config, a *audit.Logger) *Server {
	return &Server{cfg: cfg, audit: a, replay: map[string]replayEntry{}}
}

func (s *Server) routes() http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /v1/health", func(w http.ResponseWriter, r *http.Request) {
		writeJSON(w, http.StatusOK, map[string]any{"status": "ok", "version": ops.Version, "ops": ops.Names()})
	})
	mux.HandleFunc("POST /v1/op", s.handleOp)
	return mux
}

func (s *Server) handleOp(w http.ResponseWriter, r *http.Request) {
	start := time.Now()
	transport, _ := r.Context().Value(keyTransport).(string)
	peer, _ := r.Context().Value(keyPeer).(string)
	if transport == transportT && r.TLS != nil && len(r.TLS.PeerCertificates) > 0 {
		peer = "cn=" + r.TLS.PeerCertificates[0].Subject.CommonName
	}

	entry := audit.Entry{At: start.UTC(), Transport: transport, Peer: peer}
	lang := "tr"
	quiet := false // başarılı salt-okunur işlemler (panelin periyodik okumaları) audit'i doldurmasın
	finish := func(status int, resp Response, result string) {
		entry.Result = result
		resp.Error = resp.Error.Localized(lang)
		if resp.Error != nil {
			entry.ErrorCode = resp.Error.Code
		}
		entry.DurationMs = time.Since(start).Milliseconds()
		if !(quiet && result == "success") {
			s.audit.Write(entry)
		}
		writeJSON(w, status, resp)
	}

	body, err := io.ReadAll(http.MaxBytesReader(w, r.Body, maxBody))
	if err != nil {
		finish(http.StatusRequestEntityTooLarge, Response{Error: ops.Errf("too_large", "istek gövdesi %d baytı aşıyor", maxBody)}, "rejected")
		return
	}
	var req Request
	dec := json.NewDecoder(bytesReader(body))
	dec.DisallowUnknownFields()
	if err := dec.Decode(&req); err != nil {
		finish(http.StatusBadRequest, Response{Error: ops.Errf("bad_request", "%v", err)}, "rejected")
		return
	}
	entry.Op, entry.RequestID, entry.Params = req.Op, req.RequestID, req.Params
	entry.Actor = cleanActor(req.Actor)
	lang = req.Lang

	if !reRequestID.MatchString(req.RequestID) {
		finish(http.StatusBadRequest, Response{Error: ops.Errf("bad_request", "request_id küçük harfli UUID olmalı")}, "rejected")
		return
	}
	op, ok := ops.Get(req.Op)
	if !ok {
		finish(http.StatusBadRequest, Response{RequestID: req.RequestID, Error: ops.Errf("unknown_op", "işlem beyaz listede değil: %q", req.Op)}, "rejected")
		return
	}

	// İdempotency: aynı request_id tekrar gelirse işlem yeniden çalışmaz.
	if prev, ok := s.lookupReplay(req.RequestID); ok {
		if prev.op != req.Op {
			finish(http.StatusConflict, Response{RequestID: req.RequestID, Error: ops.Errf("request_id_reused", "bu request_id başka bir işlem için kullanıldı")}, "rejected")
			return
		}
		resp := prev.resp
		resp.Replay = true
		finish(http.StatusOK, resp, "replay")
		return
	}

	quiet = op.ReadOnly
	ctx, cancel := context.WithTimeout(r.Context(), opTimeout)
	defer cancel()
	result, opErr := runSafe(ops.WithLang(ctx, req.Lang), op, req.Params)

	if opErr == nil {
		ops.AfterSuccess(req.Op, req.Params)
	}
	resp := Response{RequestID: req.RequestID, OK: opErr == nil, Result: result, Error: opErr}
	if !op.ReadOnly {
		s.storeReplay(req.RequestID, req.Op, resp)
	}
	status, res := http.StatusOK, "success"
	if opErr != nil {
		status, res = http.StatusUnprocessableEntity, "failure"
	}
	finish(status, resp, res)
}

// runSafe bir işlemdeki panic'in tüm servisi düşürmesini engeller.
func runSafe(ctx context.Context, op ops.Op, params json.RawMessage) (res any, e *ops.Error) {
	defer func() {
		if p := recover(); p != nil {
			log.Printf("PANIC op=%s: %v", op.Name, p)
			res, e = nil, ops.Errf("internal", "beklenmeyen hata")
		}
	}()
	return op.Run(ctx, params)
}

func (s *Server) lookupReplay(id string) (replayEntry, bool) {
	s.mu.Lock()
	defer s.mu.Unlock()
	e, ok := s.replay[id]
	if ok && time.Since(e.at) > replayTTL {
		delete(s.replay, id)
		return e, false
	}
	return e, ok
}

func (s *Server) storeReplay(id, op string, resp Response) {
	s.mu.Lock()
	defer s.mu.Unlock()
	if len(s.replay) >= replayMax {
		for k, v := range s.replay {
			if time.Since(v.at) > replayTTL {
				delete(s.replay, k)
			}
		}
	}
	s.replay[id] = replayEntry{at: time.Now(), op: op, resp: resp}
}

// ---------------------------------------------------------------- dinleyiciler

func (s *Server) Run(ctx context.Context) error {
	errc := make(chan error, 2)
	var servers []*http.Server

	ul, err := listenUnix(s.cfg.SocketPath)
	if err != nil {
		return err
	}
	us := s.newHTTP(transportS)
	us.ConnContext = func(c context.Context, conn net.Conn) context.Context {
		uid, err := peerUID(conn)
		if err != nil {
			return context.WithValue(c, keyPeer, "uid=?")
		}
		return context.WithValue(c, keyPeer, "uid="+strconv.Itoa(uid))
	}
	inner := us.Handler
	us.Handler = http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if p, _ := r.Context().Value(keyPeer).(string); p != "uid=0" {
			writeJSON(w, http.StatusForbidden, Response{Error: ops.Errf("forbidden", "yalnızca root")})
			return
		}
		inner.ServeHTTP(w, r)
	})
	servers = append(servers, us)
	go func() { errc <- us.Serve(ul) }()
	log.Printf("socket dinleniyor: %s", s.cfg.SocketPath)

	if s.cfg.ListenAddr != "" {
		tcfg, err := s.tlsConfig()
		if err != nil {
			return err
		}
		tl, err := tls.Listen("tcp", s.cfg.ListenAddr, tcfg)
		if err != nil {
			return err
		}
		ts := s.newHTTP(transportT)
		servers = append(servers, ts)
		go func() { errc <- ts.Serve(tl) }()
		log.Printf("mTLS dinleniyor: %s", s.cfg.ListenAddr)
	}

	select {
	case <-ctx.Done():
	case err := <-errc:
		if !errors.Is(err, http.ErrServerClosed) {
			log.Printf("dinleyici hatası: %v", err)
		}
	}
	shCtx, cancel := context.WithTimeout(context.Background(), 30*time.Second)
	defer cancel()
	for _, hs := range servers {
		_ = hs.Shutdown(shCtx)
	}
	_ = os.Remove(s.cfg.SocketPath)
	return nil
}

func (s *Server) newHTTP(transport string) *http.Server {
	h := s.routes()
	return &http.Server{
		Handler: http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			h.ServeHTTP(w, r.WithContext(context.WithValue(r.Context(), keyTransport, transport)))
		}),
		ReadHeaderTimeout: 10 * time.Second,
		ReadTimeout:       30 * time.Second,
		WriteTimeout:      opTimeout + 30*time.Second,
		IdleTimeout:       120 * time.Second,
		MaxHeaderBytes:    16 << 10,
		ErrorLog:          log.Default(),
	}
}

// AllowedClientCN mTLS'te kabul edilen istemci sertifikası Common Name'i.
const AllowedClientCN = "nonepanel-panel"

func (s *Server) tlsConfig() (*tls.Config, error) {
	cert, err := tls.LoadX509KeyPair(s.cfg.TLSCert, s.cfg.TLSKey)
	if err != nil {
		return nil, fmt.Errorf("sunucu sertifikası: %w", err)
	}
	caPEM, err := os.ReadFile(s.cfg.ClientCA)
	if err != nil {
		return nil, fmt.Errorf("istemci CA: %w", err)
	}
	pool := x509.NewCertPool()
	if !pool.AppendCertsFromPEM(caPEM) {
		return nil, fmt.Errorf("istemci CA okunamadı: %s", s.cfg.ClientCA)
	}
	return &tls.Config{
		MinVersion:   tls.VersionTLS13,
		Certificates: []tls.Certificate{cert},
		ClientAuth:   tls.RequireAndVerifyClientCert,
		ClientCAs:    pool,
		VerifyPeerCertificate: func(_ [][]byte, chains [][]*x509.Certificate) error {
			if len(chains) == 0 || len(chains[0]) == 0 {
				return errors.New("istemci sertifikası yok")
			}
			if cn := chains[0][0].Subject.CommonName; cn != AllowedClientCN {
				return fmt.Errorf("izinsiz istemci CN: %q", cn)
			}
			return nil
		},
	}, nil
}

func listenUnix(path string) (net.Listener, error) {
	if err := os.MkdirAll(filepath.Dir(path), 0o700); err != nil {
		return nil, err
	}
	if fi, err := os.Lstat(path); err == nil {
		if fi.Mode()&os.ModeSocket == 0 {
			return nil, fmt.Errorf("%s socket değil, silinmeyecek", path)
		}
		_ = os.Remove(path)
	}
	old := syscall.Umask(0o177)
	l, err := net.Listen("unix", path)
	syscall.Umask(old)
	if err != nil {
		return nil, err
	}
	if err := os.Chmod(path, 0o600); err != nil {
		l.Close()
		return nil, err
	}
	return l, nil
}

func peerUID(c net.Conn) (int, error) {
	uc, ok := c.(*net.UnixConn)
	if !ok {
		return -1, errors.New("unix bağlantısı değil")
	}
	raw, err := uc.SyscallConn()
	if err != nil {
		return -1, err
	}
	var cred *syscall.Ucred
	var cerr error
	if err := raw.Control(func(fd uintptr) {
		cred, cerr = syscall.GetsockoptUcred(int(fd), syscall.SOL_SOCKET, syscall.SO_PEERCRED)
	}); err != nil {
		return -1, err
	}
	if cerr != nil {
		return -1, cerr
	}
	return int(cred.Uid), nil
}

func writeJSON(w http.ResponseWriter, status int, v any) {
	w.Header().Set("Content-Type", "application/json")
	w.Header().Set("Cache-Control", "no-store")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(v)
}

// cleanActor yazdırılabilir, tek satır, en fazla 160 karakter
func cleanActor(a string) string {
	var b strings.Builder
	for _, r := range a {
		if r >= 0x20 && r != 0x7f && b.Len() < 160 {
			b.WriteRune(r)
		}
	}
	return b.String()
}
