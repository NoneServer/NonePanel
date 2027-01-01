{{-- Ortak e-posta düzeni (karar #58; tema 0.1.8). Yalnızca satır içi stil ve tablo: e-posta istemcileri CSS dosyası ve betik yüklemez.
     Tema: Bildirimler → E-posta teması. Değerler MailTemplates::cleanLayout() ile denetlenmiştir. --}}
@php
    $t = $theme ?? \App\Services\MailTemplates::cleanLayout([]);
    $font = $fontStack ?? \App\Services\MailTemplates::FONTS['sans'];
    $r = (int) $t['radius'];
    $al = $t['align'];
    $band = $t['header'] === 'band';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>{{ $subject }}</title></head>
<body style="margin:0;padding:0;background:{{ $t['bg'] }};font-family:{!! $font !!};color:#1d1d27">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $t['bg'] }};padding:28px 12px">
<tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:{{ $r }}px;overflow:hidden;border:1px solid #e4e4ea">
        @if ($t['header'] === 'bar')<tr><td style="height:5px;background:{{ $color }};font-size:0;line-height:0">&nbsp;</td></tr>@endif
        <tr><td style="padding:{{ $band ? '20px 30px' : '22px 30px 0' }};{{ $band ? 'background:'.$color.';' : '' }}">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td align="{{ $al }}" style="font-size:15px;font-weight:700;letter-spacing:.2px;color:{{ $band ? $t['button_text'] : $color }}">
                    @if ($t['logo'])<img src="{{ $t['logo'] }}" alt="{{ $brand }}" height="36" style="display:inline-block;height:36px;max-width:220px;border:0;outline:none;text-decoration:none">@else{{ $brand }}@endif
                </td>
                @if ($server && $al === 'left')<td align="right" style="font-size:12px;color:{{ $band ? $t['button_text'] : '#8a8a99' }};opacity:{{ $band ? '.85' : '1' }};font-family:Menlo,Consolas,monospace">{{ $server }}</td>@endif
            </tr></table>
        </td></tr>
        <tr><td style="padding:{{ $band ? '24px' : '18px' }} 30px 6px" align="{{ $al }}">
            @if ($level)<div style="display:inline-block;margin-bottom:10px;padding:3px 9px;border-radius:6px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;background:{{ $level === 'kritik' ? '#fde8e8' : ($level === __('uyarı') ? '#fff4e0' : '#e8f0fd') }};color:{{ $level === 'kritik' ? '#c62828' : ($level === __('uyarı') ? '#a15c00' : '#1f5bb5') }}">{{ $level }}</div>@endif
            <h1 style="margin:0 0 14px;font-size:21px;line-height:1.35;font-weight:700;color:#1d1d27;text-align:{{ $al }}">{{ $heading }}</h1>
            @foreach ($paragraphs as $p)
                <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#3a3a48;text-align:{{ $al }}">{!! nl2br(e($p)) !!}</p>
            @endforeach
            @if ($button && $url)
                <table role="presentation" cellpadding="0" cellspacing="0" align="{{ $al === 'center' ? 'center' : 'left' }}" style="margin:8px 0 18px"><tr><td style="border-radius:{{ min($r, 12) }}px;background:{{ $color }}">
                    <a href="{{ $url }}" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:700;color:{{ $t['button_text'] }};text-decoration:none">{{ $button }}</a>
                </td></tr></table>
            @endif
        </td></tr>
        <tr><td align="{{ $al }}" style="padding:16px 30px 22px;border-top:1px solid #eeeef2;font-size:12px;line-height:1.5;color:#8a8a99;text-align:{{ $al }}">
            @if ($server && $al === 'center')<div style="margin-bottom:6px;font-family:Menlo,Consolas,monospace">{{ $server }}</div>@endif
            {!! $footerHtml ?? e($footer) !!}
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
