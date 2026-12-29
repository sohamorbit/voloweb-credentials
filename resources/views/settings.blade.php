@extends('base')
@section('title','Settings')
@section('content')
<div class="vw-preferences vw-org"><nav class="vw-settingslinks" aria-label="Settings sections">
<h2>Settings</h2>
@foreach(['Organization','Brand and homepage','Issuance','Verification and privacy','Authenticated SMTP'] as $i=>$section)
<a href="#settings-{{$i}}" @if($i===0)aria-current="location"@endif>{{$section}}</a>
@endforeach
<a href="{{url('admin/account')}}">Account security</a>
@can('module-communication')<a href="{{url('admin/communication/settings')}}">Email settings</a>@endcan
</nav><div class="vw-pref-content">
<div class="heading"><h1>Organization settings</h1><a href="{{request()->getBasePath()}}/admin/account">Account security</a></div>
@can('module-communication')<div class="note">For outgoing correspondence use <a href="{{url('admin/communication/settings')}}">Communication Center settings</a>. The SMTP account here is used for password resets and legacy notifications when the module is disabled.</div>@endcan
<form method="post"  enctype="multipart/form-data" class="stack">@csrf
@foreach([
'Organization'=>['organization'=>'Organization name','website'=>['Official website','url'],'support'=>['Support email','email'],'timezone'=>'Timezone','address'=>['Company address','textarea'],'registration'=>'Registration information'],
'Brand and homepage'=>[
'logo'=>['Primary logo · PNG or JPG','file'],'dark_logo'=>['Logo for dark backgrounds','file'],'favicon'=>['Browser icon','file'],'hero_image'=>['Homepage artwork · optional','file'],
'accent'=>['Brand colour','color',true],'theme_mode'=>['Default colour mode',['system'=>'Use device setting','light'=>'Light','dark'=>'Dark'],true],
'portal_layout'=>['Homepage layout',['illustrated'=>'Artwork beside search','centered'=>'Centered search'],true],
'portal_label'=>['Label above heading','text',true],'portal_title'=>['Homepage heading','text',true],
'portal_intro'=>['Welcome text · leave blank for the default','textarea'],'portal_action'=>['Verification button','text',true],
'portal_footer'=>'Footer text','show_assurances'=>['Show verification guidance','checkbox'],
'portal_about'=>['Additional About text','textarea'],'portal_privacy'=>['Additional privacy information','textarea']],
'Issuance'=>['prefix'=>'Credential and HR document prefix','digits'=>['Random ID digits · 4 to 9','number'],'template_id'=>['Default template',$templates,true],'signature_id'=>['Default signatory',$signatures]],
'Verification and privacy'=>['appearance'=>['Details page',['standard'=>'Standard','compact'=>'Compact'],true],'surname'=>['Require last name for ID searches','checkbox'],'show_projects'=>['Display approved public projects','checkbox'],'downloads'=>['Allow PDF downloads for valid credentials','checkbox']],
'Authenticated SMTP'=>['smtp_host'=>'SMTP hostname','smtp_port'=>['Port','number'],'smtp_security'=>['Encryption',['tls'=>'STARTTLS','ssl'=>'Implicit TLS'],true],'sender'=>['Verified sender address','email'],'smtp_user'=>'Username','smtp_pass'=>['Password (blank keeps current)','password'],'clear_mail'=>['Remove saved SMTP password','checkbox']]
] as $group=>$spec)
<section id="settings-{{$loop->index}}" class="panel stack"><h2>{{$group}}</h2>
@if($group==='Verification and privacy')<p>Keep the last name check on to limit guesses of credential IDs. Downloads include the authorized signature.</p>@endif
@if($group==='Brand and homepage')
<p>Upload your own artwork and choose how visitors see the verification portal. Changes take effect when you save.</p>
<div class="brand-assets">
@foreach(['logo'=>'Primary','dark_logo'=>'Dark surface','favicon'=>'Browser icon','hero_image'=>'Homepage artwork'] as $field=>$label)
<div><span @class(['brand-sample','on-dark'=>$field==='dark_logo'])>@if($field==='hero_image' && !$data[$field])<i data-lucide="badge-check"></i>@endif<img data-sample="{{$field}}" @if($field==='hero_image' && !$data[$field]) hidden @else src="{{url('brand/'.$field)}}" @endif alt="{{$label}} preview"></span>
@if(!empty($data[$field]))<label class="check"><input type="checkbox" name="remove_{{$field}}" value="1">Remove {{$label}}</label>@else<small data-filename="{{$field}}">{{$label}} · default</small>@endif</div>
@endforeach
</div>
<div class="portal-sample" data-studio aria-label="Homepage text and colour preview">
<small data-copy="portal_label"></small><h3 data-copy="portal_title"></h3><p data-copy="portal_intro"></p><span data-copy="portal_action"></span>
</div>
<div class="brand-swatches" role="group" aria-label="Brand colour presets">
@foreach(['Violet'=>'#6432ce','Marine'=>'#1e51ad','Pine'=>'#03675b','Berry'=>'#9d2463','Graphite'=>'#263148'] as $label=>$tone)
<button type="button" class="btn" data-tone="{{$tone}}"><i style="background:{{$tone}}"></i>{{$label}}</button>
@endforeach
</div>
<small>Choose a dark colour for white button text. Visitors can switch their own display mode. Use PNG or JPG under 4 MB and 9 megapixels. Homepage artwork replaces the illustration in the side-by-side layout. Use only images intended for public display.</small>
@endif
<div class="fields">@include('fields',['values'=>$data])</div></section>
@endforeach
<button class="btn primary self-start">Save settings</button><a href="{{url('/')}}" rel="noopener" target="_blank">Open verification portal ↗</a></form>
</div></div>
@endsection
