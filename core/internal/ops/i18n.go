package ops

// Dil desteği (karar #68): mesajların kaynağı Türkçedir ve biçim dizgisi
// (format) anahtar olarak kullanılır. İstemci zarfta "lang":"en" gönderirse
// hata ve veri mesajları catalogEN'den İngilizceye çevrilir; bulunamayan
// biçim Türkçe kalır (TestCatalog eksikleri yakalar).

import (
	"context"
	"errors"
	"fmt"
	"strings"

	"noneserver.com/nonecore/internal/msg"
)

type langKey struct{}

// WithLang isteğin dilini bağlama ekler (yalnızca "tr" ya da "en").
func WithLang(ctx context.Context, lang string) context.Context {
	if lang != "en" {
		lang = "tr"
	}
	return context.WithValue(ctx, langKey{}, lang)
}

// Lang bağlamdaki dil; yoksa "tr".
func Lang(ctx context.Context) string {
	if l, ok := ctx.Value(langKey{}).(string); ok {
		return l
	}
	return "tr"
}

// T bağlamdaki dilde biçimlendirilmiş mesaj üretir.
func T(ctx context.Context, format string, a ...any) string {
	return render(Lang(ctx), format, a)
}

func render(lang, format string, a []any) string {
	if lang == "en" {
		if f, ok := catalogEN[format]; ok {
			format = f
		}
		a = localizeArgs(lang, a)
	}
	return fmt.Sprintf(strings.ReplaceAll(format, "%w", "%v"), a...)
}

// localizeArgs çevrilebilir argümanları (iç hatalar, katalogda tam karşılığı
// olan sabit dizgiler) aynı dile çevirir.
func localizeArgs(lang string, a []any) []any {
	out := make([]any, len(a))
	for i, v := range a {
		out[i] = v
		switch x := v.(type) {
		case Msg:
			out[i] = x.render(lang)
		case *locErr:
			out[i] = render(lang, x.Format, x.Args)
		case *Error:
			out[i] = x.Localized(lang).Message
		case string:
			if f, ok := catalogEN[x]; ok && !strings.Contains(x, "%") {
				out[i] = f
			}
		case error:
			var le *locErr
			if errors.As(x, &le) && le.Error() == x.Error() {
				out[i] = render(lang, le.Format, le.Args)
			}
		}
	}
	return out
}

// locErr biçimini saklayan hatadır (internal/msg); fmt.Errorf yerine errf ile üretilir.
type locErr = msg.Err

// errf fmt.Errorf gibidir ama mesaj sonradan çevrilebilir.
func errf(format string, a ...any) error {
	return &locErr{Format: format, Args: a}
}

// Localized hatanın istenen dildeki kopyasını döndürür.
func (e *Error) Localized(lang string) *Error {
	if e == nil || e.format == "" || lang != "en" {
		return e
	}
	return &Error{Code: e.Code, Message: render(lang, e.format, e.args)}
}
