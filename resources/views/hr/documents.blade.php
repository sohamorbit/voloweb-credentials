@php($enabled=\App\Offers\Schema::ready())
@if(!$enabled)
<section class="panel stack"><h2>Private offer signing</h2>
@can('manage-modules')<form method="post" action="{{url('admin/hr/offers/enable')}}">@csrf<button class="btn primary">Enable private signing</button></form>
@else<p>A Super Admin can enable signing here.</p>@endcan</section>
@endif
<section class="panel stack"><div class="between"><h2>Private documents</h2><span class="tag"><i data-lucide="shield-check"></i> HR only</span></div>
<p>Letters use the Signature Wave template. Approve an offer before sending a private signing invitation. No public link or verification QR is generated.</p>
<div>
@forelse($docs as $doc)
<div class="between line"><div><strong>{{$doc->kind}}</strong> &nbsp; {{$doc->reference}}
@if($enabled&&$doc->kind==='Offer'&&\Illuminate\Support\Facades\DB::table('hr_offers')->where('id',$doc->id)->exists())<a class="btn" href="{{url('admin/hr/offers/'.$doc->id)}}">Review &amp; signing</a>@endif<br><small>{{$doc->day}} · {{$doc->state}}@if($doc->related_id) · For {{$doc->offer_ref}}@endif</small></div><a class="btn" href="{{$action}}/document/{{$doc->id}}"><i data-lucide="download"></i>Download PDF</a></div>
@empty<p>No documents yet. Choose a letter or upload a signed record below.</p>@endforelse
</div>{{$docs->links()}}</section>
@foreach(['Offer','Experience'] as $kind)
@php($restore=old('form')===$kind)
<details class="panel" @if($restore) open @endif><summary>Create {{strtolower($kind)}} letter</summary>
<form class="stack" method="post" action="{{$action}}/letter/{{$kind}}" style="margin-top:18px">
@csrf<input type="hidden" name="form" value="{{$kind}}">
<p>{{$p->name}} · {{$p->data['designation']}} · {{$p->data['start']}} to {{$p->data['end']??'ongoing'}}. <a href="{{$personUrl}}/profile">Edit profile</a></p>
<div class="fields">
<label>Page layout<select name="orientation" required><option value="portrait">A4 portrait</option><option value="landscape" @selected($restore&&old('orientation')==='landscape')>A4 landscape</option></select></label>
<label>Letter date<input type="date" name="day" max="{{$today}}" value="{{$restore?old('day'):$today}}" required></label>
@if($kind==='Offer')
<label>Accept by<input type="date" name="deadline" value="{{old('deadline')}}" required></label>
<label class="span">Work arrangement and hours<textarea name="arrangement" rows="3" required>{{old('arrangement')}}</textarea></label>
<label class="span">Compensation and payment schedule<textarea name="compensation" rows="3" required>{{old('compensation')}}</textarea></label>
<label>Return signed copy to<input type="email" name="contact" value="{{old('contact',auth()->user()->email)}}" required></label>
@else
<label>Closing wishes<input name="wishes" maxlength="170" value="{{old('wishes','We wish '.$p->name.' continued success in the years ahead.')}}" required></label>
@endif
<label class="span">{{$kind==='Offer'?'Responsibilities and first assignment':'Work performed and achievements'}}<textarea name="body" @if($kind==='Experience')maxlength="350"@endif rows="3" required>{{$restore?old('body'):''}}</textarea></label></div>
@if($kind==='Experience')<label class="check"><input type="checkbox" name="confirm" value="1" required> I have confirmed this person's work and dates.</label>@endif
<div><button class="btn primary" @disabled(!$enabled&&$kind==='Offer')>{{$kind==='Offer'?'Prepare private draft':'Generate private PDF'}}</button></div></form>
</details>
@endforeach
<details class="panel" @if(old('form')==='file') open @endif><summary>Record an NDA, agreement or offer response</summary>
<form class="stack" method="post" enctype="multipart/form-data" action="{{$action}}/evidence" style="margin-top:18px">@csrf<input type="hidden" name="form" value="file">
<div class="fields">
<label>Document or response<select name="kind" required><option value="">Select a record</option>@foreach(['NDA'=>'Signed NDA','Agreement'=>'Signed agreement','Accepted'=>'Offer accepted','Declined'=>'Offer declined'] as $value=>$label)<option value="{{$value}}" @selected(old('kind')===$value)>{{$label}}</option>@endforeach</select></label>
<label>Record date<input type="date" name="day" value="{{$today}}" max="{{$today}}" required></label>
<label>Offer for an acceptance or decline<select name="related_id"><option value="">No linked offer</option>@foreach($offers as $o)<option value="{{$o->id}}">{{$o->reference}} · {{$o->day}}</option>@endforeach</select></label>
<label>Evidence PDF (up to 4 MB)<input type="file" accept="application/pdf" name="file" required></label>
</div><p>Record a response only after receiving it. Attach the signed copy or other written evidence.</p>
<div><button class="btn primary">Save evidence</button></div></form></details>
<details class="panel" @if(old('form')==='check')open @endif><summary>Verify a private PDF</summary>
<form class="stack" method="post" enctype="multipart/form-data" action="{{$action}}/compare" style="margin-top:18px">@csrf<input type="hidden" name="form" value="check">
<p>Compare the exact file with this profile’s saved copies. An edited or newly signed copy has different contents. This check cannot confirm who signed a document.</p>
<label>Choose a PDF (up to 4 MB)<input type="file" accept="application/pdf" name="file" required></label>
<div><button class="btn primary">Compare file</button></div></form></details>
