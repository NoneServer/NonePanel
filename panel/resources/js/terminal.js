// Web terminali (karar #94): xterm.js derlemeye gömülüdür (dış CDN yok), yalnızca terminal sayfasında yüklenir.
import { Terminal } from '@xterm/xterm';
import { FitAddon } from '@xterm/addon-fit';
import '@xterm/xterm/css/xterm.css';

const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

export function open(el, token, { onClose, onOpen } = {}) {
    const term = new Terminal({
        cursorBlink: true,
        fontFamily: '"JetBrains Mono Variable", ui-monospace, monospace',
        fontSize: 13,
        scrollback: 5000,
        allowProposedApi: false,
        theme: { background: css('--surface') || '#14121F', foreground: css('--text') || '#F4F3F8', cursor: css('--accent') || '#F0353D' },
    });
    const fit = new FitAddon();
    term.loadAddon(fit);
    term.open(el);
    fit.fit();
    const ws = new WebSocket(`wss://${location.host}/_np/term/${token}`);
    ws.binaryType = 'arraybuffer';
    const dec = new TextDecoder();
    const send = (s) => ws.readyState === 1 && ws.send(s);
    const resize = () => { try { fit.fit(); } catch (e) {} send('1' + JSON.stringify({ c: term.cols, r: term.rows })); };
    ws.onopen = () => { resize(); term.focus(); onOpen && onOpen(); };
    ws.onmessage = (e) => term.write(typeof e.data === 'string' ? e.data : dec.decode(new Uint8Array(e.data), { stream: true }));
    ws.onclose = () => { onClose && onClose(); };
    term.onData((d) => send('0' + d));
    const ro = new ResizeObserver(() => resize());
    ro.observe(el);
    return {
        term,
        close() { ro.disconnect(); try { ws.close(); } catch (e) {} term.dispose(); },
        focus() { term.focus(); },
        // hazır komut: Enter'sız yazılır, çalıştırmayı kullanıcı onaylar (#117)
        paste(s) { send('0' + s); term.focus(); },
    };
}
