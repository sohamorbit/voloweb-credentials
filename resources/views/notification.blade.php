<!doctype html><html><body style="background:#f6f5fa;padding:26px;font-family:Arial,sans-serif;color:#242135"><main style="max-width:540px;padding:32px;background:white;border-top:4px solid {{$s['accent']}};margin:auto">
<strong style="color:{{$s['accent']}}">{{$s['organization']}} Credentials</strong>
@if($testTo)<p>Draft preview only. This credential has not been issued.</p>@endif
<h2>{{$data['title']}}</h2><p style="line-height:1.7">{!! nl2br(e($body)) !!}</p>
<p>{{$data['name']}} · {{$data['number']??'ID pending'}}</p>
@if($url)<p><a style="display:inline-block;background:{{$s['accent']}};color:white;padding:13px 17px;border-radius:8px" href="{{$url}}">View credential</a> @if($valid && $s['downloads']) &nbsp; <a href="{{$url}}/download">Download PDF</a>@endif</p>@endif
<p>Need help? <a href="{{config('app.url')}}/contact">Contact support</a> {{$s['support']}}</p></main></body></html>
