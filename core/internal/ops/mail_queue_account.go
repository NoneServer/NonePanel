package ops

// Müşterinin kendi giden postaları (0.1.4): kuyrukta bekleyen (teslim edilemeyen) iletilerden yalnızca
// gönderen adresi hesabın alan adlarından olanlar görünür; yeniden deneme ve silme de yalnızca onlarda.
// Sunucunun geri kalan kuyruğu, başka hesapların iletileri ve alıcıların içeriği asla dönmez.

import (
	"context"
	"encoding/json"
	"os"
	"sort"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

func init() {
	register(Op{Name: "mail.queue.account", ReadOnly: true, Run: mailQueueAccount})
	register(Op{Name: "mail.queue.account.action", Run: mailQueueAccountAction})
}

type queueEntry struct {
	ID         string `json:"queue_id"`
	Queue      string `json:"queue_name"`
	Arrival    int64  `json:"arrival_time"`
	Size       int64  `json:"message_size"`
	Sender     string `json:"sender"`
	Recipients []struct {
		Address string `json:"address"`
		Reason  string `json:"delay_reason"`
	} `json:"recipients"`
}

func readQueue(ctx context.Context) ([]queueEntry, *Error) {
	r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/postqueue", "-j")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	out := []queueEntry{}
	for _, l := range strings.Split(strings.TrimSpace(r.Stdout), "\n") {
		var q queueEntry
		if l == "" || json.Unmarshal([]byte(l), &q) != nil {
			continue
		}
		out = append(out, q)
	}
	return out, nil
}

// senderOwner: gönderen adresi bu hesaba mı ait (hesabın alan adları ya da sunucu adındaki kullanıcı adresi)
func acctSenderMatcher(st AccountState) func(string) bool {
	doms := map[string]bool{strings.ToLower(st.Domain): true}
	for _, d := range st.Domains {
		doms[strings.ToLower(d.Name)] = true
	}
	for _, d := range loadMail().Domains {
		if d.Account == st.Username {
			doms[strings.ToLower(d.Name)] = true
		}
	}
	host, _ := os.Hostname()
	local := strings.ToLower(st.Username + "@" + host)
	return func(sender string) bool {
		s := strings.ToLower(strings.TrimSpace(sender))
		if s == "" {
			return false
		}
		if s == local {
			return true
		}
		at := strings.LastIndex(s, "@")
		return at > 0 && doms[s[at+1:]]
	}
}

func mailQueueAccountLoad(raw json.RawMessage, p any, user *string) (AccountState, *Error) {
	if e := decodeParams(raw, p); e != nil {
		return AccountState{}, e
	}
	if err := validate.Username(*user); err != nil {
		return AccountState{}, Errf("invalid_params", "%v", err)
	}
	return loadState(*user)
}

func mailQueueAccount(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	st, e := mailQueueAccountLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	if !mailInstalled() {
		return map[string]any{"installed": false, "items": []any{}, "total": 0}, nil
	}
	q, e := readQueue(ctx)
	if e != nil {
		return nil, e
	}
	own := acctSenderMatcher(st)
	items := []map[string]any{}
	for _, x := range q {
		if !own(x.Sender) {
			continue
		}
		rc, reason := []string{}, ""
		for _, r := range x.Recipients {
			rc = append(rc, r.Address)
			if reason == "" {
				reason = r.Reason
			}
		}
		items = append(items, map[string]any{"id": x.ID, "queue": x.Queue, "arrival": time.Unix(x.Arrival, 0).UTC(), "size": x.Size,
			"sender": x.Sender, "recipients": rc, "reason": reason})
	}
	sort.Slice(items, func(i, j int) bool { return items[i]["arrival"].(time.Time).After(items[j]["arrival"].(time.Time)) })
	total := len(items)
	if len(items) > 50 {
		items = items[:50]
	}
	return map[string]any{"installed": true, "items": items, "total": total}, nil
}

func mailQueueAccountAction(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string   `json:"username"`
		Action   string   `json:"action"` // retry | delete
		IDs      []string `json:"ids"`
	}
	st, e := mailQueueAccountLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	if p.Action != "retry" && p.Action != "delete" {
		return nil, Errf("invalid_params", "işlem retry ya da delete olmalı")
	}
	if len(p.IDs) == 0 || len(p.IDs) > 100 {
		return nil, Errf("invalid_params", "1 ile 100 arasında ileti seç")
	}
	q, e := readQueue(ctx)
	if e != nil {
		return nil, e
	}
	own := acctSenderMatcher(st)
	mine := map[string]bool{}
	for _, x := range q {
		if own(x.Sender) {
			mine[x.ID] = true
		}
	}
	done := 0
	for _, id := range p.IDs {
		if !reQueueID.MatchString(id) {
			return nil, Errf("invalid_params", "geçersiz kuyruk kimliği")
		}
		if !mine[id] { // başkasının iletisi ya da artık kuyrukta değil: sessizce atla
			continue
		}
		var err error
		if p.Action == "retry" {
			_, err = execx.Run(ctx, time.Minute, "/usr/sbin/postqueue", "-i", id)
		} else {
			_, err = execx.Run(ctx, time.Minute, "/usr/sbin/postsuper", "-d", id)
		}
		if err == nil {
			done++
		}
	}
	return map[string]any{"done": done}, nil
}
