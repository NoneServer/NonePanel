// Package ptyhost web terminalinin kabuk tarafı (karar #94): "nonecore pty" olarak, kafesli birimin
// İÇİNDE ve hesap kullanıcısının kimliğiyle çalışır. Sözde terminali kendisi açar (birimin özel
// /dev/pts'inde), kabuğu onun üzerinde başlatır ve NoneCore ile borular üzerinden konuşur. Böylece
// systemd'ye hiçbir terminal aktarılmaz.
//
// stdin çerçeveleri: 1 bayt tür + 4 bayt uzunluk (big endian) + veri. Tür 0: klavye verisi,
// tür 1: boyut (2 bayt sütun + 2 bayt satır). stdout: kabuğun ham çıktısı.
package ptyhost

import (
	"bufio"
	"encoding/binary"
	"io"
	"os"
	"os/exec"
	"strconv"
	"syscall"

	"golang.org/x/sys/unix"
)

const (
	FrameData   = 0
	FrameResize = 1
	maxFrame    = 1 << 20
)

// Open /dev/ptmx üzerinden yeni bir sözde terminal çifti açar
func Open() (*os.File, *os.File, error) {
	m, err := unix.Open("/dev/ptmx", unix.O_RDWR|unix.O_NOCTTY|unix.O_CLOEXEC, 0)
	if err != nil {
		return nil, nil, err
	}
	if err := unix.IoctlSetPointerInt(m, unix.TIOCSPTLCK, 0); err != nil {
		unix.Close(m)
		return nil, nil, err
	}
	n, err := unix.IoctlGetInt(m, unix.TIOCGPTN)
	if err != nil {
		unix.Close(m)
		return nil, nil, err
	}
	s, err := unix.Open("/dev/pts/"+strconv.Itoa(n), unix.O_RDWR|unix.O_NOCTTY|unix.O_CLOEXEC, 0)
	if err != nil {
		unix.Close(m)
		return nil, nil, err
	}
	return os.NewFile(uintptr(m), "ptmx"), os.NewFile(uintptr(s), "pts"), nil
}

// SetSize terminal boyutunu ayarlar
func SetSize(f *os.File, cols, rows uint16) {
	_ = unix.IoctlSetWinsize(int(f.Fd()), unix.TIOCSWINSZ, &unix.Winsize{Col: cols, Row: rows})
}

// WriteFrame NoneCore tarafı için çerçeve yazar
func WriteFrame(w io.Writer, typ byte, data []byte) error {
	h := make([]byte, 5)
	h[0] = typ
	binary.BigEndian.PutUint32(h[1:], uint32(len(data)))
	if _, err := w.Write(h); err != nil {
		return err
	}
	_, err := w.Write(data)
	return err
}

// ResizeFrame boyut çerçevesinin verisi
func ResizeFrame(cols, rows uint16) []byte {
	b := make([]byte, 4)
	binary.BigEndian.PutUint16(b, cols)
	binary.BigEndian.PutUint16(b[2:], rows)
	return b
}

// Main "nonecore pty <sütun> <satır>" girişi
func Main(args []string) {
	cols, rows := uint16(120), uint16(32)
	if len(args) == 2 {
		if c, err := strconv.Atoi(args[0]); err == nil && c >= 20 && c <= 500 {
			cols = uint16(c)
		}
		if r, err := strconv.Atoi(args[1]); err == nil && r >= 5 && r <= 200 {
			rows = uint16(r)
		}
	}
	master, slave, err := Open()
	if err != nil {
		os.Stdout.WriteString("pty: " + err.Error() + "\r\n")
		os.Exit(1)
	}
	SetSize(master, cols, rows)
	shell := os.Getenv("SHELL")
	if shell == "" {
		shell = "/bin/bash"
	}
	cmd := exec.Command(shell, "-l")
	cmd.Stdin, cmd.Stdout, cmd.Stderr = slave, slave, slave
	cmd.SysProcAttr = &syscall.SysProcAttr{Setsid: true, Setctty: true, Ctty: 0}
	if err := cmd.Start(); err != nil {
		os.Stdout.WriteString("pty: " + err.Error() + "\r\n")
		os.Exit(1)
	}
	slave.Close()
	// kabuk → stdout
	go func() {
		_, _ = io.Copy(os.Stdout, master)
	}()
	// stdin çerçeveleri → kabuk
	go func() {
		in := bufio.NewReaderSize(os.Stdin, 64<<10)
		h := make([]byte, 5)
		for {
			if _, err := io.ReadFull(in, h); err != nil {
				break
			}
			n := binary.BigEndian.Uint32(h[1:])
			if n > maxFrame {
				break
			}
			buf := make([]byte, n)
			if _, err := io.ReadFull(in, buf); err != nil {
				break
			}
			switch h[0] {
			case FrameData:
				if _, err := master.Write(buf); err != nil {
					return
				}
			case FrameResize:
				if len(buf) == 4 {
					SetSize(master, binary.BigEndian.Uint16(buf), binary.BigEndian.Uint16(buf[2:]))
				}
			}
		}
		// bağlantı kapandı: kabuğa kapanma sinyali
		if cmd.Process != nil {
			_ = syscall.Kill(-cmd.Process.Pid, syscall.SIGHUP)
		}
	}()
	_ = cmd.Wait()
	master.Close()
	os.Exit(0)
}
