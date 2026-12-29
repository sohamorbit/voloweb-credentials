@extends('base')
@section('title','Modules')
@section('content')
<div class="stack" style="max-width:940px;margin-inline:auto">
  <div class="heading" style="margin-bottom:7px">
    <div><h1>Modules</h1><p>Choose the tools your team can use in Credentials.</p></div>
  </div>
  @forelse($modules as $item)
    @php($active=$item['state']==='active')
    @php($disabled=$item['state']==='disabled')
    @php($url=url('admin/modules/'.$item['key']))
    <section class="panel stack" aria-labelledby="module-{{$item['key']}}">
      <div class="between" style="gap:16px">
        <div class="row" style="gap:14px">
          <span class="avatar" style="width:48px;height:48px;border-radius:13px"><i data-lucide="{{$item['icon']}}" style="width:24px;height:24px"></i></span>
          <div>
            <h2 id="module-{{$item['key']}}" style="font-size:21px">{{$item['name']}}</h2>
            <div class="row"><span class="tag {{$active?'valid':''}}">{{ucfirst($item['state'])}}</span><small>Version {{$item['version']}}</small></div>
          </div>
        </div>
        @if($active)
          <a class="btn primary" href="{{url('admin/'.$item['key'])}}">Open {{$item['name']}} <i data-lucide="arrow-right"></i></a>
        @else
          <form method="post" action="{{$url}}/add">@csrf
            <button class="btn primary" type="submit" aria-describedby="module-{{$item['key']}}"><i data-lucide="plus"></i>{{$disabled?'Enable module':'Add module'}}</button>
          </form>
        @endif
      </div>
      <p>{{$item['description']}}</p>
      <div class="fields" style="border-block:1px solid var(--line);padding-block:22px;gap:23px 34px">
        @foreach($item['features'] as [$icon,$heading,$explanation])
          <div class="row" style="align-items:flex-start;gap:12px">
            <i data-lucide="{{$icon}}" style="color:var(--accent);margin-top:3px"></i>
            <div><h3 style="font-size:14px;margin:0 0 4px">{{$heading}}</h3><p style="font-size:13px">{{$explanation}}</p></div>
          </div>
        @endforeach
      </div>
      <div class="row" style="align-items:flex-start;gap:12px">
        <i data-lucide="lock-keyhole" style="margin-top:3px;color:var(--sub)"></i>
        <div><strong>Access for {{$item['access']}}</strong><p style="font-size:13px;margin-top:4px">
          @if($active)Review staff roles in <a href="{{url('admin/manage/users')}}">Team access</a>.
          @elseif($disabled)Enabling the module restores access to its saved records.
          @else{{$item['storage']}}@endif
        </p></div>
      </div>
      @if($active)
        <details style="border-top:1px solid var(--line);padding-top:16px">
          <summary>Disable module</summary>
          <form action="{{$url}}/disable" method="post" class="stack" style="margin-top:14px">
            @csrf
            <p>All staff will lose access to {{$item['name']}} until you enable it again. Saved files and records will stay in place.</p>
            <label class="check"><input name="confirm" type="checkbox" value="1" required> I want to disable this module for everyone.</label>
            <div><button type="submit" class="btn danger">Disable {{$item['name']}}</button></div>
          </form>
        </details>
      @endif
    </section>
  @empty
    <p class="panel">No modules are available in this installation.</p>
  @endforelse
  <div class="row" style="align-items:flex-start;gap:9px"><i data-lucide="folder" style="color:var(--sub);margin-top:1px"></i><small>To add another module, extract its compatible Credentials package in the private Credentials folder containing <strong>artisan</strong>, then refresh this page.</small></div>
</div>
@endsection
