package ops

// BIND bölge dosyası ayrıştırıcısı (taşıma için, karar #122): $ORIGIN, $TTL, @, boş sahip (öncekini sürdürür),
// parantezli çok satırlı kayıtlar, ; yorumları, tırnaklı TXT. Ad alanlarındaki göreli adlar tam ada çevrilir.

import (
	"strconv"
	"strings"
)

type zoneRR struct {
	Name   string
	Type   string
	TTL    int
	Values []string
}

var zoneTypes = map[string]bool{"A": true, "AAAA": true, "CNAME": true, "MX": true, "TXT": true, "SRV": true, "CAA": true, "NS": true, "SOA": true, "PTR": true}

// zoneTokens bir mantıksal kaydı (parantezler birleşmiş) parçalara ayırır; tırnaklı dizgiler tırnaklarıyla kalır
func zoneLogical(text string) [][]string {
	out := [][]string{}
	cur := []string{}
	depth := 0
	startBlank := false
	lineStart := true
	var tok strings.Builder
	inQ, esc := false, false
	flush := func() {
		if tok.Len() > 0 {
			cur = append(cur, tok.String())
			tok.Reset()
		}
	}
	for i := 0; i < len(text); i++ {
		c := text[i]
		if lineStart && depth == 0 {
			startBlank = c == ' ' || c == '\t'
			lineStart = false
			if len(cur) == 0 && startBlank {
				cur = append(cur, "") // boş sahip: öncekini sürdürür
			}
		}
		switch {
		case inQ:
			tok.WriteByte(c)
			if esc {
				esc = false
			} else if c == '\\' {
				esc = true
			} else if c == '"' {
				inQ = false
			}
		case c == '"':
			inQ = true
			tok.WriteByte(c)
		case c == ';':
			for i < len(text) && text[i] != '\n' {
				i++
			}
			i--
		case c == '(':
			flush()
			depth++
		case c == ')':
			flush()
			if depth > 0 {
				depth--
			}
		case c == '\n':
			flush()
			lineStart = true
			if depth == 0 {
				if len(cur) > 0 && !(len(cur) == 1 && cur[0] == "") {
					out = append(out, cur)
				}
				cur = []string{}
			}
		case c == ' ' || c == '\t' || c == '\r':
			flush()
		default:
			tok.WriteByte(c)
		}
	}
	flush()
	if len(cur) > 0 && !(len(cur) == 1 && cur[0] == "") {
		out = append(out, cur)
	}
	return out
}

func zoneAbs(n, origin string) string {
	if n == "@" {
		return origin
	}
	if strings.HasSuffix(n, ".") {
		return strings.ToLower(n)
	}
	return strings.ToLower(n) + "." + origin
}

func zoneTTL(s string) (int, bool) {
	if n, err := strconv.Atoi(s); err == nil {
		return n, true
	}
	// 1h, 30m, 1d, 1w biçimleri
	total, num := 0, 0
	has := false
	for _, c := range strings.ToLower(s) {
		switch {
		case c >= '0' && c <= '9':
			num = num*10 + int(c-'0')
			has = true
		case c == 's' || c == 'm' || c == 'h' || c == 'd' || c == 'w':
			if !has {
				return 0, false
			}
			total += num * map[rune]int{'s': 1, 'm': 60, 'h': 3600, 'd': 86400, 'w': 604800}[c]
			num, has = 0, false
		default:
			return 0, false
		}
	}
	if has {
		total += num
	}
	return total, total > 0
}

// parseZone kayıtları döndürür; adlar ve ad alanları tam (sonda noktalı) adlardır
func parseZone(text, zone string) []zoneRR {
	origin := strings.ToLower(strings.TrimSuffix(zone, ".")) + "."
	defTTL := 0
	last := origin
	out := []zoneRR{}
	for _, f := range zoneLogical(text) {
		if len(f) == 0 {
			continue
		}
		switch strings.ToUpper(f[0]) {
		case "$ORIGIN":
			if len(f) > 1 {
				origin = zoneAbs(f[1], origin)
			}
			continue
		case "$TTL":
			if len(f) > 1 {
				if n, ok := zoneTTL(f[1]); ok {
					defTTL = n
				}
			}
			continue
		case "$INCLUDE", "$GENERATE":
			continue
		}
		name := last
		if f[0] != "" {
			name = zoneAbs(f[0], origin)
		}
		last = name
		rest := f[1:]
		ttl := defTTL
		// [TTL] [sınıf] tür  ya da  [sınıf] [TTL] tür
		for len(rest) > 0 {
			u := strings.ToUpper(rest[0])
			if u == "IN" || u == "CH" || u == "HS" {
				rest = rest[1:]
				continue
			}
			if n, ok := zoneTTL(rest[0]); ok && !zoneTypes[u] {
				ttl = n
				rest = rest[1:]
				continue
			}
			break
		}
		if len(rest) < 2 {
			continue
		}
		typ := strings.ToUpper(rest[0])
		if !zoneTypes[typ] {
			continue
		}
		rd := rest[1:]
		val := ""
		switch typ {
		case "CNAME", "NS", "PTR":
			val = zoneAbs(rd[0], origin)
		case "MX":
			if len(rd) < 2 {
				continue
			}
			val = rd[0] + " " + zoneAbs(rd[1], origin)
		case "SRV":
			if len(rd) < 4 {
				continue
			}
			val = rd[0] + " " + rd[1] + " " + rd[2] + " " + zoneAbs(rd[3], origin)
		case "TXT":
			parts := []string{}
			for _, x := range rd {
				if !strings.HasPrefix(x, `"`) {
					x = `"` + x + `"`
				}
				parts = append(parts, x)
			}
			val = strings.Join(parts, " ")
		default:
			val = strings.Join(rd, " ")
		}
		// aynı ad/tür ardışık değilse de birleştirilir (çağıran kümeler)
		out = append(out, zoneRR{Name: name, Type: typ, TTL: ttl, Values: []string{val}})
	}
	return out
}
