@extends('base')
@section('title','HR workspace')
@section('content')
@php($base=url('admin/hr'))
@php($personUrl=$base.'/people/'.$p->id)
@php($action=$base.'/'.$p->id)
@php($today=today()->toDateString())
<div class="stack vw-person">
<div><a href="{{$base}}">← All profiles</a></div>
<div class="between"><div><h1>{{$p->name}}</h1><p>{{$p->kind}} · {{$p->data['designation']}} · {{$p->data['unit']}}</p></div><div class="row wraprow">@if($assigned)<a class="btn" href="{{$base}}/team/{{$assigned->id}}"><i data-lucide="user-cog"></i>HR · {{$assigned->name}}</a>@endif<span class="tag {{$p->phase==='Active'?'valid':''}}">{{$p->phase}}</span></div></div>
<nav class="vw-tabs" aria-label="HR profile">
@foreach(\App\Http\Controllers\Hr::TABS as $key=>$label)
<a @if($tab===$key) aria-current="page" @endif class="btn {{$tab===$key?'primary':''}}" href="{{$personUrl}}/{{$key}}"><i data-lucide="{{['user-cog','file-text','calendar-days','list-filter','badge-check','users','award'][$loop->index]??'folder'}}"></i>{{$label}}</a>
@endforeach
</nav>
@can('module-communication')
<div class="row wraprow"><a class="btn" href="{{url('admin/communication/compose').'?target=hr:'.$p->id.'&category='.($p->phase==='Candidate'?'Recruitment':($p->kind==='Intern'?'Internships':'Employment'))}}"><i data-lucide="mail"></i>Compose email</a>
<a class="btn" href="{{url('admin/communication/history').'?target=hr:'.$p->id}}">Communication history</a>
<a class="btn" href="{{url('admin/communication/workflows').'?target=hr:'.$p->id}}">Workflow</a></div>
@endcan
@if($tab==='profile')
<section class="panel stack"><h2>Profile details</h2>@include('hr.editor')</section>
@elseif($tab==='documents')
@include('hr.documents')
@elseif($tab==='credentials')
<div class="panel stack"><h2>Prepare a certificate</h2>
@if($p->kind==='Employee'&&auth()->user()->role->name==='HR Manager')
<p>A Super Admin can prepare an employment experience certificate. HR Managers can prepare internship certificates.</p>
@else
<p>The credential wizard will open with this person's name, email, role, department and dates. Saving a draft will create or update their credential recipient profile. It will leave letters, agreements, attendance and evaluations in HR.</p>
<p>Review all public fields before approval. A saved draft remains private until an authorized issuer approves it.</p>
<form method="post" action="{{$action}}/draft" class="stack">@csrf<label class="check"><input type="checkbox" name="transfer" value="1" required> I authorize using these details to prepare a credential.</label><div><button class="btn primary">Open certificate wizard</button></div></form>
@endif
<a href="{{url('admin/credentials')}}">View credential records</a></div>
@else
@include('hr.entries')
@endif
</div>
@endsection
