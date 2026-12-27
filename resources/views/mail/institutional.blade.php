@php
    $parts = $url === '' ? [$body] : explode($url, $body);
    $intro = rtrim(array_shift($parts), "\r\n");
    if ($parts) {
        $parts[0] = ltrim($parts[0], "\r\n");
    }
    $identity = array_filter([
        $company['legal_name'] !== $company['name'] ? $company['legal_name'] : null,
        filled($company['tax_id']) ? 'CNPJ '.$company['tax_id'] : null,
    ], filled(...));
    $contacts = array_filter([$company['phone'], $company['email'], $company['website']], filled(...));
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no,address=no,email=no,date=no">
    <title>{{ $title }}</title>
    <style>
        @media only screen and (max-width: 520px) {
            .mail-outer { padding: 12px 8px !important; }
            .mail-pad { padding: 20px !important; }
            .mail-logo-cell { width: 1px !important; }
            .mail-logo { max-width: 88px !important; height: auto !important; }
            .mail-title { font-size: 22px !important; line-height: 28px !important; }
            .mail-action { width: 100% !important; }
            .mail-contact { display: block !important; }
            .mail-separator { display: none !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f5f7fa;font-family:Arial,Helvetica,sans-serif;color:#172b3a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f5f7fa" style="width:100%;table-layout:fixed;">
    <tr>
        <td class="mail-outer" align="center" style="padding:28px 16px;">
            <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff"
                style="width:100%;max-width:600px;table-layout:fixed;border:1px solid #dde4ec;border-top:5px solid #203b56;border-radius:12px;">
                <tr>
                    <td class="mail-pad" style="padding:22px 32px;border-bottom:1px solid #dde4ec;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                @if($logo)
                                    <td class="mail-logo-cell" valign="middle" width="{{ $logoWidth }}" style="padding-right:16px;">
                                        <img class="mail-logo" src="{{ $logo }}" width="{{ $logoWidth }}" height="{{ $logoHeight }}" alt=""
                                            style="display:block;border:0;max-width:128px;height:auto;">
                                    </td>
                                @endif
                                <td align="left" valign="middle" style="font:700 18px/24px Arial,Helvetica,sans-serif;color:#203b56;word-break:break-word;overflow-wrap:anywhere;">
                                    {{ $company['name'] }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td class="mail-pad" align="left" style="padding:28px 32px 32px;font:16px/25px Arial,Helvetica,sans-serif;color:#172b3a;word-break:break-word;overflow-wrap:anywhere;">
                        <h1 class="mail-title" style="margin:0;font:700 25px/32px Arial,Helvetica,sans-serif;color:#203b56;">{{ $title }}</h1>
                        @if(filled($intro))
                            <p style="margin:18px 0 0;">{!! nl2br(e($intro), false) !!}</p>
                        @endif
                        @if($summary)
                            <table width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eff5fb"
                                style="margin-top:20px;width:100%;table-layout:fixed;border:1px solid #d6e4f1;border-radius:8px;">
                                @foreach($summary as $label => $value)
                                    <tr>
                                        <th scope="row" width="40%" align="left" valign="top"
                                            style="padding:10px 14px;font:14px/20px Arial,Helvetica,sans-serif;color:#405c79;@unless($loop->first)border-top:1px solid #d6e4f1;@endunless">{{ $label }}</th>
                                        <td align="right" valign="top"
                                            style="padding:10px 14px;font:700 14px/20px Arial,Helvetica,sans-serif;color:#203b56;@unless($loop->first)border-top:1px solid #d6e4f1;@endunless">{{ $value }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                        @if($parts)
                            <table role="presentation" class="mail-action" cellpadding="0" cellspacing="0" border="0" style="margin-top:22px;max-width:100%;">
                                <tr>
                                    <td align="center" bgcolor="#203b56" style="border-radius:7px;mso-padding-alt:14px 24px;">
                                        <a @unless($preview)href="{{ $url }}"@endunless
                                            style="display:block;padding:14px 24px;font:700 16px/21px Arial,Helvetica,sans-serif;color:#ffffff;text-decoration:none;">{{ $action }}</a>
                                    </td>
                                </tr>
                            </table>
                            @if(count($parts) > 1 || filled($parts[0]))
                                <p style="margin:20px 0 0;">@foreach($parts as $part)@unless($loop->first)<a @unless($preview)href="{{ $url }}"@endunless style="color:#235c8c;text-decoration:underline;">{{ $action }}</a>@endunless{!! nl2br(e($part), false) !!}@endforeach</p>
                            @endif
                        @endif
                    </td>
                </tr>
                @if($identity || $contacts)
                    <tr>
                        <td class="mail-pad" align="left" bgcolor="#f8fafc" style="padding:18px 32px;border-top:1px solid #dde4ec;border-radius:0 0 12px 12px;font:13px/20px Arial,Helvetica,sans-serif;color:#516579;word-break:break-word;overflow-wrap:anywhere;">
                            @foreach([$identity, $contacts] as $line)
                                @if($line)
                                    <p style="margin:0;@if($loop->first)font-weight:700;color:#344c63;@endif">
                                        @foreach($line as $detail)
                                            @unless($loop->first)<span class="mail-separator"> · </span>@endunless
                                            <span class="mail-contact" style="display:inline-block;max-width:100%;">{{ $detail }}</span>
                                        @endforeach
                                    </p>
                                @endif
                            @endforeach
                        </td>
                    </tr>
                @endif
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td>
    </tr>
</table>
</body>
</html>
