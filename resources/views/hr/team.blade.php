@extends('base')
@section('title','HR profile')
@section('content')
@push('styles')
    @vite('resources/css/hr-directory.css')
@endpush
@php($base=url('admin/hr'))
@php($info=$profile->info??[])
@php($values=$info+['name'=>$profile->name??($accounts->get($account)->name??''),'designation'=>'HR Manager','department'=>'Human Resources'])
@php($edit=$mayEdit&&(!$profile||request()->boolean('edit')||$errors->any()))
<div class="stack">
<div class="between"><a href="{{$base}}?scope=team">← HR team</a><a href="{{$base}}">All profiles</a></div>
@if($profile)
<section class="panel stack hr-panel">
<div class="between">
<div class="hr-hero">
@if(!empty($info['photo']))<img src="{{$base}}/team/{{$profile->id}}/photo" width="68" height="68" alt="">@else<span class="avatar" aria-hidden="true">{{mb_strtoupper(mb_substr($profile->name,0,1))}}</span>@endif
<div><h1>{{$profile->name}}</h1><p>{{$info['designation']}} · {{$info['department']}}</p>
<small>HR profile #{{$profile->id}} · {{$active?'Active':'Inactive'}}</small></div>
</div>
@if($mayEdit && !$edit)<a class="btn primary" href="{{$base}}/team/{{$profile->id}}?edit=1"><i data-lucide="pen-line"></i>Edit HR profile</a>@endif
</div>
@if(!$edit)
<dl class="hr-info">
<div><dt>Work email</dt><dd>{{$info['email']??'Not provided'}}</dd></div>
<div><dt>Work phone</dt><dd>{{$info['phone']??'Not provided'}}</dd></div>
@if($admin)
<div><dt>Linked staff account</dt><dd>{{$account?($accounts->get($account)->name??'Unavailable account'):'No linked account'}}</dd></div>
<div><dt>Last update</dt><dd>{{\Carbon\Carbon::parse($profile->updated_at)->format('j M Y')}}</dd></div>
@endif
</dl>
@if(!empty($info['bio']))<p class="hr-bio">{{$info['bio']}}</p>@endif
@endif
</section>
@else
<div><h1>Add HR profile</h1><p>Keep a work contact in HR. Only authorized HR staff can see the profile.</p></div>
@endif
@if($edit)
<form class="stack panel hr-panel" method="post" enctype="multipart/form-data" action="{{$base}}/team{{$profile?'/'.$profile->id:''}}">
@csrf
@if($profile)<input type="hidden" name="revision" value="{{$profile->revision}}">@endif
<h2>Contact details</h2>
<div class="fields">
@include('fields',['spec'=>['name'=>['HR name','text',true],'designation'=>['Job title','text',true],'department'=>['Department','text',true],'email'=>['Work email','email'],'phone'=>['Work phone','tel'],'photo'=>['Profile photo · JPEG or PNG, up to 4 MB','file'],'bio'=>['About this role','textarea']]])
</div>
@if(!empty($info['photo']))<label class="check"><input type="checkbox" name="remove_photo" value="1">Remove current photo</label>@endif
@if($admin)
<h2>Assignment and account</h2>
<div class="fields">
<label>Linked account
<select name="user_id">
<option value="">No linked account</option>
@if($account && !$accounts->has($account))<option value="{{$account}}" @selected((int)old('user_id',$account)===$account)>Unavailable · choose a different account or unlink</option>@endif
@foreach($accounts as $option)
<option value="{{$option->id}}" @selected((int)old('user_id',$account)===$option->id)>{{$option->name}} · {{$option->role}} #{{$option->id}}</option>
@endforeach
</select></label>
<label>Status<select name="active"><option value="1" @selected(old('active',$profile->active??1))>Active</option><option value="0" @selected(!old('active',$profile->active??1))>Inactive</option></select></label>
</div>
<label class="check"><input type="checkbox" name="sync_name" value="1">Also update the linked account’s display name</label>
<p>Linking lets this staff member edit their own work profile. It leaves their login email, password, permissions and signature unchanged. Inactive profiles keep previous assignments.</p>
@else
<p>This profile is linked to your account. Only a Super Admin can change your account name or access.</p>
@endif
<div class="hr-tools"><button class="btn primary">{{$profile?'Save HR profile':'Create HR profile'}}</button><a class="btn" href="{{$profile?$base.'/team/'.$profile->id:$base.'?scope=team'}}">Cancel</a></div>
</form>
@else
<section class="panel stack hr-panel">
<div class="between"><h2>Assigned people ({{$assigned->total()}})</h2>
<div class="hr-tools">@if($active)<a class="btn" href="{{$base}}?scope=people&amp;contact=0">View unassigned</a>@endif
@if($assigned->total())<a href="{{$base}}?scope=people&amp;contact={{$profile->id}}">Filter in directory</a>@endif</div>
</div>
<div>
@forelse($assigned as $person)
<a class="between line record" href="{{$base}}/people/{{$person->id}}"><div><strong>{{$person->name}}</strong><small>{{$person->kind}} · {{$person->phase}}</small></div><i data-lucide="chevron-right"></i></a>
@empty
<p>{{$active?'Open an intern or employee profile and select this person under HR contact.':'No people assigned.'}}</p>
@endforelse
</div>
{{$assigned->links()}}
</section>
@endif
</div>
@endsection
