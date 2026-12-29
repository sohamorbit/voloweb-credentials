@php($tasks=\App\Http\Controllers\Hr::TASKS)
@php($attendance=\App\Http\Controllers\Hr::ATTENDANCE)
@php($todo=in_array($tab,['lifecycle','tasks']))
<div class="fields">
<section class="panel stack">
<h2>{{['attendance'=>'Record attendance','tasks'=>'Assign a task','reviews'=>'Evaluate performance','lifecycle'=>'Add a checklist item'][$tab]}}</h2>
<form method="post" class="stack" action="{{$action}}/entry/{{$tab==='lifecycle'?'onboarding':$tab}}">
@csrf
@if($tab!=='attendance')<label>{{['tasks'=>'Task for '.$p->name,'reviews'=>'Review period','lifecycle'=>'Checklist item'][$tab]}}<input name="title" maxlength="160" required value="{{old('title')}}"></label>@endif
<label>{{$todo?'Due date':'Date'}}<input type="date" name="day" required value="{{old('day',$today)}}" @if(!$todo)max="{{$today}}"@endif></label>
<label>{{$tab==='reviews'?'Rating':'Status'}}<select name="state" required>
@if($tab==='reviews')<option value="">Choose a rating</option>@foreach(['1 · Needs support','2 · Developing','3 · Meets expectations','4 · Exceeds expectations','5 · Outstanding'] as $item)<option value="{{$loop->iteration}}" @selected(old('state')==$loop->iteration)>{{$item}}</option>@endforeach
@else
@foreach($todo?$tasks:$attendance as $state)<option @selected(old('state')===$state)>{{$state}}</option>@endforeach
@endif
</select></label>
<label>{{$tab==='reviews'?'Feedback and next goals':'Notes (optional)'}}<textarea rows="3" name="notes" maxlength="2200" @required($tab==='reviews')>{{old('notes')}}</textarea></label>
@if($tab==='attendance')<label class="check"><input type="checkbox" name="correct" value="1"> Correct an existing record for this date</label>@endif
@if($tab==='lifecycle')<p>Set the person's employment stage separately in Profile.</p>
<div class="row wraprow"><button class="btn primary">Add to onboarding</button><button class="btn" formaction="{{$action}}/entry/offboarding">Add to offboarding</button></div>
@else<button class="btn primary">{{['attendance'=>'Save attendance','tasks'=>'Assign task','reviews'=>'Save evaluation'][$tab]}}</button>@endif
</form></section>
<section class="panel stack"><h2>{{$tab==='lifecycle'?'Joining and leaving':\App\Http\Controllers\Hr::TABS[$tab]}} <small>({{$entries->total()}})</small></h2>
<div>
@forelse($entries as $e)
<article class="line">
<div class="between"><strong>{{$e->data['title']?:$e->day}}</strong><span class="tag">{{$e->state}}{{$tab==='reviews'?' / 5':''}}</span></div>
@if($tab!=='attendance')<small>{{ucfirst($e->kind)}} · {{$todo?'Due ':''}}{{$e->day}}</small>@endif
@if($e->data['notes'])<p style="white-space:pre-wrap">{{$e->data['notes']}}</p>@endif
@if($todo)<form class="row wraprow" action="{{$action}}/tasks/{{$e->id}}" method="post" style="margin-top:10px">@csrf<select name="state" aria-label="Change task status">@foreach($tasks as $state)<option @selected($state===$e->state)>{{$state}}</option>@endforeach</select><button class="btn">Update</button></form>@endif
</article>
@empty<p>No records yet for {{$p->name}}.</p>@endforelse
</div>{{$entries->links()}}
</section>
</div>
