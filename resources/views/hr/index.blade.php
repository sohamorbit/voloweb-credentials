@extends('base')
@section('title','HR workspace')
@section('content')
@push('styles')
    @vite('resources/css/hr-directory.css')
@endpush
@php($url=url('admin/hr'))
<div class="stack vw-people">
<div class="heading">
<div><h1>People</h1></div>
<div class="hr-tools">
@if($ready)
<a href="{{$url}}/team/{{$myProfile ?: 'new?account='.auth()->id()}}" class="btn"><i data-lucide="user-cog"></i>My HR profile</a>
@if($admin)<a href="{{$url}}/team/new" class="btn">Add HR profile</a>@endif
@endif
<a href="{{$url}}?add=person#add-person" class="btn primary"><i data-lucide="plus"></i>Add intern or employee</a>
</div></div>
@if(!$ready)
<section class="panel between">
<div><h2>HR team profiles</h2><p>{{$admin?'Enable profiles to add HR contacts and assign them to people.':'Ask a Super Admin to enable HR team profiles.'}}</p></div>
@if($admin)<form action="{{$url}}/team/enable" method="post">@csrf<button class="btn primary">Enable HR profiles</button></form>@endif
</section>
@endif
@if(request('add')==='person'||old('form')==='person')
<section class="stack panel" id="add-person" aria-labelledby="person-title">
<div class="between"><h2 id="person-title">Add an intern or employee</h2><a href="{{$url}}">Close</a></div>
@include('hr.editor')
</section>
@endif
<section class="panel stack hr-panel">
<div class="vw-tabline">
<nav class="hr-tabs" aria-label="Profile groups">
@foreach($tabs as $key=>$title)
<a href="{{$url}}?{{http_build_query(array_filter(['scope'=>$key,'q'=>request('q')]))}}" @if($key===$scope)aria-current="page"@endif><i data-lucide="{{['all'=>'layout-dashboard','people'=>'users','team'=>'user-cog','recipients'=>'award','staff'=>'shield-check'][$key]??'users'}}"></i>{{$title}}<span>{{$totals[$key]??0}}</span></a>
@endforeach
</nav>
<label class="vw-scope" title="Choose profile group"><i data-lucide="chevrons-up-down"></i>
<select aria-label="Choose profile group">
@foreach($tabs as $key=>$title)
<option value="{{$url}}?{{http_build_query(array_filter(['scope'=>$key,'q'=>request('q')]))}}" @selected($key===$scope)>{{$title}} ({{$totals[$key]??0}})</option>
@endforeach
</select></label>
</div>
<form class="hr-search" action="{{$url}}" method="get">
<input type="hidden" name="scope" value="{{$scope}}">
<input aria-label="Search profiles by name" name="q" maxlength="120" value="{{request('q')}}" placeholder="Search by name">
@if(in_array($scope,['all','people']))
<button class="btn vw-show-filters" type="button" aria-controls="vw-filter-set" aria-expanded="{{request()->anyFilled(['kind','phase','contact'])?'true':'false'}}"><i data-lucide="list-filter"></i>Filters</button>
<div id="vw-filter-set">
<select name="kind" aria-label="Profile type"><option value="">Profile type</option>@foreach(['Intern','Employee'] as $k)<option @selected(request('kind')===$k)>{{$k}}</option>@endforeach</select>
<select name="phase" aria-label="Stage"><option value="">All stages</option>@foreach(\App\Http\Controllers\Hr::PHASES as $k)<option @selected(request('phase')===$k)>{{$k}}</option>@endforeach</select>
@if($ready)<select name="contact" aria-label="HR contact"><option value="">HR contact</option><option value="0" @selected(request('contact')==='0')>Unassigned</option>@foreach($contacts as $key=>$name)<option value="{{$key}}" @selected(request()->integer('contact')===$key)>{{$name}} · #{{$key}}</option>@endforeach</select>@endif
</div>
@endif
<button class="btn vw-apply"><span>Filter</span><span>Search</span></button>@if(request()->anyFilled(['q','kind','phase','contact']))<a href="{{$url}}?scope={{$scope}}">Reset</a>@endif
</form>
@if($scope==='team')
@if($admin)<p>Choose an account to add its HR profile. Manage login permissions in <a href="{{url('admin/manage/users')}}">Team access</a>.</p>
@else<p>Choose My HR profile to update your work details.</p>@endif
@endif
<div>
<div aria-hidden="true" class="hr-grid hr-columns"><span>Profile</span><span>Group</span><span>Status</span></div>
@forelse($profiles as $row)
@if($row->url)<a href="{{$row->url}}" class="hr-grid" data-origin="{{$row->origin}}">@else<div class="hr-grid" data-origin="{{$row->origin}}">@endif
<div class="hr-name">
@if($row->photo)<img alt="" loading="lazy" width="39" height="39" src="{{$row->photo}}">@else<span class="avatar" aria-hidden="true">{{mb_strtoupper(mb_substr($row->name,0,1))}}</span>@endif
<div><strong>{{$row->name}}</strong><small>{{$row->subtitle}}</small>
@if($row->contact)<small>HR · {{$row->contact}}</small>@endif</div>
</div>
<span class="muted">{{['people'=>'Personnel','team'=>'HR team','recipients'=>'Credentials','staff'=>'Team access'][$row->section]}}</span>
<span class="hr-state" data-state="{{$row->status}}">{{$row->status}}</span>
@if($row->url)<i data-lucide="chevron-right"></i></a>@else</div>@endif
@empty
<div class="empty"><i data-lucide="users"></i><p>No matching profiles.</p><a href="{{$url}}">View all profiles</a></div>
@endforelse
</div>
<div class="between"><small>{{$profiles->total()}} {{Str::plural('record',$profiles->total())}}@if($scope==='all') · HR and certificate records are shown separately.@endif</small></div>
{{$profiles->links()}}
</section>
</div>
@endsection
