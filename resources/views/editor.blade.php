@extends('base')
@section('title','Template editor')
@section('content')
<form method="post" id="designer" enctype="multipart/form-data" data-item="{{json_encode($item)}}">@csrf
<input name="layers" type="hidden">
<div class="heading"><div><h1>Template editor</h1><a href="{{request()->getBasePath()}}/admin/templates">All templates</a></div><div class="row wraprow"><button type="button" id="undo" class="btn">Undo</button><button type="button" id="redo" class="btn">Redo</button><button class="btn primary">Save template</button></div></div>
<div class="studio"><div class="stack">
<div class="row wraprow"><select aria-label="Add element" id="kind">@foreach(['text','name','designation','title','body','message','issuer','website','duration','signature','signer','position','logo','qr','date','id','url','border','block'] as $kind)<option value="{{$kind}}">{{['position'=>'Signatory designation','id'=>'Credential ID','qr'=>'QR code'][$kind]??ucfirst($kind)}}</option>@endforeach</select><button type="button" class="btn" id="addLayer">Add element</button></div>
<div class="canvasWrap"><div id="canvas" aria-label="Certificate canvas" @if($item['background'])style="background-image:url('{{request()->getBasePath()}}/admin/templates/{{$item['id']}}/background')"@endif></div></div>
<p>Drag to position. Resize with the lower corner or enter dimensions in millimetres. Signature and QR areas are guides until issuance.</p>
<div class="row wraprow"><a target="_blank" href="{{request()->getBasePath()}}/admin/templates/{{$item['id']}}/pdf">Preview saved PDF ↗</a><a target="_blank" href="{{request()->getBasePath()}}/admin/templates/{{$item['id']}}/png">Preview saved PNG ↗</a></div></div>
<section class="panel stack"><h2>Element</h2><select id="selected" aria-label="Selected element"></select>
<div id="props" class="fields">
<label class="span">Text<textarea data-prop="text"></textarea></label>
@foreach(['x'=>'Left','y'=>'Top','w'=>'Width','h'=>'Height','size'=>'Size (pt)','color'=>'Colour'] as $k=>$label)<label>{{$label}}<input type="{{$k==='color'?'color':'number'}}" data-prop="{{$k}}" step="any"></label>@endforeach
@foreach(['font'=>['Sans','Bold','Serif','Display','Strong','Medium','Formal'],'align'=>['left','center','right']] as $k=>$list)<label>{{ucfirst($k)}}<select data-prop="{{$k}}">@foreach($list as $value)<option>{{$value}}</option>@endforeach</select></label>@endforeach
</div>
<button id="deleteLayer" type="button" class="btn">Remove element</button>
<h2>Page</h2><label>Template name<input name="name" value="{{$item['name']}}" required></label>
<label>Page size<select id="paperSize"><option value="">Custom</option><option value="297,210">A4 landscape</option><option value="210,297">A4 portrait</option></select></label>
<div class="fields"><label>Width (mm)<input name="width" type="number" min="100" max="500" required></label><label>Height (mm)<input name="height" type="number" min="100" max="500" required></label></div>
<label>Paper colour<input type="color" name="paper"></label>
<label>Background<input type="file" accept="image/jpeg,image/png" name="background"></label>
@if($item['background'])<label class="check"><input type="checkbox" name="clear" value="1">Remove background</label>@endif
</section></div></form>
@endsection
