@extends('base')
@section('title', ['home'=>$site['portal_title'],'verify'=>'Verify a credential','about'=>'About','privacy'=>'Privacy','report'=>'Report an invalid certificate','contact'=>'Contact support'][$page])
@section('content')
@if(in_array($page,['home','verify']))
<section class="hero layout-{{$site['portal_layout']}}"><div class="wrap hero-inner">
<div class="checkform" x-data="scanner">
<div class="kicker"><i data-lucide="shield-check"></i> {{$site['portal_label']}}</div>
<h1>{{$site['portal_title']}}</h1>
<p class="lead">@if($site['portal_intro']){{$site['portal_intro']}}@else Check a certificate issued by {{$org}} using its unique ID or the QR code printed on the document. @endif</p>
<div class="switch"><button type="button" @click="manual" :aria-pressed="entry"><i data-lucide="hash"></i>Certificate ID</button><button type="button" @click="scan" :aria-pressed="camera"><i data-lucide="scan-line"></i>Scan QR code</button></div>
<form method="post" action="{{request()->getBasePath()}}/verify" x-show="entry" class="stack">@csrf
<label>Certificate ID<input name="number" placeholder="{{$site['prefix']}}-INT-YYYY-{{str_repeat('0',$site['digits'])}}"  value="{{old('number')}}" required maxlength="55" autocapitalize="characters" autocomplete="off"></label>
@if($site['surname'])<label>Recipient’s last name<input name="surname" placeholder="As printed on the certificate" value="{{old('surname')}}" required autocomplete="family-name" maxlength="150"></label>@endif
<button class="btn primary tall">{{$site['portal_action']}} <i data-lucide="arrow-right"></i></button>
</form>
<div x-cloak x-show="camera" class="stack">
<video muted playsinline x-ref="video" aria-label="Camera preview"></video>
<p x-text="status" aria-live="polite"></p><label>Or upload a photo of the QR code<input type="file" accept="image/*" @change="file"></label><small>Scanning happens on your device.</small>
</div>
</div>
@if($site['portal_layout']==='illustrated' && $site['hero_image'])
<div class="scene custom-scene" aria-hidden="true"><img src="{{url('brand/hero_image')}}" alt=""></div>
@elseif($site['portal_layout']==='illustrated')
<div class="scene" aria-hidden="true">
<div class="orbit"></div><div class="orbit second"></div><div class="orbit third"></div>
<div class="sheet behind"></div>
<div class="sheet paper"><div class="etched"><img src="{{request()->getBasePath()}}/brand/logo" alt=""><b>Certificate</b><em></em><em></em><em></em><div class="rule"></div><span></span><i data-lucide="qr-code"></i></div></div>
<div class="rosette"><i data-lucide="badge-check"></i></div>
<span class="star a">✦</span><span class="star b">✦</span><span class="star c">✦</span>
</div>
@endif
</div></section>
@if($site['show_assurances'])<section class="wrap assurances">
@foreach([['badge-check','Check authenticity','Match the name, credential ID and dates with the original document.'],['clock-3','See current status','Find out if the certificate is valid, expired, revoked or replaced.'],['lock-keyhole','Private by design','There is no public directory. You need the credential details to verify it.']] as [$icon,$label,$copy])
<div><i data-lucide="{{$icon}}"></i><div><h3>{{$label}}</h3><p>{{$copy}}</p></div></div>
@endforeach
</section>@endif<p class="help">Need help with a certificate? <a href="{{request()->getBasePath()}}/contact">Contact support</a>@if($site['support']) · <a href="mailto:{{$site['support']}}">{{$site['support']}}</a>@endif</p>
@else
<section class="narrow prose stack"><a href="{{request()->getBasePath()}}/" class="quiet"><i data-lucide="arrow-left"></i> Back to verification</a><h1>{{trim($__env->yieldContent("title"))}}</h1>
@if($page==='about')
@if($site['portal_about'])<p style="white-space:pre-line">{{$site['portal_about']}}</p>@endif
<p>{{$org}} Credentials is the official verification service for documents issued by <a href="{{$site['website']}}">{{$org}}</a>.</p><h2>Check the original record</h2><p>Scan the QR code on your document or enter the ID and the requested details. Compare your copy with the result. A valid result confirms issuance by {{$org}} and does not represent government accreditation.</p>
<p>Contact <a href="{{request()->getBasePath()}}/contact">the credentials team</a> for a correction or <a href="{{request()->getBasePath()}}/report">report a discrepancy</a>.</p>
<p>{{$site['address']}} {{$site['registration']}}</p>
@elseif($page==='privacy')
@if($site['portal_privacy'])<p style="white-space:pre-line">{{$site['portal_privacy']}}</p>@endif
<p>{{$org}} uses information supplied by its staff to issue credentials, deliver copies and keep a history of corrections and revocations.</p><h2>What visitors can see</h2><p>Anyone with a verification link or matching lookup details can see the holder’s name, document details, status, signatory and any projects approved for display. Authorized downloads may include the signature image. Share your link only with people you trust.</p>
<p>Private contact details, profile photographs and internal notes stay in the administrative system. We record the time and result of each verification for reporting. Essential cookies maintain sessions and form security. The server may log requests, including verification URLs.</p>
<h2>Questions and corrections</h2><p>We retain issuance history to check earlier copies. Contact <a href="{{request()->getBasePath()}}/contact">support</a> to ask about access, corrections or retention. Do not include sensitive identity documents.</p>
@else
<p>{{$page==='report'?'Tell us what looks incorrect. Include the ID printed on the document.':'Send a question to the credentials team. We’ll use your email to reply.'}} @if($site['support'])<a href="mailto:{{$site['support']}}">{{$site['support']}}</a>@endif</p>
<form method="post" class="panel stack">@csrf<label>Your email<input required type="email" name="email" value="{{old('email')}}"></label>
<label>Credential ID {{$page==='contact'?'(optional)':''}}<input name="number" maxlength="55" value="{{old('number',request()->string('id'))}}" @required($page==='report')></label>
<label>Message<textarea rows="5" required name="message" minlength="10" maxlength="3000">{{old('message')}}</textarea></label><button class="btn primary">Send {{$page==='report'?'report':'message'}}</button></form>
@endif</section>
@endif
@endsection
