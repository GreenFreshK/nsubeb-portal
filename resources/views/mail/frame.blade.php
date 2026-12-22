{{-- The look of every email (App\Mailer). Tables and styles inside the tags, because mail programs read nothing else. --}}
@php $deep = App\Branding::mix($b['forest'], '#000000', 0.22); $font = "font-family:Poppins,'Segoe UI',Arial,sans-serif"; @endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">
<title>{{ $subject }}</title>
<style>@media (max-width:620px){.card{width:100% !important;border-radius:0 !important}.in{padding:26px 20px !important}.out{padding:0 !important}}</style>
</head>
<body style="margin:0;padding:0;background-color:#eef1ec;-webkit-text-size-adjust:100%">
<div style="display:none;max-height:0;overflow:hidden;font-size:1px;color:#eef1ec">{{ $lead }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#eef1ec"><tr><td class="out" align="center" style="padding:28px 12px">
<table role="presentation" class="card" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:100%;background-color:#ffffff;border-radius:14px;overflow:hidden">
<tr><td style="background-color:{{ $b['forest'] }};padding:20px 28px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
@if($logo)<td width="72" valign="middle" style="width:72px;padding-right:16px"><img src="{{ $logo }}" width="64" height="64" alt="NSUBEB logo" style="display:block;width:64px;height:64px;border:0;border-radius:50%;background-color:#ffffff"></td>@endif
<td valign="middle" style="{{ $font }};color:#ffffff"><div style="font-family:Georgia,'Times New Roman',serif;font-size:22px;line-height:1.2;color:#ffffff">{{ $b['state'] }}</div><div style="font-size:13px;line-height:1.4;color:#e3ede7">{{ $b['board'] }}</div></td>
</tr></table></td></tr>
<tr><td height="5" style="height:5px;line-height:5px;font-size:0;background-color:{{ $b['gold'] }}">&nbsp;</td></tr>
<tr><td class="in" style="padding:34px 36px;{{ $font }};font-size:16px;line-height:1.65;color:#2b3b35;word-break:break-word">{!! $html !!}
@if($button)<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 4px"><tr><td style="border-radius:8px;background-color:{{ $b['forest'] }}"><a href="{{ $button[1] }}" style="display:inline-block;padding:14px 28px;{{ $font }};font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none">{{ $button[0] }}</a></td></tr></table>
<p style="margin:16px 0 0;font-size:13px;line-height:1.5;color:#5c6b65">If the button does not work, copy this address into your browser:<br><a href="{{ $button[1] }}" style="color:{{ $b['forest'] }};word-break:break-all">{{ $button[1] }}</a></p>@endif
</td></tr>
<tr><td class="in" style="padding:24px 36px;background-color:{{ $deep }};{{ $font }};font-size:13px;line-height:1.6;color:#d7e4dd">
@if($b['motto'])<p style="margin:0 0 12px;font-family:Georgia,'Times New Roman',serif;font-size:16px;color:{{ $b['gold'] }}">{{ $b['motto'] }}</p>@endif
<p style="margin:0 0 12px;color:#d7e4dd"><strong style="color:#ffffff">{{ $b['state'] }} {{ $b['board'] }}</strong>@if($b['address'])<br>{!! nl2br(e($b['address']), false) !!}@endif @if($b['phone'])<br>Phone: {{ $b['phone'] }}@endif</p>
<p style="margin:0 0 12px"><a href="{{ url('/') }}" style="color:#ffffff">Website</a>@foreach($b['social'] as [$name, $link]) &nbsp;&middot;&nbsp; <a href="{{ $link }}" style="color:#ffffff">{{ $name }}</a>@endforeach</p>
<p style="margin:0;padding-top:12px;border-top:1px solid #3f6657;font-size:11.5px;color:#b9cbc2">{!! nl2br(e($b['rights']), false) !!}<br>{{ $why }}<br><a href="{{ App\Branding::POWERED_URL }}" style="color:#b9cbc2;text-decoration:underline">Powered by KEMIS</a></p>
</td></tr>
</table></td></tr></table>
</body>
</html>
