package ops

// Herkese açık DNS sorgusu: 1.1.1.1 ve 8.8.8.8'e doğrudan A/AAAA sorgusu gönderir. Go'nun çözücüsü
// (net.Resolver, PreferGo dahil) önce /etc/hosts'a baktığı için, kurulumun eklediği "IP sunucu-adı"
// satırı "alan adı bu sunucuyu gösteriyor" sonucunu yanıltıyordu; bu sorgu /etc/hosts'a hiç bakmaz.

import (
	"context"
	"crypto/rand"
	"encoding/binary"
	"errors"
	"net"
	"net/netip"
	"strings"
	"time"

	"golang.org/x/net/dns/dnsmessage"
)

var publicDNSServers = []string{"1.1.1.1:53", "8.8.8.8:53"} // testlerde değiştirilir

func dnsQueryOnce(ctx context.Context, server, name string, typ dnsmessage.Type) ([]netip.Addr, string, error) {
	qn, err := dnsmessage.NewName(strings.TrimSuffix(name, ".") + ".")
	if err != nil {
		return nil, "", err
	}
	var idb [2]byte
	_, _ = rand.Read(idb[:])
	id := binary.BigEndian.Uint16(idb[:])
	msg := dnsmessage.Message{Header: dnsmessage.Header{ID: id, RecursionDesired: true},
		Questions: []dnsmessage.Question{{Name: qn, Type: typ, Class: dnsmessage.ClassINET}}}
	pkt, err := msg.Pack()
	if err != nil {
		return nil, "", err
	}
	d := net.Dialer{Timeout: 3 * time.Second}
	c, err := d.DialContext(ctx, "udp", server)
	if err != nil {
		return nil, "", err
	}
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(4 * time.Second))
	if _, err := c.Write(pkt); err != nil {
		return nil, "", err
	}
	buf := make([]byte, 4096)
	n, err := c.Read(buf)
	if err != nil {
		return nil, "", err
	}
	var resp dnsmessage.Message
	if err := resp.Unpack(buf[:n]); err != nil {
		return nil, "", err
	}
	if resp.Header.ID != id {
		return nil, "", errors.New("dns: yanıt kimliği uyuşmuyor")
	}
	if resp.Header.RCode == dnsmessage.RCodeNameError {
		return nil, "", nil // böyle bir ad yok
	}
	if resp.Header.RCode != dnsmessage.RCodeSuccess {
		return nil, "", errors.New("dns: " + resp.Header.RCode.String())
	}
	var out []netip.Addr
	cname := ""
	for _, a := range resp.Answers {
		switch b := a.Body.(type) {
		case *dnsmessage.AResource:
			out = append(out, netip.AddrFrom4(b.A))
		case *dnsmessage.AAAAResource:
			out = append(out, netip.AddrFrom16(b.AAAA))
		case *dnsmessage.CNAMEResource:
			cname = b.CNAME.String()
		}
	}
	return out, cname, nil
}

// publicLookupIP adı herkese açık DNS'ten çözer (A + AAAA, CNAME zinciri en çok 5 adım)
func publicLookupIP(ctx context.Context, name string) ([]netip.Addr, error) {
	var lastErr error
	for _, srv := range publicDNSServers {
		var out []netip.Addr
		ok := true
		for _, typ := range []dnsmessage.Type{dnsmessage.TypeA, dnsmessage.TypeAAAA} {
			n := name
			for hop := 0; hop < 5; hop++ {
				ips, cname, err := dnsQueryOnce(ctx, srv, n, typ)
				if err != nil {
					lastErr, ok = err, false
					break
				}
				if len(ips) > 0 || cname == "" {
					out = append(out, ips...)
					break
				}
				n = cname
			}
			if !ok {
				break
			}
		}
		if ok {
			return out, nil
		}
	}
	return nil, lastErr
}
