// Package ops NoneCore'un kabul ettiği işlemlerin BEYAZ LİSTESİDİR.
// Burada kayıtlı olmayan hiçbir işlem çalıştırılamaz.
package ops

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"sort"
	"strings"
)

// Error istemciye dönen yapılandırılmış hatadır.
type Error struct {
	Code    string `json:"code"`
	Message string `json:"message"`
	format  string
	args    []any
}

func (e *Error) Error() string { return e.Code + ": " + e.Message }

func Errf(code, format string, a ...any) *Error {
	return &Error{Code: code, Message: fmt.Sprintf(strings.ReplaceAll(format, "%w", "%v"), a...), format: format, args: a}
}

type Op struct {
	Name     string
	ReadOnly bool
	Run      func(ctx context.Context, params json.RawMessage) (any, *Error)
}

var registry = map[string]Op{}

func register(op Op) {
	if _, dup := registry[op.Name]; dup {
		panic("çift kayıt: " + op.Name)
	}
	registry[op.Name] = op
}

func Get(name string) (Op, bool) {
	op, ok := registry[name]
	return op, ok
}

func Names() []string {
	n := make([]string, 0, len(registry))
	for k := range registry {
		n = append(n, k)
	}
	sort.Strings(n)
	return n
}

// decodeParams parametreleri katı şekilde çözer: bilinmeyen alan = hata.
func decodeParams(raw json.RawMessage, dst any) *Error {
	if len(bytes.TrimSpace(raw)) == 0 || string(bytes.TrimSpace(raw)) == "null" {
		raw = []byte("{}")
	}
	dec := json.NewDecoder(bytes.NewReader(raw))
	dec.DisallowUnknownFields()
	if err := dec.Decode(dst); err != nil {
		return Errf("invalid_params", "%v", err)
	}
	return nil
}

// noParams parametre almayan işlemler için.
type noParams struct{}
