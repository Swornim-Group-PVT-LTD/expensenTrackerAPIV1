<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
</head>
<body style="margin:0;background:#edf3f1">
@php
    $brand = config('mail.brand');
    $frontend = rtrim((string) config('mail.frontend_url'), '/');
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#edf3f1">
<tr><td align="center" style="padding:24px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;font:16px/1.6 Arial,sans-serif;color:#12332d">
        <tr><td align="center" style="padding:24px;background:#082c28;color:#fff;border-bottom:4px solid #f7bd51">
            @section('emailHeader')
                @if ($frontend)
                    <img src="{{ $frontend }}/app-logo.png" height="52" alt="Expense Tracker" style="display:block;margin:0 auto 12px">
                @endif
                <strong style="letter-spacing:2px;text-transform:uppercase">{{ $brand }}</strong>
            @show
        </td></tr>
        <tr><td style="padding:28px;overflow-wrap:anywhere">
            <h1 style="font-size:23px;line-height:1.3;margin:0 0 18px">@yield('title')</h1>
            @yield('content')
            @section('emailSignature')
                <p style="margin:26px 0 0">Kind regards,<br><strong>{{ $brand }} Team</strong></p>
            @show
        </td></tr>
        <tr><td align="center" style="background:#f3f8f6;color:#47645e;padding:18px;font-size:12px">
            &copy; {{ date('Y') }} {{ $brand }}. All rights reserved.<br>This is an automated email.
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
