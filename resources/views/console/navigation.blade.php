@php
    $user=auth()->user();
    $links=app(\App\Support\ModuleCatalog::class)->links();
    $rootPath=request()->getBasePath().'/admin';
    $sideGroups=[
        'Main'=>[['','Dashboard','layout-dashboard','view'],...$links],
        'Credentials'=>[['credentials','All credentials','award','view'],['credentials/new','Create credential','circle-plus','prepare'],['manage/recipients','Recipients','users','people'],['templates','Certificate templates','panels-top-left','design'],['bulk','Bulk issuance','file-up','batch']],
        'Library'=>[['manage/projects','Projects','folder','people'],['manage/skills','Skills','sparkles','people'],['manage/departments','Departments','building-2','people'],['manage/credential_types','Categories','tags','manage'],['manage/authorized_signatures','Authorized signatures','pen-line','sign'],['manage/email_templates','Email templates','mail','manage']],
        'Reports'=>[['analytics','Verification analytics','chart-no-axes-column','view'],['manage/support_requests','Support inbox','inbox','inbox'],['modules','Modules','panels-top-left','manage-modules']],
        'Administration'=>[['manage/users','Team access','user-cog','manage'],['manage/audit_logs','Audit logs','list-filter','audit'],['manage/email_logs','Email history','send','audit']],
    ];
    $groupIcons=['Credentials'=>'award','Library'=>'folder','Administration'=>'user-cog'];
    $navSections=[];
    foreach ($sideGroups as $group=>$items) {
        foreach($items as [$path,$label,$icon,$gate]){
            if(!$user->can($gate)) continue;
            if($path==='manage/email_templates' && $user->can('module-communication')) $path='communication/settings/templates';
            $full=rtrim('admin/'.$path,'/');
            $current=request()->is($full) || ($path==='credentials' && request()->is('admin/credentials/*') && is_numeric(request()->segment(3)))
              || ((str_starts_with($path,'manage/') || in_array($path,['templates','bulk']) || str_starts_with($gate,'module-')) && request()->is($full.'/*'));
            $navSections[$group][]=[$rootPath.($path!==''?'/'.$path:''),$label,$icon,$current];
        }
    }
    $initial=mb_strtoupper(mb_substr($user->name,0,1));
@endphp
<div x-cloak x-show="open" @click="close" class="dimmer"></div>
<aside id="vw-menu" :class="rail">
    <div class="railbrand">
        <a class="vw-wordmark" href="{{$rootPath}}" aria-label="{{$org}} Credentials home">
            @if(!$site['logo'] && !$site['dark_logo'])<span class="rail-text">{{$org}}</span>@else<img src="{{url('/brand/dark_logo')}}" alt="{{$org}}" height="34" width="144">@endif
        </a>
        <button type="button" class="icon mobile" aria-label="Close navigation" @click="close"><i data-lucide="x"></i></button>
    </div>
    <nav aria-label="Admin navigation">
    @foreach($navSections as $group=>$items)
        @if(isset($groupIcons[$group]))
        <details @if($group==='Credentials'||collect($items)->contains(fn($item)=>$item[3])) open @endif>
        <summary><i data-lucide="{{$groupIcons[$group]}}"></i>{{$group}}<i data-lucide="chevron-right"></i></summary>
        @endif
        @foreach($items as [$destination,$label,$icon,$current])
        <a href="{{$destination}}" @if($current)aria-current="page"@endif><i data-lucide="{{$icon}}"></i>{{$label}}</a>
        @endforeach
        @if(isset($groupIcons[$group]))</details>@endif
    @endforeach
    </nav>
    <div class="vw-foot">
      @can('manage')<a href="{{$rootPath}}/settings" @if(request()->is('admin/settings'))aria-current="page"@endif><i data-lucide="settings"></i>Settings</a>@endcan
      <a class="mobile" href="{{$rootPath}}/account"><i data-lucide="user-cog"></i>My account</a>
      <a class="mobile" target="_blank" rel="noopener" href="{{url('/')}}"><i data-lucide="arrow-up-right"></i>Verification portal</a>
      <form class="mobile" method="post" action="{{$rootPath}}/logout">@csrf<button><i data-lucide="log-out"></i>Sign out</button></form>
    </div>
