@extends('base')
@section('title',$c?'Credential details':'Create credential')
@section('content')
@php($values=$d)
<div class="heading"><div><h1>{{$c?$d['name']:'Create credential'}}</h1><p>{{$c?($c->number??'ID pending').' · Revision '.$c->revision:'Prepare a private draft for review.'}}</p></div><a class="btn" href="{{request()->getBasePath()}}/admin/credentials">All credentials</a></div>
@can('prepare')
<form id="wizard" data-signers="{{json_encode($signatures->pluck('designation','id'))}}" method="post" action="{{request()->getBasePath()}}/admin/draft{{$c?'/'.$c->id:''}}" enctype="multipart/form-data" data-start="{{request()->boolean('review')&&!$errors->any()?4:0}}">
@csrf<input type="hidden" name="revision" value="{{$c?->revision}}">
<div class="steps">@foreach(['Recipient','Experience','Projects','Content','Review'] as $step)<button class="step" type="button"><b>{{$loop->iteration}}</b>{{$step}}</button>@endforeach</div>
<div class="split wizardbody">
<section class="panel stack">
<div data-page class="stack"><h2>Recipient information</h2>
<label>Recipient profile<select name="recipient_id"><option value="">New recipient</option>@foreach($recipients as $p)<option value="{{$p->id}}" data-person="{{json_encode($p)}}" @selected(old('recipient_id',$d['recipient_id']??null)==$p->id)>{{$p->name}} · {{$p->email??'No email'}}</option>@endforeach</select></label>
<p>Edits also update the recipient profile. Issued copies keep their original details.</p>
<div class="fields">
@include('fields',['spec'=>['type_id'=>['Credential category',$types,true],'name'=>['Full name','text',true],'email'=>['Email','email'],'designation'=>['Designation','textarea'],'reference'=>'Student or employee ID','college'=>'College or university','department'=>'Academic department','photo'=>['Private photograph','file']]])
</div></div>
<div data-page class="stack"><h2>Internship or employment</h2>
<div class="fields">
@include('fields',['spec'=>['position'=>'Internship or job title','unit'=>'Company department','start'=>['Start date','date'],'end'=>['End date','date'],'mode'=>['Mode',['Remote'=>'Remote','On-site'=>'On-site','Hybrid'=>'Hybrid']],'contract'=>'Employment or internship type','supervisor'=>'Supervisor','status'=>['Completion status',array_combine($opts=['Unconfirmed','Completed','In progress','Offered','Recognized'],$opts)]]])
</div><output id="duration"></output>
<datalist id="units">@foreach(DB::table('departments')->orderBy('name')->pluck('name') as $n)<option value="{{$n}}"></option>@endforeach</datalist></div>
<div data-page class="stack"><h2>Projects and responsibilities</h2>
<p>Projects are private until you choose Public. Each public project needs a confirmed status.</p>
<div class="stack" id="projects">
@foreach(old('projects',$d['projects']??[]) as $idx=>$project)@include('project')@endforeach
</div>
<template id="newproject">@include('project',['idx'=>'INDEX','project'=>[]])</template>
<datalist id="library">@foreach(DB::table('projects')->orderBy('name')->pluck('name') as $n)<option value="{{$n}}"></option>@endforeach</datalist>
<datalist id="skills">@foreach(DB::table('skills')->orderBy('name')->pluck('name') as $n)<option value="{{$n}}"></option>@endforeach</datalist>
<button class="btn" type="button" data-add=""><i data-lucide="plus"></i>Add project</button>
</div>
<div data-page class="stack"><h2>Certificate content</h2>
<div class="fields">
@include('fields',['spec'=>['title'=>['Certificate title','text',true],'number'=>'ID · leave blank for a random number','description'=>['Certificate description','textarea'],'achievement'=>['Achievement statement','textarea'],'message'=>['Personal message or future wishes','textarea'],'issue_date'=>['Issue date','date'],'expires'=>['Expiration (optional)','date'],'template_id'=>['Template',$templates,true],'signature_id'=>['Signatory',$signatures->mapWithKeys(fn($s)=>[$s->id=>$s->name.($s->active?'':' · inactive')])],'signature_title'=>'Signature designation']])
</div>
@if(!$signatures->where('active',true)->count())<p class="notice">A super admin must activate an authorized signature before issuance.</p>@endif
</div>
<div data-page class="stack"><h2>Review the certificate</h2>
<div id="reviewFields"></div>
<p>Confirm the dates, spelling, visible projects and signatory. Save your draft to refresh the public preview and download proofs. Use Preview with QR to see the print layout. Only a signature administrator can see the signature on a private draft proof.</p>
</div>
<div class="row between actions"><button class="btn" type="button" id="prev">Back</button><button class="btn" type="submit">{{$c&& !$c->pending?'Save correction draft':'Save draft'}}</button><button class="btn primary" type="button" id="next">Continue <i data-lucide="arrow-right"></i></button></div>
</section>
<section class="panel stack proof"><div class="between"><h2>Live preview</h2><span class="tag">Draft</span></div>
<div class="artboard"><img alt="Draft certificate" id="live" hidden><span id="previewState" role="status">Enter the recipient’s name to start the preview.</span></div>
@if($c)<div class="row wraprow"><a class="btn" target="_blank" rel="noopener" href="{{request()->getBasePath()}}/admin/proof/{{$c->id}}/demo"><i data-lucide="qr-code"></i>Preview with QR</a><a class="btn" href="{{request()->getBasePath()}}/admin/proof/{{$c->id}}/pdf">Draft PDF</a><a class="btn" href="{{request()->getBasePath()}}/admin/proof/{{$c->id}}/png">Draft PNG</a><a href="{{request()->getBasePath()}}/admin/proof/{{$c->id}}/public" target="_blank">Public preview ↗</a></div><small>The QR preview uses the last saved draft and shows a demo message when scanned. A verification link is created only on approval.</small>@endif
</section></div></form>
@if($c)<section class="panel stack mt-5" id="approval"><div class="between"><h2>Saved draft · revision {{$c->revision}}</h2>
<form method="post" action="{{request()->getBasePath()}}/admin/mail/{{$c->id}}">@csrf<button name="kind" value="test" class="btn">@can('module-communication')Test sending account @else Send test to my email @endcan</button></form></div>
@can('issue')
@if($c->pending)<form class="stack" action="{{request()->getBasePath()}}/admin/approve/{{$c->id}}" method="post" id="issue">
@csrf<input name="stamp" type="hidden" value="{{App\Support\Registry::stamp($c->draft)}}"><input type="hidden" name="revision" value="{{$c->revision}}">
<label class="check"><input type="checkbox" value="1" name="approval" required>I have verified the saved details and authorize publication of this version. {{$c->version?'This will invalidate the previous version.':''}}</label>
<label class="check"><input type="checkbox" value="1" name="notify">Email the recipient after issuance</label>
<button class="btn primary self-start">{{$c->version?'Approve and reissue':'Approve and issue'}}</button></form>
<p id="dirty" hidden>Save and review your changes to enable issuance.</p>@endif
@endcan</section>@endif
@endcan
@if($c)
<section class="panel stack mt-5"><h2>Issuance history</h2>
@forelse($c->versions as $version)
<div class="stack line"><div class="between"><div><strong>Version {{$version->version}} · {{$version->snapshot['title']}}</strong><small>{{$version->created_at}} · {{$version->snapshot['name']}}</small></div><span class="tag {{$version->validity()}}">{{$version->validity()}}</span></div>
<small>SHA-256 · {{$version->sha256}}</small>
<div class="row wraprow"><a href="{{$version->link()}}" target="_blank">View verification ↗</a>
@can('export')@foreach(['pdf','png'] as $format)<a class="btn" href="{{request()->getBasePath()}}/admin/download/{{$version->id}}/{{$format}}">{{strtoupper($format)}}</a>@endforeach @endcan</div>
@foreach($history as $h)@if($h->version_id===$version->id)<p>{{ucfirst($h->event)}} · {{$h->detail}}</p>@endif @endforeach
</div>
@empty<p>No issued versions.</p>@endforelse
@if($c->current)
@can('module-communication')
@can('issue')<a class="btn" href="{{url('admin/communication/compose').'?version_id='.$c->current->id.'&category=Credentials&template='.\App\Communication\Flow::issuedCode($c->current)}}">Compose credential email</a>@endcan
@endcan
@can('issue')<form method="post" class="row wraprow" action="{{request()->getBasePath()}}/admin/mail/{{$c->id}}">@csrf<select name="kind" aria-label="Choose email">
@foreach($c->current->validity()==='valid'?['verification','issued','reissued','internship']:($c->current->validity()==='revoked'?['revoked','verification']:['verification']) as $kind)<option value="{{$kind}}">{{ucfirst($kind)}}</option>@endforeach
</select><button class="btn">Send to recipient</button></form>@endcan
@can('revoke')
@if($c->current->state!=='revoked')<details><summary>Revoke or expire this credential</summary>
<form method="post" action="{{request()->getBasePath()}}/admin/change/{{$c->id}}" class="stack mt-4">@csrf<input name="version" type="hidden" value="{{$c->version}}">
<label>New status<select name="state"><option value="revoked">Revoked</option><option value="expired">Expired</option></select></label>
<label>Internal reason<textarea name="reason" required minlength="4"></textarea></label>
<label class="check"><input type="checkbox" name="notify" value="1">Notify recipient</label>
<label class="check"><input type="checkbox" name="confirm" value="1" required>Apply this status immediately</label>
<button class="btn danger self-start">Update status</button></form></details>@endif
@endcan
@endif
</section>@endif
@endsection
