{{-- Panel hata sayfaları (#117): kendi içinde biçemli (derlenmiş CSS, veritabanı ya da oturuma bağlı değil) --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>@yield('code') · @yield('title') · NonePanel</title>
<script src="/np-theme.js"></script>
<style>
:root,[data-theme=dark]{color-scheme:dark;--bg:#0E0D16;--card:#17151F;--line:#2A2736;--text:#F4F3F8;--muted:#A9A5BA;--accent:#E5262E;--on:#fff;--soft:#211E2C}
[data-theme=light]{color-scheme:light;--bg:#ECEBF1;--card:#F7F6FA;--line:#D9D6E2;--text:#1B1925;--muted:#575366;--accent:#C81E25;--on:#fff;--soft:#E9E7EF}
*{box-sizing:border-box}html,body{height:100%}
body{margin:0;font-family:"Plus Jakarta Sans Variable",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:var(--bg);color:var(--text);display:grid;place-items:center;padding:24px;-webkit-font-smoothing:antialiased}
main{width:min(560px,100%);background:var(--card);border:1px solid var(--line);border-radius:24px;padding:40px 36px;box-shadow:0 30px 80px rgba(0,0,0,.2)}
.top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:32px}
.brand{display:flex;align-items:center;gap:10px;font-weight:700;font-size:18px;letter-spacing:-.2px}
.ring{width:26px;height:26px;border-radius:50%;border:5px solid var(--accent)}
.code{font:700 13px/1 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.08em;color:var(--accent);background:var(--soft);padding:7px 10px;border-radius:999px}
h1{font-size:28px;line-height:1.2;letter-spacing:-.5px;margin:0 0 12px}
p{margin:0 0 10px;color:var(--muted);font-size:15px;line-height:1.6}
code{font:13px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;background:var(--soft);padding:2px 6px;border-radius:6px;color:var(--text)}
.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:28px}
.btn{display:inline-flex;align-items:center;height:44px;padding:0 18px;border-radius:12px;font-weight:600;font-size:14px;text-decoration:none;border:1px solid var(--line);background:var(--soft);color:var(--text)}
.btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on)}
</style>
</head>
<body>
<main>
    <div class="top"><span class="brand"><span class="ring" aria-hidden="true"></span>NonePanel</span><span class="code">@yield('code')</span></div>
    <h1>@yield('title')</h1>
    @yield('body')
    <div class="actions">
        @hasSection('actions')
            @yield('actions')
        @else
            <a class="btn primary" href="/">{{ __('Ana sayfaya dön') }}</a>
            @if (url()->previous() !== url()->current())<a class="btn" href="{{ url()->previous() }}">{{ __('Geri dön') }}</a>@endif
        @endif
    </div>
</main>
</body>
</html>
