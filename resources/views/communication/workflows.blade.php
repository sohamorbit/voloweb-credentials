@php($root=url('admin/communication'))
@php($owner=\App\Communication\Hub::admin())
@extends('communication.layout')
@section('heading','Workflows')
@section('mailbody')
@if($owner)<div class="between bar"><span>Choose the events that prepare messages for your team.</span><a href="{{$root}}/settings/automation">Manage automation →</a></div>@endif
@if(auth()->user()->can('hr'))
<form method="post" class="panel stack">@csrf<input type="hidden" name="nonce" value="{{\Illuminate\Support\Str::uuid()}}">
<h2>Record a communication step</h2><p>Select an existing profile. Enabled routine events may send automatically. Decisions and official letters stay in drafts until approved.</p>
<div class="fields">@include('fields',['values'=>['target'=>request('target')],'spec'=>['target'=>['HR profile',$people,true],'template'=>['Step',\App\Communication\Hub::templates()->whereIn('category',['Recruitment','Internships','Employment'])->pluck('name','code')->all(),true],'interview_time'=>'Interview date, time and zone','interview_location'=>'Interview link or venue','task_name'=>'Assignment','instructions'=>['Instructions or approved text','textarea']]])</div>
<div><button class="btn primary">Record step and prepare email</button></div></form>
@endif
<section class="panel"><h2>Review paths</h2>
@foreach(\App\Communication\Library::WORKFLOWS as $cat=>$codes)
@if(in_array($cat,\App\Communication\Hub::categories()))
<div class="line"><h3>{{$cat}}</h3><p>{{match($cat){'Credentials'=>'Draft → Approval → Issue and generate PDF → Review email → Verification','Verification'=>'Record request → Review → Verify records → Approve response → Send → Close',default=>\App\Communication\Hub::templates()->only($codes)->sortBy(fn($t)=>array_search($t->code,$codes))->pluck('name')->implode(' → ')} }}</p>
@if($cat==='Credentials')<a href="{{url('admin/credentials')}}">Open credentials →</a>@elseif($cat==='Verification')<a href="{{$root}}/requests">Open requests →</a>@endif</div>
@endif
@endforeach</section>
<section class="panel"><h2>Workflow activity</h2>@forelse($steps as $step)<div class="line between"><div>{{$step->template}} · {{$step->result}}<small>{{$step->created_at}} · {{$step->target}}</small></div>@if($step->message_id)<a href="{{$root}}/messages/{{$step->message_id}}">Open message →</a>@endif</div>@empty<p>Workflow activity will appear here.</p>@endforelse</section>
@endsection
