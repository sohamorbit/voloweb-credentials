@extends('base')
@section('title','Private offer')
@section('content')
@php($base=url('admin/hr/offers/'.$o->id))
@php($url=url('admin/hr/people/'.$o->person_id.'/documents'))
@php($tz=\App\Support\Portal::settings()['timezone'])
@php($fmt=fn($date)=>\Carbon\CarbonImmutable::parse($date,'UTC')->setTimezone($tz)->format('j M Y, H:i:s T'))
@php($snapshot=$o->data)
@push('styles')
    @vite('resources/css/offer.css')
@endpush
@php($past=\App\Offers\Offers::deadline($o)->isPast())
<div class="stack offer-wrap">
<a href="{{$url}}">← Letters &amp; NDA</a>
<div class="between"><div><h1>Private offer</h1><p>{{$o->reference}} · Version {{$o->version}}</p></div><span class="tag">{{$o->state}}</span></div>
<section class="panel stack">
<div class="between"><div><h2>{{$snapshot['name']}}</h2><p>{{$snapshot['profile']['designation']}} · {{$snapshot['profile']['email']}}</p></div>
<a class="btn" href="{{url('admin/hr/'.$o->person_id.'/document/'.$o->id)}}">Download {{$o->state==='Draft'?'draft':'original'}} PDF</a></div>
<div class="fields offer-summary">
<div><strong>Accept by</strong><p>{{$snapshot['letter']['deadline']}} · 11:59 pm {{$tz}}</p></div>
<div><strong>Organization</strong><p>{{$snapshot['org']['address']}} · {{$snapshot['org']['email']}}</p></div>
@foreach(['arrangement'=>'Work arrangement','compensation'=>'Compensation','body'=>'Responsibilities'] as $k=>$label)
<div @class(['span'=>$k==='body'])><strong>{{$label}}</strong><p style="white-space:pre-line">{{$snapshot['letter'][$k]}}</p></div>
@endforeach
</div>
@if($o->state==='Signed')
<a class="btn primary" href="{{$base}}/signed">Download signed PDF</a>
@endif
</section>
@if(in_array($o->state,['Approved','Expired']) && !$o->generation && $o->approver && !$receipt && auth()->user()->allows('sign'))
@include('hr.offer-edit')
@endif
@if($o->state==='Draft')
@include('hr.offer-edit')
<section class="panel stack"><h2>Signatory approval</h2>
@if($past)
<p style="color:var(--bad)">The acceptance deadline has passed. Edit the draft and choose a new date before approval.</p>
@else
<p>Review the full PDF. Approval locks this version and adds the authorized signature. Use <strong>Send invitation</strong> in the next step to email the candidate.</p>
@if(auth()->user()->allows('sign'))
<form class="offer-confirm" action="{{$base}}/approve" method="post">@csrf
<input type="hidden" name="digest" value="{{$o->digest}}">
<input type="hidden" name="generation" value="{{$o->generation}}"><input type="hidden" name="state" value="{{$o->state}}">
<label class="check"><input type="checkbox" name="confirm" value="1" required>I reviewed these terms and authorize the authorized signature for this offer.</label>
<div><button class="btn primary">Approve offer</button></div></form>
@else<p>Ask an authorized administrator to approve this offer.</p>@endif
@endif
@include('hr.offer-senders')
</section>
@elseif(in_array($o->state,['Approved','Expired','Sent','Viewed']) && !\App\Offers\Offers::deadline($o)->isPast())
@php($canSend=collect($senders)->contains('ready',true))
@php($preferred=old('sender',$o->sender??($snapshot['kind']==='Intern'?'internships':'careers')))
<section class="panel stack"><h2>Invite to sign</h2>
@include('hr.offer-senders')
<p>Only the candidate’s saved address receives the invitation. The link expires in 72 hours or at the acceptance deadline, whichever comes first. A replacement invalidates the previous link and code.</p>
@if($o->generation)<small>Last link expiry · {{$fmt($o->expires)}}</small>@endif
<form class="stack" action="{{$base}}/invite" method="post">@csrf
<input type="hidden" name="generation" value="{{$o->generation}}"><input type="hidden" name="state" value="{{$o->state}}">
<label>Sender identity<select name="sender" required @disabled(!$canSend)>
<option value="" @selected(!is_string($preferred) || empty($senders[$preferred]['ready'])) disabled>{{$canSend?'Choose a configured sender':'Complete sender setup first'}}</option>
@foreach($senders as $code=>$sender)
<option value="{{$code}}" @disabled(!$sender['ready']) @selected($sender['ready'] && $preferred===$code)>{{$sender['label']}} · {{$sender['email']}}{{$sender['ready']?'':' · Needs setup'}}</option>
@endforeach
</select></label>
<label class="check"><input type="checkbox" name="confirm" value="1" required @disabled(!$canSend)>I approve sending the invitation and returning signed copies to the candidate and this sender’s mailbox.</label>
<div><button class="btn primary" @disabled(!$canSend)>{{$o->generation?'Resend invitation':'Send invitation'}}</button></div>
</form>
</section>
@endif
@if($receipt)
<section class="panel stack"><h2>Acceptance record</h2>
<p>{{$receipt['name']}} · {{$receipt['email']}} · Version {{$receipt['version']}}</p>
<div>Verified by email on {{$fmt($receipt['verified_at'])}}<br>Signed on {{$fmt($receipt['accepted_at'])}}</div>
<p>Signature method · {{match($receipt['signature_method'] ?? 'draw'){'type'=>'Typed name', 'upload'=>'Uploaded image', default=>'Drawn signature'} }}</p>
<blockquote>{{$receipt['consent']}}</blockquote>
<small>Approved PDF · SHA-256<br>{{$receipt['approved_sha256']}}</small>
<small>Signed PDF · SHA-256<br>{{$receipt['signed_sha256']}}</small>
<div><a class="btn" href="{{$base}}/signed?check=1">Check signed PDF</a></div>
@if($copies->contains(fn($copy)=>in_array($copy->state,['Check provider','Failed'])))
<p>Acceptance is already recorded. Check the signed PDF, then check your email provider’s log for each address before retrying a missing copy.</p>
@endif
@foreach($copies as $copy)
<div class="between line"><strong>{{ucfirst($copy->party)}} copy · {{$copy->state}}</strong>
@if(in_array($copy->state,['Check provider','Failed'])&&$copy->attempts<3)
<form class="stack" action="{{$base}}/retry" method="post">@csrf
<input type="hidden" name="generation" value="{{$o->generation}}"><input type="hidden" name="state" value="{{$o->state}}"><input type="hidden" name="party" value="{{$copy->party}}">
<label class="check"><input type="checkbox" name="confirm" value="1" required>I checked the provider and confirmed this copy was not sent.</label><button class="btn">Retry copy</button></form>
@endif</div>
@endforeach
</section>
@endif
<section class="panel stack"><h2>Offer history</h2>
@if(in_array($o->state,['Sent','Viewed']))<p>The mail server accepted this invitation. Check your provider’s delivery log for the result before resending.</p>@endif
@foreach($events as $event)
<div class="line"><div class="between"><strong>{{$event->event}}</strong><small>{{$fmt($event->created_at)}}</small></div>
<small>{{$event->name}} {{$event->detail}}</small></div>
@endforeach
</section>
@if(in_array($o->state,['Draft','Approved','Sent','Viewed','Expired']))
<details class="panel"><summary>Cancel offer</summary>
<form class="stack" action="{{$base}}/cancel" method="post">@csrf
<input type="hidden" name="digest" value="{{$o->digest}}">
<input type="hidden" name="generation" value="{{$o->generation}}"><input type="hidden" name="state" value="{{$o->state}}">
<label class="check"><input type="checkbox" name="confirm" value="1" required>I understand this closes the offer and invalidates all access links.</label>
<button class="btn">Confirm cancellation</button></form></details>
@endif
</div>
@endsection
