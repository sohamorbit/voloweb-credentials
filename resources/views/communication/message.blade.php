@php($root=url('admin/communication'))
@php($owner=\App\Communication\Hub::admin())
@extends('communication.layout')
@section('heading','Message #'.$record->id)
@section('mailbody')
<div class="between"><div class="headline"><span class="pill {{$record->state}}">{{$record->state}}</span><h2>{{$record->subject?:'Untitled draft'}}</h2></div>
@if($record->state==='Draft')<a class="btn primary" href="{{$root}}/compose/{{$record->id}}">Edit draft</a>@endif</div>
@if($record->error)<div class="note error">{{$record->error}}</div>@endif
<div class="mailGrid"><div class="stack">
<section class="panel stack"><div><strong>From</strong> &nbsp; {{$record->from_email}}<br><strong>To</strong> &nbsp; {{$record->recipient?:'Choose a recipient in the draft'}}
@foreach(['cc','bcc'] as $k)@if(!empty($mailPreview[$k]))<br><strong>{{strtoupper($k)}}</strong> &nbsp; {{implode(', ',$mailPreview[$k])}}@endif @endforeach</div>
@if($problem)<p>{{$problem}}</p>@elseif($mailPreview)
@php($html=$mailPreview['html'])
@foreach($mailPreview['images'] as $key=>$bytes)@php($html=str_replace('cid:'.$key.'@credentials.invalid','data:image/png;base64,'.$bytes,$html))@endforeach
<iframe title="Email preview" sandbox="" referrerpolicy="no-referrer" srcdoc="{{$html}}"></iframe>
@foreach($mailPreview['attachments'] as $file)<div class="row"><i data-lucide="file-text"></i>{{$file}}</div>@endforeach
@endif</section>
</div><div class="stack">
<div class="panel stack"><h2>Delivery details</h2>
@foreach(['Category'=>$record->category,'Prepared by'=>\App\Models\User::find($record->actor)?->name,'Approved by'=>$record->approver?\App\Models\User::find($record->approver)?->name:null,'Document'=>$record->document_id,'Credential version'=>$record->version_id,'Message ID'=>$record->message_id,'Retries'=>max(0,$record->attempts-1),'Sent (UTC)'=>$record->sent,'Due (UTC)'=>!$record->sent?$record->due:null] as $label=>$value)
@if($value!==null)<div><small>{{$label}}</small>{{$value}}</div>@endif @endforeach
@if($record->request_id)<a href="{{$root}}/requests/{{$record->request_id}}">Verification request →</a>@endif
@if(in_array($record->state,['Queued','Scheduled'])||($record->state==='Failed'&&$record->attempts<3&&$record->error!==\App\Communication\Postbox::UNKNOWN&&auth()->id()==$record->approver))
<form method="post" action="{{$root}}/messages/{{$record->id}}/{{$record->state==='Failed'?'retry':'cancel'}}">@csrf<label class="check"><input type="checkbox" name="confirm" value="1" required> Confirm this change</label><button class="btn">{{$record->state==='Failed'?'Retry now':'Return to drafts'}}</button></form>
@endif
@if($owner&&$record->state==='Sent')<details><summary>Record provider outcome</summary><p>Use a confirmed event for the primary recipient only.</p>
@foreach(['Delivered','Bounced'] as $st)<form class="stack mt" method="post" action="{{$root}}/messages/{{$record->id}}/{{$st}}">@csrf<label>{{$st}} event reference<input name="reference" maxlength="180" required></label><label class="check"><input type="checkbox" name="confirm" value="1" required> Confirmed by provider</label><button class="btn">Record {{strtolower($st)}}</button></form>@endforeach</details>@endif
</div><div class="panel"><h2>History</h2>@foreach($history as $e)<div class="line event">{{$e->event}}<small>{{$e->created_at}} {{$e->detail}}</small></div>@endforeach</div>
</div></div>
@endsection
