<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
</head>
<body style="margin:0;background:#edf3f1">
@php
    $logo = file_get_contents(resource_path('images/swornim-group-logo.png'));
    // Mail deliveries use an inline MIME image rather than fetching a remote URL.
    // The Super Admin view preview has no mail message, so use the same bytes as a data URI.
    $logoSrc = isset($message) && $message instanceof \Illuminate\Mail\Message
        ? $message->embedData($logo, 'swornim-group-logo.png', 'image/png')
        : 'data:image/png;base64,' . base64_encode($logo);
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#edf3f1">
<tr><td align="center" style="padding:24px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;font:16px/1.6 Arial,sans-serif;color:#12332d">
        <tr><td align="center" style="padding:20px 24px;background:#133843;color:#fff;border-bottom:4px solid #f7bd51">
            <a href="https://www.swornimgroup.com.np" style="display:inline-block;text-decoration:none;color:#fff">
                <img src="{{ $logoSrc }}" width="150" height="84" alt="Swornim Group" style="display:block;width:150px;height:84px;border:0;">
            </a>
        </td></tr>
        <tr><td style="padding:28px;overflow-wrap:anywhere">
            <h1 style="font-size:23px;line-height:1.3;margin:0 0 18px">@yield('title')</h1>
            @section('emailGreeting')
                <p><strong>Dear Valued Customer,</strong></p>
            @show
            @yield('content')
            <p style="margin:26px 0 0">
                <strong>Regards,</strong><br>
                <strong>SWORNIM GROUP PVT LTD</strong><br>
                <a href="mailto:info@swornimgroup.com.np" style="color:#056455;text-decoration:underline">info@swornimgroup.com.np</a><br>
                <a href="https://www.swornimgroup.com.np" style="color:#056455;text-decoration:underline">https://www.swornimgroup.com.np</a>
            </p>
        </td></tr>
        <tr><td align="center" style="background:#f3f8f6;color:#47645e;padding:18px;font-size:12px">
            &copy; {{ date('Y') }} SWORNIM GROUP PVT LTD. All rights reserved.<br>This is an automated email.
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
