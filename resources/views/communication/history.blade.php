@php($root=url('admin/communication'))
@php($owner=\App\Communication\Hub::admin())
@extends('communication.layout')
@section('heading',$filters['category']??match($filters['state']??''){'Draft'=>'Drafts','scheduled'=>'Scheduled emails','sent'=>'Sent emails',default=>'Delivery logs'})
@section('mailbody')
<div class="between"><div class="smallgrid">@foreach(\App\Communication\Hub::categories() as $cat)<a class="pill" href="{{$root}}/history?category={{$cat}}">{{$cat}}</a>@endforeach</div>
@if(!empty($filters['category']))<a href="{{$root}}/compose?category={{$filters['category']}}">Compose in {{$filters['category']}} →</a>@endif</div>
<div class="panel">
<form class="row wraprow" method="get">
@if(request('target'))<input type="hidden" name="target" value="{{request('target')}}">@endif
<input type="search" style="flex:1;min-width:min(215px,100%)" name="q" value="{{request('q')}}" placeholder="Search address, subject or message ID" aria-label="Search email">
@foreach(['category'=>array_combine(\App\Communication\Hub::categories(),\App\Communication\Hub::categories()),'state'=>['Draft'=>'Draft','scheduled'=>'All pending','Scheduled'=>'Scheduled','Queued'=>'Queued','Sending'=>'Sending','sent'=>'All sent','Sent'=>'Sent','Failed'=>'Failed','Delivered'=>'Delivered','Bounced'=>'Bounced'],'sender'=>\App\Communication\Hub::senders()->pluck('name','code')] as $k=>$options)
<select name="{{$k}}" aria-label="Filter by {{$k}}"><option value="">Any {{$k}}</option>@foreach($options as $key=>$v)<option value="{{$key}}" @selected(request($k)===$key)>{{$v}}</option>@endforeach</select>@endforeach
<button class="btn">Filter</button><a href="{{$root}}/history">Clear</a>
</form>
<div class="mt"><small>{{$rows->total()}} messages · {{config('app.timezone')}}</small>@include('communication.rows')</div>{{$rows->links()}}</div>
@if(!request()->hasAny(['category','state','sender','target','q']))
<div class="panel"><h2>Recent delivery activity</h2>@forelse($events as $e)<div class="between line event"><div>@if($e->message_id)<a href="{{$root}}/messages/{{$e->message_id}}">#{{$e->message_id}}</a> · @endif{{$e->event}} <small>{{$e->detail}}</small></div><small>{{$e->created_at}}</small></div>@empty<p>No activity recorded.</p>@endforelse</div>@endif
@endsection