</aside>
<header class="vw-mobile mobile">
    <button class="icon" type="button" aria-label="Open navigation" aria-controls="vw-menu" :aria-expanded="open" @click="toggle"><i data-lucide="menu"></i></button>
    @include('brand')
    <button class="icon" type="button" aria-label="Search workspace" data-vw-search>@include('console.search')</button>
    {!! $theme !!}
</header>
<nav class="vw-rail" aria-label="Workspace shortcuts">
    <button type="button" class="icon" data-vw-apps aria-label="Quick access" title="Quick access"><span class="vw-dots"></span></button>
    <a class="avatar" href="{{$rootPath}}/account" aria-label="My account" title="{{$user->name}} · {{$user->role->name}}">{{$initial}}</a>
    <button type="button" class="icon" aria-label="Search workspace" title="Search workspace (Ctrl K)" data-vw-search>@include('console.search')</button>
    @can('prepare')<a class="icon" aria-label="New credential" title="Create credential" href="{{$rootPath}}/credentials/new"><i data-lucide="circle-plus"></i></a>@endcan
    @can('module-communication')<a class="icon" aria-label="Write email" title="Compose email" href="{{$rootPath}}/communication/compose"><i data-lucide="mail"></i></a>@endcan
    {!! $theme !!}
    <a class="icon push" title="Verification portal" aria-label="Verification portal" href="{{url('/')}}" target="_blank" rel="noopener"><i data-lucide="arrow-up-right"></i></a>
    <form method="post" action="{{$rootPath}}/logout">@csrf<button class="icon" aria-label="Sign out" title="Sign out"><i data-lucide="log-out"></i></button></form>
</nav>
<dialog id="vw-apps" aria-labelledby="vw-apps-title">
  <div class="between"><h2 id="vw-apps-title">Quick access</h2><button class="icon" data-close-dialog aria-label="Close quick access"><i data-lucide="x"></i></button></div>
  <a href="{{$rootPath}}/account" class="row vw-user"><span class="avatar">{{$initial}}</span><span>{{$user->name}}<small>{{$user->role->name}}</small></span><i data-lucide="chevron-right"></i></a>
  <div class="vw-shortcuts">
  @foreach($navSections as $items)
  @foreach($items as [$destination,$label,$icon])
  <a href="{{$destination}}"><i data-lucide="{{$icon}}"></i>{{$label}}</a>
  @endforeach
  @endforeach
  @can('manage')<a href="{{$rootPath}}/settings"><i data-lucide="settings"></i>Settings</a>@endcan
  </div>
</dialog>
<dialog id="vw-find" aria-label="Search workspace">
  <form method="get" action="{{$rootPath}}">
    <div class="vw-query">@include('console.search')
      <select aria-label="Search in">
        <option value="">Navigation</option>
        @can('view')<option value="{{$rootPath}}/credentials">Credentials</option>@endcan
        @can('module-hr')<option value="{{$rootPath}}/hr">Profiles</option>@endcan
        @can('module-communication')<option value="{{$rootPath}}/communication/history">Email</option>@endcan
        @can('people')<option value="{{$rootPath}}/manage/recipients">Recipients</option>@endcan
      </select>
      <input autofocus name="q" maxlength="120" aria-label="Search term" placeholder="Find a page or action" autocomplete="off">
      <button type="submit" class="icon" aria-label="Run search"><i data-lucide="arrow-right"></i></button>
      <button type="button" class="icon" data-close-dialog aria-label="Close search"><i data-lucide="x"></i></button>
    </div>
    <div class="vw-results" aria-label="Matching pages"></div>
    <div class="vw-keys"><kbd>Enter</kbd> Open <kbd>Ctrl K</kbd> Search <kbd>Esc</kbd> Close</div>
  </form>
</dialog>
