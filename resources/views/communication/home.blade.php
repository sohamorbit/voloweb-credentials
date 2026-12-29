@php($root=url('admin/communication'))
@php($owner=\App\Communication\Hub::admin())
@extends('communication.layout')
@section('heading','Communication Center')
@section('mailbody')
@if(!$preferences['live'])<div class="between bar"><div class="row"><i data-lucide="lock-keyhole"></i><div><strong>Live email is off</strong><small>Prepare drafts and test verified senders before enabling delivery.</small></div></div>@if($owner)<a href="{{$root}}/settings/accounts">Set up email accounts →</a>@endif</div>@endif
<div class="summary">
@foreach(['sent'=>['Sent emails',collect($counts)->only(['Sent','Delivered','Bounced'])->sum()],'Draft'=>['Drafts',$counts['Draft']??0],'scheduled'=>['Scheduled & queued',collect($counts)->only(['Scheduled','Queued','Sending'])->sum()],'Failed'=>['Failed',$counts['Failed']??0]] as $state=>[$label,$count])
<a class="panel" href="{{$root}}/history?state={{$state}}"><small>{{$label}}</small><strong>{{$count}}</strong></a>
@endforeach
</div>
@if($preferences['notify']&&(($counts['Failed']??0)+($counts['Bounced']??0)))<div class="note">Check <a href="{{$root}}/history?state=Failed">failed</a> and <a href="{{$root}}/history?state=Bounced">bounced</a> emails before resending.</div>@endif
<div class="mailGrid">
<div class="stack">
<section class="panel"><div class="between"><h2>Recent messages</h2><a href="{{$root}}/history">View all →</a></div>@include('communication.rows')</section>
<section class="panel"><div class="between"><h2>Sender identities</h2>@if($owner)<a href="{{$root}}/settings/identities">Manage →</a>@endif</div>
@foreach($senders as $s)<div class="line between"><div><strong>{{$s->name}}</strong><small>{{$s->email}}</small></div><span class="pill {{$s->tested?'Connected':''}}">{{$s->tested?'Tested':($s->verified?'Verified':'Unverified')}}</span></div>@endforeach</section>
</div>
<div class="stack"><section class="panel"><h2>Categories</h2><div class="navlist mt">
@foreach(\App\Communication\Hub::categories() as $c)<a href="{{$root}}/history?category={{$c}}">{{$c}} <i data-lucide="chevron-right"></i></a>@endforeach</div></section>
<section class="panel stack"><div class="row"><i data-lucide="clock-3"></i><h2>Mail queue</h2></div>
<p>{{$worker?'Last run on '.\Carbon\Carbon::parse($worker)->timezone(config('app.timezone'))->format('j M, H:i T'):'Waiting for the first cron run.'}}</p><small>Sent means the SMTP server accepted the message. Delivery requires confirmation from your provider.</small><a href="{{$root}}/history?state=scheduled">Check queue →</a></section></div></div>
@endsection
