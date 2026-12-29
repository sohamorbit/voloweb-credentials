@foreach($rows as $mail)
<a class="line inbox" href="{{url('admin/communication/messages/'.$mail->id)}}">
<div><strong>{{$mail->subject?:'Untitled draft'}}</strong><small>{{$mail->recipient?:($mail->target?:'No address yet')}} · {{$mail->category}} · {{$mail->from_email}}</small></div>
<div><span class="pill {{$mail->state}}">{{$mail->state}}</span><small>{{\Carbon\Carbon::parse($mail->sent??$mail->due??$mail->created_at,'UTC')->timezone(config('app.timezone'))->format('j M Y, H:i')}}</small></div></a>
@endforeach
@if(!count($rows))<div class="empty"><i data-lucide="inbox"></i><strong>No messages here yet</strong><p>Saved drafts and outgoing email will appear here.</p></div>@endif
