@php($values=isset($p)?$p->data+['name'=>$p->name,'kind'=>$p->kind,'phase'=>$p->phase]:['phase'=>'Candidate','kind'=>'Intern'])
@php($phases=array_diff(\App\Http\Controllers\Hr::PHASES,($p->phase??'')==='Offer Accepted'?[]:['Offer Accepted']))
<form action="{{url('admin/hr/people'.(isset($p)?'/'.$p->id:''))}}" method="post" class="stack">
@csrf
<input type="hidden" name="form" value="person">
@if(isset($p))<input type="hidden" name="revision" value="{{$p->revision}}">@endif
<div class="fields">
@include('fields',['spec'=>['name'=>['Full name','text',true],'email'=>['Email','email',true],'kind'=>['Profile type',['Intern'=>'Intern','Employee'=>'Employee'],true],'phase'=>['Stage',array_combine($phases,$phases),true],'designation'=>['Position','text',true],'unit'=>['Department','text',true],'manager'=>['Reporting manager','text',true],'start'=>['Start date','date',true],'end'=>['End date, if known','date']]])
@if($contacts || isset($assigned))
<label>HR contact
<select name="contact_id">
<option value="">Unassigned</option>
@if(isset($assigned) && !isset($contacts[$assigned->id]))<option value="{{$assigned->id}}" @selected((int)old('contact_id',$assigned->id)===$assigned->id)>{{$assigned->name}} (inactive)</option>@endif
@foreach($contacts as $key=>$label)<option value="{{$key}}" @selected((int)old('contact_id',$assigned->id??0)===$key)>{{$label}} · #{{$key}}</option>@endforeach
</select></label>
@endif
</div>
<div class="between"><p>Only HR Managers and Super Admins can open this profile.</p><button class="btn primary">{{isset($p)?'Save changes':'Create profile'}}</button></div>
</form>
