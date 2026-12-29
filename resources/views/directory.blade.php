@extends('base')
@section('title',$heading)
@section('content')
@php $base=request()->getBasePath().'/admin/manage/'.$table; @endphp
@php $users=$table==='users'; @endphp
@php $email=$table==='email_templates'; @endphp
@php $sign=$table==='authorized_signatures'; @endphp
<div class="heading"><h1>{{$heading}}</h1>@if(!$logs)<form class="row"><input placeholder="Search by name" aria-label="Search by name" name="q" value="{{request()->string('q')}}"><button class="btn">Search</button></form>@endif</div>
<div class="{{!$logs?'split directory':''}}">
<section class="panel">
@forelse($rows as $item)
@if($logs)
<div class="line stack">
@if($table==='support_requests')
<div class="between"><strong>{{$item->email}} · {{$item->number}}</strong><small>{{$item->created_at}}</small></div><p class="whitespace-pre-line">{{$item->message}}</p>
@if(!$item->closed)<form action="{{request()->getBasePath()}}/admin/resolve/{{$item->id}}" method="post">@csrf<button class="btn">Mark resolved</button></form>@else<span>Resolved</span>@endif
@else<div class="between"><strong>{{$item->event}}</strong><small>{{$item->created_at}}</small></div>
<p>{{$item->detail}} · {{$item->actor_id?('User #'.$item->actor_id):'System'}} {{$item->version_id?' · Version record #'.$item->version_id:''}}</p>
@endif</div>
@else
<div class="between line">
<div><strong>{{ucfirst($item->name)}}</strong>
<small>{{$item->email??$item->code??$item->subject??$item->designation??$item->description??''}}</small>
@if($users||$sign)<small>{{$users?$roles[$item->role_id].' · ':''}}{{$item->active?'Active':'Inactive'}}</small>@endif</div>
@if($users&&$item->id===auth()->id())<a href="{{request()->getBasePath()}}/admin/account">My account</a>@else<a href="{{$base}}/{{$item->id}}#edit" class="btn">Edit</a>@endif
</div>@endif
@empty<div class="empty"><i data-lucide="folder"></i><p>No entries to show.</p></div>@endforelse
{{$rows->links()}}</section>
@if(!$logs&&(!$email||$row))
<form class="panel stack" id="edit" method="post" enctype="multipart/form-data">@csrf
<div class="between"><h2>{{$row?'Edit entry':'New entry'}}</h2>@if($row)<a href="{{$base}}">Cancel</a>@endif</div>
@php
$values=(array)$row;
$spec=['name'=>['Name','text',true]];
if($users){$spec+=['email'=>['Work email','email',true],'role_id'=>['Role',$roles,true],'password'=>[$row?'New password (leave blank to keep)':'Password · 12+ characters','password',!$row],'password_confirmation'=>['Confirm password','password',!$row],'active'=>['Active','checkbox']];}
elseif($email)$spec=['subject'=>['Subject','text',true],'body'=>['Message','textarea',true],'attach'=>['Attach PDF for valid credentials','checkbox']];
elseif($sign)$spec+=['designation'=>['Designation','text',true],'image'=>['Authorized signature (PNG or JPEG)','file'],'active'=>['Active','checkbox']];
elseif($table==='recipients')$spec+=['email'=>['Email','email'],'reference'=>'Student or employee ID','college'=>'College or university','department'=>'Department','designation'=>'Designation','photo'=>['Private photograph','file']];
else{$spec+=['description'=>['Description','textarea']];if($table==='credential_types'&&!$row)$spec+=['code'=>['Uppercase ID code (2–10 characters)','text',true],'internship'=>['Require confirmed internship dates','checkbox']];}
@endphp
@if($email)<p>Use {name}, {organization}, {title} and {number} to personalize this email.</p>@endif
@if($table==='recipients'&&$row?->photo)<img width="100" src="{{request()->getBasePath()}}/admin/photo/{{$row->id}}" alt="Private profile">@endif
@include('fields')
@if($sign)<fieldset><legend>Authorized categories</legend>@foreach($types as $id=>$name)<label class="check"><input name="categories[]" type="checkbox" value="{{$id}}" @checked(in_array($id,old('categories',json_decode($row->categories??'[]',true))))>{{$name}}</label>@endforeach</fieldset><small>A signature image represents authorization. It is not a certified digital signature.</small>@endif
<button class="btn primary">Save changes</button>
</form>
@endif</div>
@endsection
