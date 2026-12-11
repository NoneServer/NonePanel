package ops

import (
	"context"
	"encoding/json"
	"os"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type MySQLInfo struct {
	Installed      bool    `json:"installed"`
	Running        bool    `json:"running"`
	Version        string  `json:"version"`
	Bind           string  `json:"bind"`
	Port           int     `json:"port"`
	Databases      int     `json:"databases"`
	SizeMB         float64 `json:"size_mb"`
	Connections    int     `json:"connections"`
	MaxConnections int     `json:"max_connections"`
	QPSAvg         float64 `json:"qps_avg"`
	SlowQueries    int64   `json:"slow_queries"`
	UptimeSec      int64   `json:"uptime_sec"`
	BufferPoolMB   int64   `json:"buffer_pool_mb"`
	BufferUsedPct  float64 `json:"buffer_used_pct"`
}

func init() {
	register(Op{Name: "mysql.info", ReadOnly: true, Run: mysqlInfo})
}

const sysSchemas = "'mysql','information_schema','performance_schema','sys'"

func mysqlInfo(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	info := MySQLInfo{}
	if _, err := os.Stat("/usr/bin/mariadb"); err != nil {
		return info, nil
	}
	info.Installed = true
	// root, unix_socket kimlik doğrulamasıyla bağlanır (parola yok, ağ yok).
	q := "SELECT 'version', VERSION();" +
		"SELECT 'dbs', COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME NOT IN (" + sysSchemas + ");" +
		"SELECT 'size', IFNULL(SUM(data_length+index_length),0) FROM information_schema.TABLES WHERE table_schema NOT IN (" + sysSchemas + ");" +
		"SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Uptime','Questions','Slow_queries','Innodb_buffer_pool_pages_data','Innodb_buffer_pool_pages_total');" +
		"SHOW GLOBAL VARIABLES WHERE Variable_name IN ('max_connections','innodb_buffer_pool_size','bind_address','port');"
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/mariadb", "--protocol=socket", "-N", "-B", "-e", q)
	if err != nil || r.ExitCode != 0 {
		return info, nil // kurulu ama çalışmıyor / erişilemiyor
	}
	info.Running = true
	kv := map[string]string{}
	for _, line := range strings.Split(strings.TrimSpace(r.Stdout), "\n") {
		if k, v, ok := strings.Cut(line, "\t"); ok {
			kv[k] = v
		}
	}
	atoi := func(k string) int64 { n, _ := strconv.ParseInt(kv[k], 10, 64); return n }
	info.Version = kv["version"]
	info.Databases = int(atoi("dbs"))
	info.SizeMB = round1(float64(atoi("size")) / (1 << 20))
	info.Connections = int(atoi("Threads_connected"))
	info.MaxConnections = int(atoi("max_connections"))
	info.UptimeSec = atoi("Uptime")
	if info.UptimeSec > 0 {
		info.QPSAvg = round1(float64(atoi("Questions")) / float64(info.UptimeSec))
	}
	info.SlowQueries = atoi("Slow_queries")
	info.BufferPoolMB = atoi("innodb_buffer_pool_size") / (1 << 20)
	if t := atoi("Innodb_buffer_pool_pages_total"); t > 0 {
		info.BufferUsedPct = round1(100 * float64(atoi("Innodb_buffer_pool_pages_data")) / float64(t))
	}
	info.Bind = kv["bind_address"]
	info.Port = int(atoi("port"))
	return info, nil
}
