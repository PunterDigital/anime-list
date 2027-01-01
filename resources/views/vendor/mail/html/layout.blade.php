<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
{{-- Dark like the site in both modes: every colour is set, so a mail app has nothing to fill in. --}}
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
@media only screen and (max-width: 600px) {
.wrapper-cell {
padding: 0 12px !important;
}

.content-cell {
padding: 24px 20px 8px !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body bgcolor="#030712">

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#030712">
<tr>
<td class="wrapper-cell" align="center" bgcolor="#030712">
{{-- Outlook on Windows doesn't know max-width, so it gets a table of a fixed width. --}}
<!--[if mso]><table align="center" width="570" cellpadding="0" cellspacing="0" role="presentation"><tr><td><![endif]-->
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<tr>
<td>
<table class="card" width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#101828">
<tr>
<td class="content-cell" bgcolor="#101828">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td>
</tr>
</table>
</body>
</html>
