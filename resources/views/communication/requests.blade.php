@php($root=url('admin/communication'))
@php($owner=\App\Communication\Hub::admin())
@extends('communication.layout')
@section('heading','Verification requests')
@section('mailbody')
<div class="mailGrid"><div class="stack">
<section class="panel stack"><div class="between"><h2>{{$item?'Request #'.$item->id:'New request'}}</h2>@if($item)<a href="{{$root}}/requests">New request</a>@endif</div>
<form method="post" class="stack">@csrf<input name="revision" type="hidden" value="{{$item->revision??''}}">
<fieldset class="fields" @disabled($item?->state==='Completed')>
@include('fields',['spec'=>['organization'=>['Requesting organization','text',true],'requester'=>['Requester’s name','text',true],'email'=>['Official email','email',true],'holder'=>['Credential holder','text',true],'number'=>['Certificate ID','text',true],'requested'=>['Request date','date',true],'kind'=>['Request type',array_combine(\App\Communication\Library::TYPES,\App\Communication\Library::TYPES),true],'state'=>['Status',$item?array_combine(\App\Communication\Library::STATUSES,\App\Communication\Library::STATUSES):['Pending Review'=>'Pending Review'],true],'notes'=>['Internal notes · never sent','textarea']],'values'=>$item??['state'=>'Pending Review','requested'=>today()->toDateString()]])
</fieldset>
@if($item?->state!=='Completed')@if($item)<label class="check"><input type="checkbox" name="reviewed" value="1"> I checked the requester, consent and approved records before marking this verified.</label>@endif<div><button class="btn primary">Save request</button></div>@endif</form>
</section>
@if($item&&$item->state!=='Completed')<form method="get" class="panel stack" action="{{$root}}/compose"><h2>Prepare response</h2>
<input type="hidden" name="request_id" value="{{$item->id}}"><input type="hidden" name="category" value="Verification">
<label>Response template<select name="template">@foreach(\App\Communication\Hub::templates()->where('category','Verification') as $t)<option value="{{$t->code}}">{{$t->name}}</option>@endforeach</select></label><div><button class="btn">Review response →</button></div></form>@endif
@if($item)<section class="panel"><h2>Response history</h2>@foreach($events as $e)<div class="line">{{$e->event}} @if($e->message_id)<a href="{{$root}}/messages/{{$e->message_id}}">#{{$e->message_id}}</a>@endif<small>{{$e->created_at}}</small></div>@endforeach</section>@endif
</div><section class="panel"><h2>Requests</h2>@forelse($requests as $case)<div class="line"><a href="{{$root}}/requests/{{$case->id}}">{{$case->organization}}</a><small>{{$case->number}} · {{$case->state}}</small></div>@empty<p>No verification requests yet.</p>@endforelse{{$requests->links()}}</section></div>
@endsection
