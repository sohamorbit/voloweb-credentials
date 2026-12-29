<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive"><meta name="referrer" content="no-referrer">
<title>Private offer · {{ $org }}</title>
<style>
body{--sign-accent:{{$site['accent']}}}
@font-face{font-family:Jakarta;src:url('{{asset('brand.woff2')}}') format('woff2');font-weight:100 900;font-display:swap}
</style>
@vite('resources/css/sign.css')
<script defer src="{{url('sign/pad.js')}}?v=3"></script>
</head>
<body><main @class(['small'=>$step!=='review'])>
<header><img src="{{url('brand/logo')}}" alt="{{ $org }}"><span class="tag"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>Private offer</span></header>
@if(session('ok'))<div class="note" role="status">{{session('ok')}}</div>@endif
@if($errors->any())<div class="note error" role="alert">{{$errors->first()}}</div>@endif
<section class="card top">
@if($step==='entry')
<h1>Open your invitation</h1><p id="entry-status">Checking your private link…</p>
<noscript>Enable JavaScript to open the invitation and sign electronically, or request a paper copy.</noscript>
<form method="post" id="entry" action="{{url('sign')}}">@csrf<input type="hidden" name="invitation"></form>
@elseif($step==='closed')
<h1>This link is unavailable</h1><p>Use the latest invitation in your inbox. If you still need access, contact the person who sent you the offer.</p>
@elseif($step==='code')
<h1>Verify your email</h1><p>We’ll send a one-time code to the email address on the offer. Enter it here to review your letter.</p>
@if(session('offer.challenge'))
<form method="post" action="{{url('sign/verify')}}">@csrf
<label>8-digit code<input type="text" name="otp" inputmode="numeric" autocomplete="one-time-code" minlength="8" maxlength="8" pattern="[0-9]{8}" required autofocus></label>
<button class="primary wide">Verify and review</button></form>
@endif
<form method="post" action="{{url('sign/code')}}">@csrf
<button @class(['wide','primary'=>!session('offer.challenge')])>{{session('offer.challenge')?'Send a new code':'Send verification code'}}</button></form>
@elseif($step==='review')
@php($d=$o->data)
@php($p=$d['profile'])
@php($l=$d['letter'])
<div class="line"><small>{{$o->reference}} · Version {{$o->version}}</small><span class="tag">Email verified</span></div>
<h1 style="margin-top:16px">{{$p['designation']}}</h1>
<p>{{$d['name']}} · {{$d['org']['organization']}}</p>
<div class="actions"><a href="{{url('sign/pdf')}}?view=1" target="_blank" rel="noreferrer">Open offer PDF ↗</a><a href="{{url('sign/pdf')}}">Download PDF</a></div>
<dl class="divider">
@foreach(['Engagement'=>$d['kind'].' · '.(!empty($p['end'])?\App\Support\Portal::formatDuration($p['start'],$p['end']):'Starting '.$p['start']),'Team and manager'=>$p['unit'].' / '.$p['manager'],'Work arrangement'=>$l['arrangement'],'Compensation'=>$l['compensation'],'Responsibilities'=>$l['body'],'Terms of the offer'=>$d['terms'],'Completion'=>$d['kind']==='Intern'?$d['completion']:null] as $title=>$value)
@if($value!==null)<dt>{{$title}}</dt><dd>{{$value}}</dd>@endif
@endforeach
</dl><small>Accept by {{\Carbon\Carbon::parse($l['deadline'])->format('j F Y')}} · Questions? {{$l['contact']}}</small>
</section><section class="card signing" aria-labelledby="sign-heading">
<h2 id="sign-heading">Sign your offer</h2>
<p class="muted">Review the PDF, then choose how you’d like to sign.</p>
<form method="post" enctype="multipart/form-data" id="accept" action="{{url('sign/accept')}}">@csrf
<input type="hidden" name="digest" value="{{$o->digest}}">
<fieldset class="methods">
<legend class="sr">Signature method</legend>
@foreach(['type'=>['Type name','M4 7V4h16v3M12 4v16m-4 0h8'],'upload'=>['Upload','M12 16V3m-5 5 5-5 5 5M4 14v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5'],'draw'=>['Draw','m4 15 12-12a2 2 0 0 1 3 0l2 2a2 2 0 0 1 0 3L9 20l-6 1zM14 5l5 5']] as $id=>[$label,$icon])
<label><input type="radio" name="signature_method" value="{{$id}}" @checked($id==='type') autocomplete="off" aria-controls="panel-{{$id}}">
<span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{$icon}}"/></svg>{{$label}}</span></label>
@endforeach
</fieldset>
<div id="panel-type" data-method="type">
<label for="typed_name">Full name</label>
<input type="text" name="typed_name" id="typed_name" maxlength="150" autocomplete="off" spellcheck="false" autocapitalize="words" aria-describedby="name-guide" required placeholder="Type your full name">
<small id="name-guide">Enter <strong id="approved-name">{{$d['name']}}</strong> as shown on the offer.</small>
<div class="signature-preview" aria-label="Signature preview">
<span id="type-preview">Your signature</span>
</div>
</div>
<div id="panel-upload" data-method="upload" hidden>
<label for="signature_image">Signature image</label>
<small id="image-guide">Use dark ink on a white or transparent background. PNG or JPG, up to 2 MB.</small>
<div class="file-area">
<input type="file" id="signature_image" name="signature_image" accept=".png,.jpg,.jpeg,image/png,image/jpeg" aria-describedby="image-guide image-status" disabled required autocomplete="off">
<img id="image-preview" alt="Your uploaded signature" hidden>
<button type="button" id="remove-image" hidden>Remove image</button>
</div>
<small id="image-status" role="status">Upload a cropped image of your signature.</small>
</div>
<div id="panel-draw" data-method="draw" hidden>
<input type="hidden" name="drawing" disabled>
<canvas id="pad" width="1000" height="350" aria-label="Draw your signature here" tabindex="0"></canvas>
<small id="pad-state" role="status">Sign with your finger, stylus or mouse.</small>
<div class="edits"><button type="button" data-edit="undo">Undo</button><button type="button" data-edit="clear">Clear</button><button type="button" data-edit="redraw">Redraw</button></div>
</div>
<label class="consent"><input type="checkbox" name="consent" value="1" required autocomplete="off">{{\App\Offers\Offers::ELECTRONIC_CONSENT}}</label>
<button class="primary wide" type="submit">Accept &amp; Sign</button>
<small class="notice">This electronic signature carries no government digital certification. For a paper copy, contact {{$l['contact']}}.</small></form>
<details class="divider"><summary class="danger">Decline Offer</summary><form method="post" action="{{url('sign/decline')}}">@csrf<input type="hidden" name="digest" value="{{$o->digest}}">
<label class="consent"><input type="checkbox" name="decline" value="1" required>I decline this offer and understand that this closes the invitation.</label><button class="danger">Confirm decline</button></form></details>
@elseif($step==='signed')
<h1>Offer signed</h1><p>Your acceptance is recorded. You don’t need to sign again.</p>
@if(($delivery ?? null)==='Sent')
<p>Our email provider accepted your signed copy for delivery.</p>
@elseif(in_array($delivery ?? null,['Sending','Queued'],true))
<p>Your signed copy is queued for delivery.</p>
@else
<p>We couldn’t confirm email delivery. Download your copy here or contact HR.</p>
@endif<a href="{{url('sign/pdf')}}" class="primary">Download signed PDF</a>
@else
<h1>Offer declined</h1><p>We recorded your decision. This invitation is now closed.</p>
@endif
</section><footer><small>{{ $org }} · Private correspondence</small></footer></main></body></html>
