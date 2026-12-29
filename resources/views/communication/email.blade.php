@php
    $context = $context ?? [];
    $mode = $context['mode'] ?? 'standard';
    $accent = preg_match('/^#[a-fA-F0-9]{6}$/D', $p['accent'] ?? '') ? $p['accent'] : '#6936ea';
    $brand = $p['company_name'];
    $website = preg_match('~^https://~i', $p['website_url'] ?? '') ? $p['website_url'] : null;
    $section = $context['section'] ?? ($card ? 'Credentials' : $sender->name);
    $heading = $context['heading'] ?? $subject;
    $preheader = $context['preview'] ?? 'A message from '.$sender->name.'.';
    $validCard = $card && $card['status']==='valid';
    $logo = $context['embeddedLogo'] ?? (isset($images['logo']) ? 'cid:logo@credentials.invalid' : '');
    $button = 'display:inline-block;text-decoration:none;color:#ffffff;font-size:15px;font-weight:700;line-height:22px;padding:13px 23px;border-radius:8px;background:'.$accent;
    $subtle = 'font-size:13px;line-height:20px;color:#635f77';
    $line = '#e7e4ef';
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no,address=no,date=no">
<title>{{ $subject }}</title>
<style>
body,table,td,a{-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}
table,td{mso-table-lspace:0;mso-table-rspace:0}
img{border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic}
p{margin:0 0 16px}.copy p:last-child{margin-bottom:0}.copy a{color:{{$accent}}}.copy ul,.copy ol{padding-left:22px}
@media only screen and (max-width:540px){
 .envelope{padding:12px 8px!important}.pad{padding-left:21px!important;padding-right:21px!important}
 .headline{font-size:25px!important;line-height:31px!important}.wordmark{width:121px!important}
 .label{font-size:11px!important}
 .box{padding:15px!important}.cta{width:100%!important}.cta a{display:block!important;text-align:center!important}
 .otp{font-size:26px!important;letter-spacing:4px!important}.foot{padding:18px 16px!important}
}
</style>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f9;color:#201b36;font-family:Arial,Helvetica,sans-serif">
<div style="display:none!important;font-size:1px;line-height:1px;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all">{{ $preheader }}{{ str_repeat("\u{200C}\u{00A0}", 60) }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f4f9">
<tr><td class="envelope" align="center" style="padding:32px 14px">
<!--[if mso]><table role="presentation" border="0" cellpadding="0" cellspacing="0" width="608"><tr><td><![endif]-->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:608px;table-layout:fixed;background:#ffffff;border:1px solid {{$line}};border-top:none;border-radius:16px;border-spacing:0" bgcolor="#ffffff">
<tr><td class="pad" style="padding:25px 36px 23px;border-bottom:1px solid {{$line}};border-top:3px solid {{$accent}};border-radius:15px 15px 0 0">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
<tr><td style="font:bold 23px Arial,sans-serif;color:{{$accent}}">
@if($logo)
<img class="wordmark" width="150" style="display:block;width:150px;max-width:100%;height:auto" src="{{$logo}}" alt="{{$brand}}">
@else
{{$brand}}
@endif
</td><td align="right" width="45%" class="label" style="font:600 13px/18px Arial,sans-serif;color:#625b77;word-wrap:break-word">{{$section}}</td></tr>
</table></td></tr>
<tr><td class="pad" align="left" style="padding:30px 36px 32px;font:16px/25px Arial,Helvetica,sans-serif;overflow-wrap:anywhere;word-wrap:break-word">
@if(!empty($context['draft']))
<p style="font-size:13px;font-weight:bold;color:#8c4c05;background:#fff5db;padding:9px 12px;border-radius:6px">Draft preview only. This credential has not been issued.</p>
@endif
@if(!empty($context['label']))
<div style="color:{{$accent}};font:bold 11px/17px Arial,sans-serif;letter-spacing:1.3px;text-transform:uppercase;margin:0 0 9px">{{$context['label']}}</div>
@endif
<h1 class="headline" style="margin:0 0 20px;font:bold 29px/36px Arial,Helvetica,sans-serif;letter-spacing:-0.8px;color:#1e1932">{{$heading}}</h1>
<div class="copy" style="font:16px/25px Arial,Helvetica,sans-serif;color:#433e55;overflow-wrap:anywhere">{!! $body !!}</div>

@if($mode === 'otp' || $mode === 'mailbox')
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:22px 0">
<tr><td align="center" style="background:#f5f2ff;border:1px solid #e4dafa;border-radius:10px;padding:19px 6px 16px">
<div class="otp" dir="ltr" style="font:bold 34px/42px 'Courier New',monospace;letter-spacing:7px;color:#33205e">{{$context['code']}}</div>
<div style="{{$subtle}};margin-top:3px">Expires in 10 minutes</div>
</td></tr></table>
<p style="{{$subtle}};margin:0">Keep this code private. If you didn’t request it, ignore this email.</p>
@elseif($mode === 'invitation' || $mode === 'signed' || $card)
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:22px 0 0;table-layout:fixed">
<tr><td class="box" style="padding:19px 20px;background:#f8f7fc;border-radius:10px;border:1px solid {{$line}};overflow-wrap:anywhere">
@if($card)
@if(!empty($card['status']))
@php($statusColor = $validCard ? '#106746' : ($card['status'] === 'revoked' ? '#a72c42' : '#875012'))
<div style="color:{{$statusColor}};font:bold 12px/18px Arial,sans-serif;letter-spacing:0.5px;text-transform:uppercase">{{ucfirst($card['status'])}} credential</div>
@endif
<div style="margin:5px 0 2px;font:bold 18px/24px Arial,sans-serif;color:#211b36">{{$card['title']}}</div>
<div style="font:15px/22px Arial,sans-serif;color:#4c4660">{{$card['name']}}</div>
<div style="{{$subtle}};border-top:1px solid {{$line}};padding-top:10px;margin-top:13px">Credential ID &nbsp; <strong style="color:#2b2346">{{$card['id']}}</strong></div>
@if(!empty($card['date']))<div style="{{$subtle}};padding-top:3px">Issued on {{ $card['date'] }}</div>@endif
@else
<div style="font:bold 16px/23px Arial,sans-serif;color:#211b36">{{ $context['role'] }}</div>
<div style="{{$subtle}};margin-top:6px">Reference &nbsp; <strong style="color:#37314c">{{ $context['reference'] }}</strong></div>
@if($mode==='invitation')
<div style="{{$subtle}};margin-top:4px">Link expires &nbsp; <strong style="color:#37314c">{{$context['expiry']}}</strong></div>
@else
<div style="color:#11664b;font:bold 13px/20px Arial,sans-serif;margin-top:6px">Signed PDF attached</div>
@endif
@endif
</td></tr></table>
@php($actionUrl = $mode==='invitation' ? $context['url'] : ($card['url'] ?? null))
@if($actionUrl)
<table role="presentation" border="0" cellpadding="0" cellspacing="0" class="cta" style="margin-top:24px">
<tr><td align="center" bgcolor="{{$accent}}" style="border-radius:8px;mso-padding-alt:13px 23px">
<a href="{{$actionUrl}}" style="{{$button}}">{{$mode==='invitation'?'Review your offer':($validCard?'View certificate':'View credential status')}}</a>
</td></tr></table>
@endif
@if($mode==='invitation')
<p style="{{$subtle}};margin:15px 0 0">This link is private. Please don’t forward it. If you weren’t expecting this offer, reply to this email.</p>
@elseif($card)
@if($validCard && ($card['download'] || $card['linkedin']))
<div style="font:14px/23px Arial,sans-serif;margin-top:14px">
@if($card['download'])<a style="color:{{$accent}};font-weight:bold" href="{{$card['url']}}/download">Download PDF</a>@endif
@if($card['linkedin'])@if($card['download']) &nbsp; · &nbsp; @endif<a href="{{$card['linkedin']}}" style="color:{{$accent}};font-weight:bold">Add to LinkedIn</a>@endif
</div>
@endif
@if(!empty($card['url']))<p style="{{$subtle}};font-size:12px;line-height:18px;margin:16px 0 0">Verification link<br><a href="{{$card['url']}}" style="word-break:break-all;overflow-wrap:anywhere;color:#605778">{{$card['url']}}</a></p>@endif
@endif
@endif

@if(isset($images['signature']))<img src="cid:signature@credentials.invalid" alt="{{$p['signatory']}}" style="display:block;max-width:150px;height:auto;margin-top:22px" width="150">@endif
@if(trim($signature)!=='')
<div style="margin:23px 0 0;padding-left:14px;border-left:3px solid #ded4fc;font:14px/21px Arial,sans-serif;color:#514b65">{!! nl2br(e($signature)) !!}</div>
@endif
</td></tr>
<tr><td class="pad" style="border-top:1px solid {{$line}};padding:18px 36px 21px;font:14px/21px Arial,sans-serif;color:#58526a">
Need help? @if(!empty($p['support']))<a style="color:{{$accent}};font-weight:bold" href="mailto:{{$p['support']}}">{{$p['support']}}</a>@else Reply to this email.@endif
@if(!empty($p['phone'])) &nbsp; · &nbsp; {{$p['phone']}}@endif
</td></tr></table>
<!--[if mso]></td></tr></table><![endif]-->
<div class="foot" style="max-width:558px;font:12px/19px Arial,sans-serif;color:#6c667d;text-align:center;padding:20px 10px 0;overflow-wrap:anywhere">
<strong>{{$brand}}</strong>@if($website) &nbsp; · &nbsp; <a href="{{$website}}" style="color:#58516b">{{parse_url($website,PHP_URL_HOST)}}</a>@endif
@if(!empty($p['company_address']))<br>{{$p['company_address']}}@endif
@if(!empty($p['udyam']))<br>Udyam · {{$p['udyam']}}@endif
@if(!empty($p['footer']))<br>{!! nl2br(e($p['footer'])) !!}@endif
</div>
</td></tr></table>
</body></html>
