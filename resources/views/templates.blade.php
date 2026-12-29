@extends('base')
@section('title','Certificate templates')
@section('content')
<div class="heading"><div><h1>Certificate templates</h1><p>Duplicate a design to start a new template. Issued certificates remain unchanged.</p></div></div>
<div class="gallery">
@foreach($rows as $t)
<article class="panel stack"><a class="artboard" href="{{request()->getBasePath()}}/admin/templates/{{$t->id}}"><img loading="lazy" alt="{{$t->name}}" src="{{request()->getBasePath()}}/admin/templates/{{$t->id}}/thumbnail"></a>
<div><h3>{{$t->name}}</h3><small>{{$t->width}} × {{$t->height}} mm</small></div><div class="between"><a class="btn" href="{{request()->getBasePath()}}/admin/templates/{{$t->id}}">Edit design</a><form method="post" action="{{request()->getBasePath()}}/admin/templates/{{$t->id}}/copy">@csrf<button class="quiet">Duplicate</button></form></div></article>
@endforeach</div>
@endsection
