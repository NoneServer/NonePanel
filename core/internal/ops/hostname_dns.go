package ops

// Sunucu adının DNS'i: sunucu adı (ör. srv.ornek.com) dışarıdan bu sunucuyu göstermiyorsa panel uyarır.
// Sunucu adının bölgesi bu sunucudaysa (ör. ornek.com burada barındırılıyorsa) A kaydı tek tıkla eklenir.
// Denetim herkese açık çözücülerle yapılır: /etc/hosts'taki kayıt (kurulum ekler) yanıltmasın.

import (
	"context"
	"encoding/json"
	"os"
	"strings"
)

func init() {
	register(Op{Name: "system.hostname.dns", ReadOnly: true, Run: hostnameDNSStatus})
	register(Op{Name: "system.hostname.dns.fix", Run: hostnameDNSFix})
}

// reservedHost test ve iç ağ adları (.test, .local …): dışarıdan çözülmeleri beklenmez
func reservedHost(h string) bool {
	for _, t := range []string{".test", ".local", ".localhost", ".lan", ".internal", ".example", ".invalid", ".home.arpa"} {
		if strings.HasSuffix(h, t) {
			return true
		}
	}
	return !strings.Contains(h, ".")
}

// hostZone adı kapsayan yerel bölge ve kayıtları
func hostZone(ctx context.Context, name string) (string, *pdnsZone) {
	best := localZoneFor(ctx, name)
	if best == "" {
		return "", nil
	}
	var z pdnsZone
	if pdns(ctx, "GET", "/zones/"+zoneID(best), nil, &z) != nil {
		return best, nil
	}
	return best, &z
}

func hostnameDNSInfo(ctx context.Context) map[string]any {
	host, _ := os.Hostname()
	host = strings.ToLower(strings.TrimSuffix(host, "."))
	ip := primaryIP()
	out := map[string]any{"hostname": host, "ip": ip, "reserved": reservedHost(host)}
	local := map[string]bool{}
	if sys, err := systemAddrs(ctx); err == nil {
		for _, a := range sys {
			local[a.Address] = true
		}
	}
	ok, got := false, []string{}
	if !reservedHost(host) {
		ok, got = pointsHereVia(ctx, publicResolver(), host, local)
		if got == nil {
			got = []string{}
		}
	}
	out["ok"], out["resolves_to"] = ok, got
	zone, z := hostZone(ctx, host)
	out["zone"] = zone
	has := false
	if z != nil {
		for _, rs := range z.RRSets {
			if strings.TrimSuffix(strings.ToLower(rs.Name), ".") == host && (rs.Type == "A" || rs.Type == "AAAA" || rs.Type == "CNAME") && len(rs.Records) > 0 {
				has = true
			}
		}
	}
	out["record_in_zone"] = has
	out["fixable"] = zone != "" && !has && ip != ""
	return out
}

func hostnameDNSStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	return hostnameDNSInfo(ctx), nil
}

func hostnameDNSFix(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	info := hostnameDNSInfo(ctx)
	host, _ := info["hostname"].(string)
	if info["zone"] == "" {
		return nil, Errf("not_local", "%s için bu sunucuda bir DNS bölgesi yok; kaydı alan adının DNS'inin yönetildiği yerde aç", host)
	}
	if info["record_in_zone"] == true {
		return info, nil
	}
	dnsSubRecord(ctx, host, primaryIP(), true)
	return hostnameDNSInfo(ctx), nil
}
