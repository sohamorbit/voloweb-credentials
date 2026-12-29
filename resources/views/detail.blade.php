@extends('base')
@section('title','Credential verification')
@section('content')
<section class="narrow stack {{ $site['appearance'] }}">
@if($preview)<p class="note">Private preview of the saved draft. No verification link or downloadable certificate exists for this draft.</p>@endif
@php($valid=$state==='valid')
<div @class(['panel','stack','wave-proof'=>$wave??false])>
@if($wave??false)
<svg class="wave-edge" aria-hidden="true" viewBox="0 0 297 36" preserveAspectRatio="none">
 <defs><linearGradient id="waveEdge"><stop stop-color="#d7c7ff"/><stop offset=".56" stop-color="var(--brand)"/><stop offset="1" stop-color="#4714c7"/></linearGradient></defs>
 <path d="M0 0H297V36C254 3 213 2 151 12S55 42 0 23Z" fill="#c9b6ff"/>
 <path d="M0 0H297V22C251 -7 210 -1 155 10S54 42 0 22Z" fill="#966aff"/>
 <path d="M0 0H297V8C258 -6 212 -6 153 9.5S50 40 0 21Z" fill="url(#waveEdge)"/>
</svg>
@endif
<div class="row"><span class="medal {{$valid?'valid':($preview?'':'invalid')}}"><i data-lucide="{{$valid?'badge-check':($preview?'file-text':'circle-alert')}}"></i></span><h1>{{['preview'=>'Draft preview','valid'=>'Verified and valid','revoked'=>'Credential revoked','expired'=>'Credential expired','superseded'=>'Credential replaced','not found'=>'Credential not found'][$state]}}</h1></div>
@if($state==='not found')<p>Check the ID and details on the original document or scan its QR code. Unissued drafts cannot be verified.</p>
@if(request()->isMethod('post'))
<form action="{{request()->getBasePath()}}/verify" method="post" class="stack">@csrf
<label>Certificate ID<input name="number" value="{{request()->string('number')}}" maxlength="55" required></label>
@if($site['surname'])<label>Recipient’s last name<input name="surname" value="{{request()->string('surname')}}" maxlength="150" required></label>@endif
<button class="btn primary">Try again</button></form>
@endif
<a href="{{request()->getBasePath()}}/verify#scan">Scan a QR code</a>
@else
@if(!$valid&&!$preview)<p>This copy is no longer valid. Contact the issuer for assistance.</p>@endif
<div><h2>{{$d['name']}}</h2><p>{{$d['title']}}</p></div>
<dl class="fields">@foreach(['Issued by'=>$d['organization'],'Credential ID'=>$d['number']??'Pending','Designation'=>$d['designation']??null,'Department'=>$d['unit']??null,'Issue date'=>$d['issue_date']??null,'Expires'=>$d['expires']??null,'Duration'=>App\Support\Portal::formatDuration($d['start']??null,$d['end']??null),'Authorized signatory'=>trim(($d['signer']??'').' · '.($d['signature_title']??''),' ·')] as $label=>$value)
@if($value)<div><dt>{{$label}}</dt><dd>{{$value}}</dd></div>@endif
@endforeach</dl>
@if($valid)
<div class="row wraprow">
@if($site['downloads'])<a class="btn primary" href="{{$url}}/download"><i data-lucide="download"></i>Download certificate</a>@endif
<a class="btn" target="_blank" rel="noopener noreferrer" href="{{$linkedin}}">Add to LinkedIn <i data-lucide="arrow-up-right"></i></a>
<button type="button" class="btn" data-share="{{$url}}"><i data-lucide="share-2"></i>Share credential</button></div>
<div class="row wraprow"><a href="https://www.linkedin.com/sharing/share-offsite/?url={{rawurlencode($url)}}" rel="noreferrer">Share on LinkedIn</a><a href="https://wa.me/?text={{rawurlencode($url)}}" rel="noreferrer">WhatsApp</a></div>
@endif
@endif</div>
@if(($valid||$preview)&&!empty($projects))<h2>Projects and skills</h2>
@foreach($projects as $p)<article class="panel stack"><h3>{{$p['name']}}</h3>
@foreach(['description'=>'Description','role'=>'Role','responsibilities'=>'Responsibilities','tools'=>'Technologies','skills'=>'Skills','status'=>'Status','start'=>'From','end'=>'To'] as $field=>$label)@if(!empty($p[$field]))<div><small>{{$label}}</small><p class="whitespace-pre-line">{{$p[$field]}}</p></div>@endif @endforeach
@if(!empty($p['url']))<a href="{{$p['url']}}" target="_blank" rel="noreferrer">Visit project ↗</a>@endif</article>@endforeach
@endif
<p>This page verifies issuance by {{$org}} and does not represent government accreditation.</p>
<div class="between"><a href="{{request()->getBasePath()}}/">Verify another credential</a><a href="{{request()->getBasePath()}}/report">Report a credential</a></div>
</section>
@endsection
