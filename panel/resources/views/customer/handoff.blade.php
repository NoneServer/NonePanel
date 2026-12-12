<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta name="referrer" content="no-referrer"><meta http-equiv="refresh" content="0;url={{ $url }}"><title>{{ __('Müşteri paneli') }}</title></head>
<body style="font-family:system-ui,sans-serif;background:#0E0D16;color:#F4F3F8;display:grid;place-items:center;min-height:100vh;margin:0">
<p>{{ __(':d müşteri paneli açılıyor…', ['d' => $account->domain]) }} <a href="{{ $url }}" style="color:#F0353D">{{ __('Açılmazsa tıkla') }}</a></p>
</body>
</html>
