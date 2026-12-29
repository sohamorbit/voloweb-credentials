@if($senders)
@php($mailAdmin=auth()->user()->can('manage-modules'))
@php($mailRoot=url('admin/communication/settings'))
<div class="offer-senders">
@if(\App\Communication\Hub::enabled())
<div class="between">
<strong>Invitation delivery</strong>
@if($senders['internships']['live'])
<span class="tag valid">Live email on</span>
@else
<span class="tag">Live email is off</span>
@endif
</div>
@foreach($senders as $key=>$sender)
<div class="offer-channel">
<div><strong>{{$sender['label']}}</strong>@if($sender['email'])<small>{{$sender['email']}}</small>@endif</div>
<div>
@if($sender['issue'])
<span style="color:var(--bad)">{{$sender['issue']}}</span>
@elseif($sender['ready'])
<strong style="color:var(--good)">Configured</strong>
@else
<span>Test passed · live email off</span>
@endif
</div>
@if($mailAdmin)
<a href="{{$mailRoot}}/identities#sender-{{$key}}" target="_blank" rel="noopener">Sender settings ↗</a>
@endif
</div>
@endforeach
@if(!$senders['internships']['live'])
<p>Verify the address and use <strong>Send test to my inbox</strong> for the identity you plan to use. Once the test arrives, a Super Admin can enable live delivery in @if($mailAdmin)<a href="{{$mailRoot}}/notifications" target="_blank" rel="noopener">Notifications ↗</a>@else Notifications @endif. This switch also enables queued mail.</p>
@endif
@if(collect($senders)->contains('ready',false))
<div class="between"><span>{{$mailAdmin?'After saving changes, refresh the status.':'Ask a Super Admin to complete sender setup.'}}</span><a href="{{$base}}">Refresh status</a></div>
@endif
@else
<p>Ask a Super Admin to enable Communication Center before sending invitations.</p>
@endif
</div>
@endif
