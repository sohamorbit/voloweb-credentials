<section class="project stack"><div class="between"><h3>Project</h3><button type="button" class="quiet" data-remove>Remove</button></div>
<div class="fields">
@foreach(['name'=>'Project name','role'=>'Recipient role','description'=>'Description','responsibilities'=>'Responsibilities · one per line','tools'=>'Technologies','skills'=>'Skills · comma separated','start'=>'Start date','end'=>'End date','url'=>'Project URL','status'=>'Status','visibility'=>'Visibility'] as $k=>$label)
@php($name='projects['.$idx.']['.$k.']')
@php($v=$project[$k]??'')
<label @class(['span'=>in_array($k,['description','responsibilities'])])>{{$label}}
@if(in_array($k,['description','responsibilities']))<textarea name="{{$name}}">{{$v}}</textarea>
@elseif(in_array($k,['status','visibility']))<select name="{{$name}}">@foreach($k==='status'?['Unconfirmed','In progress','Completed']:['Private','Public'] as $opt)<option @selected($v===$opt)>{{$opt}}</option>@endforeach</select>
@else<input type="{{in_array($k,['start','end'])?'date':($k==='url'?'url':'text')}}" name="{{$name}}" value="{{$v}}" @if($k==='name')list="library" required @elseif($k==='skills')list="skills"@endif>
@endif</label>
@endforeach</div></section>
