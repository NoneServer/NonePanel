// siteinfo tanıtım sitelerinin okuduğu info.json'u üretir (GitHub Pages iş akışı, günlük).
// Kullanım: siteinfo [release/nonepanel.json] > info.json
package main

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"time"

	"noneserver.com/nonecore/internal/ops"
)

func main() {
	ctx, cancel := context.WithTimeout(context.Background(), 3*time.Minute)
	defer cancel()
	info := ops.SiteInfo(ctx)
	if len(os.Args) > 1 {
		if b, err := os.ReadFile(os.Args[1]); err == nil {
			var r struct {
				Version string `json:"version"`
				Date    string `json:"date"`
			}
			if json.Unmarshal(b, &r) == nil && r.Version != "" {
				info["version"] = r.Version
				info["date"] = r.Date
			}
		}
	}
	enc := json.NewEncoder(os.Stdout)
	enc.SetIndent("", "  ")
	if err := enc.Encode(info); err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}
