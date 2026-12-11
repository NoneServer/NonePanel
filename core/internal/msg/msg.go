// Package msg biçimini (format) saklayan hata türünü sağlar; NoneCore
// mesajları istemcinin diline sonradan çevrilebilsin diye (karar #68).
package msg

import (
	"fmt"
	"strings"
)

// Err fmt.Errorf gibidir; Format çeviri kataloğunda anahtar olarak kullanılır.
type Err struct {
	Format string
	Args   []any
}

func (e *Err) Error() string {
	return fmt.Sprintf(strings.ReplaceAll(e.Format, "%w", "%v"), e.Args...)
}

func (e *Err) Unwrap() error {
	for _, a := range e.Args {
		if err, ok := a.(error); ok {
			return err
		}
	}
	return nil
}

// Errorf biçimi saklanan bir hata üretir.
func Errorf(format string, a ...any) error {
	return &Err{Format: format, Args: a}
}
