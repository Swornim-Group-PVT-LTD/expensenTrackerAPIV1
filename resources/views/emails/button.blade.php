@if (filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true))
    <p style="margin:24px 0;text-align:center">
        <a href="{{ $url }}" style="display:inline-block;background:#f7bd51;color:#12332d;border-radius:8px;padding:12px 24px;font-weight:bold;text-decoration:none">{{ $label }}</a>
    </p>
@endif
