package ops

// Kalıcı, sonradan çevrilebilen mesajlar (karar #86): arka plan işlerinin başlık ve günlük satırları,
// yedek manifestindeki uyarılar diske biçim + argüman olarak yazılır; okunurken isteğin dilinde
// (T ile) üretilir. Böylece İngilizce panelde Türkçe satır kalmaz.

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"strings"
)

type Msg struct {
	F string   `json:"f"`
	A []MsgArg `json:"a,omitempty"`
}

type MsgArg struct {
	S *string `json:"s,omitempty"`
	I *int64  `json:"i,omitempty"`
	M *Msg    `json:"m,omitempty"`
}

// newMsg mesajı saklanabilir biçimde oluşturur (hatalar ve *Error iç içe mesaj olarak saklanır)
func newMsg(format string, a ...any) Msg {
	m := Msg{F: format}
	for _, v := range a {
		m.A = append(m.A, toArg(v))
	}
	return m
}

func msgFromErr(err error) *Msg {
	if err == nil {
		return nil
	}
	a := toArg(err)
	if a.M != nil {
		return a.M
	}
	return &Msg{F: "%s", A: []MsgArg{a}}
}

func toArg(v any) MsgArg {
	str := func(s string) MsgArg { return MsgArg{S: &s} }
	switch x := v.(type) {
	case Msg:
		return MsgArg{M: &x}
	case *Msg:
		if x == nil {
			return str("")
		}
		return MsgArg{M: x}
	case int:
		n := int64(x)
		return MsgArg{I: &n}
	case int64:
		return MsgArg{I: &x}
	case uint64:
		n := int64(x)
		return MsgArg{I: &n}
	case string:
		return str(x)
	case *Error:
		if x.format != "" {
			m := newMsg(x.format, x.args...)
			return MsgArg{M: &m}
		}
		return str(x.Message)
	case error:
		var le *locErr
		if errors.As(x, &le) && le.Error() == x.Error() {
			m := newMsg(le.Format, le.Args...)
			return MsgArg{M: &m}
		}
		return str(x.Error())
	default:
		return str(fmt.Sprint(v))
	}
}

// String Türkçe metin (fmt %s için)
func (m Msg) String() string { return m.render("tr") }

// Text mesajı bağlamın dilinde üretir
func (m Msg) Text(ctx context.Context) string { return m.render(Lang(ctx)) }

func (m Msg) render(lang string) string {
	args := make([]any, len(m.A))
	for i, a := range m.A {
		switch {
		case a.M != nil:
			args[i] = a.M.render(lang)
		case a.I != nil:
			args[i] = *a.I
		case a.S != nil:
			args[i] = *a.S
		default:
			args[i] = ""
		}
	}
	return render(lang, m.F, args)
}

// UnmarshalJSON eski kayıtlardaki düz metni de kabul eder
func (m *Msg) UnmarshalJSON(b []byte) error {
	var s string
	if json.Unmarshal(b, &s) == nil {
		*m = Msg{F: strings.ReplaceAll(s, "%", "%%")}
		return nil
	}
	type raw Msg
	var r raw
	if err := json.Unmarshal(b, &r); err != nil {
		return err
	}
	*m = Msg(r)
	return nil
}

func msgsText(ctx context.Context, l []Msg) []string {
	out := make([]string, 0, len(l))
	for _, m := range l {
		out = append(out, m.Text(ctx))
	}
	return out
}
