@extends('base')
@section('title','Credentials')
@section('content')
<div class="heading"><div><h1>Credentials</h1><p>{{$rows->total()}} matching {{Str::plural('record',$rows->total())}}</p></div>@can('prepare')<a class="btn primary" href="{{request()->getBasePath()}}/admin/credentials/new"><i data-lucide="plus"></i>Create credential</a>@endcan</div>
<form class="row filter vw-filter"><input name="q" aria-label="Search records" placeholder="Search by name or credential ID" value="{{request()->string('q')}}"><select aria-label="Filter" name="filter"><option value="">All records</option><option value="pending" @selected(request('filter')==='pending')>Drafts</option><option value="issued" @selected(request('filter')==='issued')>Issued</option></select><button class="btn">Search</button></form>
<div class="panel vw-records">
<div class="vw-record-head" aria-hidden="true"><span>Recipient and credential</span><span>Credential ID</span><span>Status</span></div>
@forelse($rows as $c)<a class="between line record" href="{{request()->getBasePath()}}/admin/credentials/{{$c->id}}"><span class="row"><span class="avatar">{{mb_substr($c->draft['name'],0,1)}}</span><span><strong>{{$c->draft['name']}}</strong><small>{{$c->draft['title']}}</small></span></span><span>{{$c->number??'ID pending'}}</span><span class="row">@if($c->pending)<span class="tag">Draft</span>@endif @if($c->current)<span class="tag {{$c->current->validity()}}">{{$c->current->validity()}}</span>@endif<i data-lucide="chevron-right"></i></span></a>@empty<p>No matching credentials.</p>@endforelse</div>
{{$rows->links()}}
@endsection
