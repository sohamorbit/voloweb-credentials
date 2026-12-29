@php($replacing=$o->state!=='Draft')
@php($v=$snapshot['letter'])
@php($keep=old('edit_offer')==='1'&&old('digest')===$o->digest)
<details class="panel stack offer-edit" @if($keep)open @endif>
<summary>{{$replacing?'Prepare corrected draft':'Edit draft'}}</summary>
<form method="post" class="stack" action="{{$base}}/{{$replacing?'replace':'edit'}}">@csrf
<input type="hidden" name="edit_offer" value="1">
<input type="hidden" name="generation" value="{{$o->generation}}">
<input type="hidden" name="state" value="{{$o->state}}">
<input type="hidden" name="digest" value="{{$o->digest}}">
@if($replacing)
<p>Check the entire offer and choose a deadline. The new draft uses the current profile and organization settings. It has a new reference, no printed version number and requires fresh approval. The original PDF stays in history.</p>
@else
<p>Check the full wording and acceptance deadline. Saving refreshes the draft PDF from the current profile and organization settings. The reference stays the same.</p>
@endif
<div class="fields">
<label>Letter date<input type="date" name="day" required max="{{today()->toDateString()}}" value="{{$keep?old('day'):$v['day']}}"></label>
<label>Accept by<input type="date" name="deadline" required min="{{today()->toDateString()}}" value="{{$keep?old('deadline'):$v['deadline']}}"></label>
<label>Page layout<select name="orientation" required><option value="portrait">A4 portrait</option><option value="landscape" @selected(($keep?old('orientation'):$v['orientation'])==='landscape')>A4 landscape</option></select></label>
<label>Return signed copy to<input type="email" name="contact" required value="{{$keep?old('contact'):$v['contact']}}"></label>
@foreach(['arrangement'=>'Work arrangement and hours','compensation'=>'Compensation and payment schedule','body'=>'Responsibilities and first assignment'] as $key=>$label)
<label class="span">{{$label}}
<textarea name="{{$key}}" rows="{{$key==='body'?4:3}}" required>{{$keep?old($key):$v[$key]}}</textarea>
<small>Up to {{$key==='body'?'7,000':'3,500'}} characters</small>
</label>
@endforeach
</div>
@if($replacing)
<label class="check"><input type="checkbox" name="confirm" value="1" required>I authorize closing the unsent offer {{$o->reference}} and creating a replacement draft. No invitation will be sent.</label>
<div><button type="submit" class="btn primary">Close original &amp; create draft</button></div>
@else
<div><button type="submit" class="btn primary">Save draft &amp; rebuild PDF</button></div>
@endif
</form>
</details>
