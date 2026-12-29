@php($root=url('admin/communication'))
@php($owner=\App\Communication\Hub::admin())
@extends('communication.layout')
@section('heading','Email settings')
@section('mailbody')
<div class="vw-preferences"><nav class="smallgrid" aria-label="General settings">
@foreach(\App\Communication\Library::TABS as $item=>$title)<a class="btn {{$tab===$item?'primary':''}}" href="{{$root}}/settings/{{$item}}" @if($tab===$item) aria-current="page" @endif>{{$title}}</a>@endforeach
</nav><div class="stack vw-pref-content">
@php($url=$root.'/settings/'.$tab)
@php($action=$root.'/account/')
@php($lib=\App\Communication\Library::class)
@php($names=$senders->pluck('name','code')->all())
@php($title=$lib::TABS[$tab])
@if($tab==='accounts')
<section class="panel stack"><div><h2>Sending accounts</h2><p>Use one authorized SMTP login for aliases or configure a dedicated login for each identity.</p></div>
@foreach(['global'=>'Shared account']+$names as $key=>$label)
<div class="between line"><div><strong>{{$label}}</strong><small>{{$key==='global'?'Shared by assigned identities':$senders[$key]->email}} · {{$accounts->get($key)?->state??'Not configured'}}</small>
@if($accounts->get($key)?->checked)<small>Last check {{$accounts[$key]->checked}}</small>@endif</div><a class="btn" href="{{$root}}/settings/smtp?account={{$key}}">Configure SMTP</a></div>
@endforeach
<a href="{{$root}}/settings/identities">Assign and verify senders →</a>
</section>
@elseif($tab==='smtp')
<section class="panel stack" aria-label="ZeptoMail India">
<div class="between"><h2>ZeptoMail India</h2><span class="pill">smtp.zeptomail.in</span></div>
<p>Use one SMTP login for Careers, Internships, Credentials, Verification and Founder. Each sender keeps its own name and address.</p>
@php($savedSource=isset($zeptoSources[$account])?$account:array_key_first($zeptoSources))
@php($defaultPort=$savedSource===$account && (int)($config['port']??0)===465 && ($config['security']??'')==='ssl'?465:587)
<form method="post" action="{{$url}}" class="stack" autocomplete="off">@csrf
<input type="hidden" name="preset" value="zepto-in">
<div class="fields">
@if($zeptoSources)
<label>Saved ZeptoMail login<select name="source" required>
@foreach($zeptoSources as $key=>$label)<option value="{{$key}}" @selected($savedSource===$key)>{{$label}}</option>@endforeach
</select></label>
@else
<input type="hidden" name="source" value="new">
<label>SMTP username<input name="username" maxlength="200" required autocomplete="off"></label>
<label>SMTP password<input type="password" name="smtp_pass" maxlength="500" required autocomplete="new-password"></label>
@endif
<label>Secure connection<select name="port" required><option value="587" @selected($defaultPort===587)>587 · STARTTLS</option><option value="465" @selected($defaultPort===465)>465 · SSL / implicit TLS</option></select></label>
</div>
<small>This replaces the shared account, switches all senders to it and turns off live email. Changed senders need verification. No email will be sent.</small>
<div><button type="submit" class="btn primary">Save for all 5 senders</button></div>
</form>
@if(isset($zeptoSources['global']))
<form method="post" class="between line" action="{{$action}}global/connect">@csrf
<div><strong>Shared account</strong> <span class="pill {{$accounts['global']->state}}">{{$accounts['global']->state}}</span>
<small>Tests the saved login. Save changes before testing.</small></div>
<button class="btn" type="submit">Test shared connection</button></form>
@endif
</section>
<div class="mailGrid"><section class="panel stack"><h2>SMTP connection</h2>
<div class="smallgrid">@foreach(['global'=>'Shared account']+$names as $key=>$label)<a class="pill" style="{{$key===$account?'color:var(--accent);background:var(--soft)':''}}" href="{{$url}}?account={{$key}}">{{$label}}</a>@endforeach</div>
<form method="post" action="{{$url}}" class="stack">@csrf<input type="hidden" name="account" value="{{$account}}">
<strong>{{(['global'=>'Shared account']+$names)[$account]}}</strong>
<div class="fields">@include('fields',['values'=>$config+['port'=>587,'security'=>'tls','timeout'=>15],'spec'=>['host'=>['Provider SMTP hostname','text',true],'port'=>['SMTP port','number',true],'username'=>['Username','text',true],'smtp_pass'=>['Password · blank keeps existing','password',!$config],'security'=>['Encryption',['tls'=>'STARTTLS','ssl'=>'SSL / implicit TLS'],true],'timeout'=>['Timeout in seconds (3–30)','number',true]]])</div>
<p class="tiny">Saving removes authorization for linked senders. Enter the password again when changing the endpoint or username.</p><div><button class="btn primary">Save SMTP account</button></div></form>
@if(isset($accounts[$account]))
<form method="post" class="between line" action="{{$action.$account}}/connect">@csrf<span class="pill {{$accounts[$account]->state}}">{{$accounts[$account]->state}}</span><button class="btn">Test connection</button></form>
@endif
</section><section class="panel stack"><h2>After connecting</h2><p>Use the secure mail hostname listed by cPanel or your provider. Common ports are 587 for STARTTLS and 465 for implicit TLS.</p><p>Confirm each From address is an authorized sender or alias. Verify the mailbox code and send a test to your admin inbox.</p><a href="{{$root}}/settings/identities">Verify identities →</a></section></div>
@elseif($tab==='identities')
<div><h2>Sender identities</h2><p>Assign these addresses only to authorized staff. Message history records who approved each email.</p></div>
@if(!isset($accounts['global']) && collect($senders)->contains('account','global'))
<div class="bar between"><span>Set up the shared SMTP account before verifying its senders.</span><a href="{{$root}}/settings/smtp?account=global">Configure shared SMTP →</a></div>
@endif
@foreach($senders as $s)
<section class="panel stack vw-sender" id="sender-{{$s->code}}" style="scroll-margin-top:100px">
<div class="between"><div><h3>{{$s->name}}</h3><p>{{$s->email}} · {{$lib::SENDERS[$s->code][2]}}</p></div><span class="pill {{$s->verified?'Connected':''}}">{{$s->tested?'Tested':($s->verified?'Verified':'Unverified')}}</span></div>
<details><summary>Edit address and routing</summary>
<form method="post" action="{{$url}}" class="stack">@csrf<input type="hidden" name="code" value="{{$s->code}}">
<div class="fields">
@foreach(['name'=>'Display name','email'=>'Sender email','reply'=>'Reply-to address'] as $k=>$label)<label>{{$label}}<input type="{{$k==='name'?'text':'email'}}" name="{{$k}}" required value="{{$s->$k}}"></label>@endforeach
<label>SMTP account<select name="account"><option value="global">Shared account</option><option value="{{$s->code}}" @selected($s->account===$s->code)>Dedicated login</option></select></label></div>
<div><button class="btn">Save and reset authorization</button></div></form></details>
<div class="{{isset($accounts[$s->account])?'bar':'vw-smtp-link'}}">
@if(!isset($accounts[$s->account]))<a href="{{$root}}/settings/smtp?account={{$s->account}}">Configure {{$s->account==='global'?'shared':'dedicated'}} SMTP first →</a>
@elseif($s->verified)
<div class="between"><form method="post" action="{{$action.$s->code}}/test">@csrf<button class="btn primary">Send test to my inbox</button></form>
<form method="post" action="{{$action.$s->code}}/revoke">@csrf<button class="btn">Revoke authorization</button></form></div>
@else
@if($s->challenge)<form method="post" action="{{$action.$s->code}}/verify" class="row wraprow">@csrf<label>Mailbox code<input name="otp" autocomplete="one-time-code" inputmode="numeric" maxlength="8" required></label><button class="btn primary">Verify address</button></form>@endif
<form method="post" class="between" action="{{$action.$s->code}}/challenge">@csrf<label class="check"><input type="checkbox" name="authorized" value="1" required>I have permission from the owner and mail provider to send from this address.</label><button class="btn">Send verification code</button></form>
@endif</div>
</section>
@endforeach
@elseif($tab==='templates')
<div class="mailGrid"><section class="panel stack">
<form action="{{$url}}" method="get" class="stack"><label>Email template<select name="template">@foreach($templates as $t)<option value="{{$t->code}}" @selected($selected->code===$t->code)>{{$t->category}} · {{$t->name}}</option>@endforeach</select></label><div><button class="btn">Open template</button></div></form>
<form class="stack" action="{{$url}}" method="post">@csrf<input type="hidden" name="code" value="{{$selected->code}}">
<h2>{{$selected->name}}</h2>
@include('fields',['values'=>$selected,'spec'=>['sender'=>['Default sender',$names,true],'subject'=>['Subject','text',true]]])
<label>Body<textarea rows="10" name="body" required>{{old('body',$selected->body)}}</textarea></label>
@if($selected->category==='Credentials'&&!in_array($selected->code,['revoked','expired']))<label class="check"><input type="checkbox" name="attach" value="1" @checked($selected->attach)> Include the issued PDF if permitted by document settings</label>@endif
<div class="row wraprow"><button class="btn primary">Save template</button><a href="{{$root}}/compose?template={{$selected->code}}">Compose from template</a></div>
</form></section>
<section class="panel stack"><h2>Dynamic variables</h2><p>Insert a field where its value should appear. Missing values block delivery.</p>@foreach(explode(' ',$lib::VARS) as $v)<code>{{str_repeat('{',2).$v.str_repeat('}',2)}}</code>@endforeach</section></div>
@elseif($tab==='signatures')
<div class="mailGrid"><form class="panel stack" action="{{$url}}" method="post">@csrf<h2>{{$sign?'Edit signature':'Create signature'}}</h2>
@if($sign)<input type="hidden" name="id" value="{{$sign->id}}">@endif
@include('fields',['values'=>$sign??[],'spec'=>['sender'=>['For identity',$names,true],'label'=>['Signature label','text',true],'body'=>['Signature text','textarea',true],'preferred'=>['Use by default for this identity','checkbox']]])
<div class="row wraprow"><button class="btn primary">Save signature</button>@if($sign)<a href="{{$url}}">New signature</a>@endif</div>
</form><section class="panel"><h2>Saved signatures</h2>@foreach($sigs as $s)<div class="line"><a href="{{$url}}?signature={{$s->id}}">{{$s->label}}</a><small>{{$s->preferred?'Default · ':''}}{{$s->sender}}</small></div>@endforeach</section></div>
@elseif($tab==='automation')
<form class="panel stack" action="{{$url}}" method="post">@csrf<h2>Workflow events</h2><p>Choose which events prepare correspondence. Routine messages can queue when live sending is on. Offers, official decisions, founder mail, credentials and verification responses always require review.</p>
@foreach($templates->groupBy('category') as $category=>$group)
<div class="line"><h3>{{$category}}</h3><div class="fields mt">
@foreach($group as $t)<label class="check"><input type="checkbox" name="codes[]" value="{{$t->code}}" @checked($t->automate)><span>{{$t->name}}<small>{{in_array($t->code,$lib::ROUTINES)&&$t->sender!=='founder'?'Queue if complete':'Prepare for approval'}}</small></span></label>@endforeach
</div></div>@endforeach<div><button class="btn primary">Save automation</button></div></form>
@elseif($tab==='audit')
<section class="panel"><div class="between"><h2>Communication audit</h2><a href="{{url('admin/manage/audit_logs')}}">All audit logs</a></div>
@foreach(\Illuminate\Support\Facades\DB::table('com_events')->leftJoin('users','actor','=','users.id')->select('com_events.*','users.name')->latest('com_events.id')->limit(100)->get() as $event)
<div class="line between"><div><strong>{{$event->event}}</strong> {{$event->detail}}<small>{{$event->name}} · {{$event->created_at}}</small></div>@if($event->message_id)<a href="{{$root}}/messages/{{$event->message_id}}">Message #{{$event->message_id}}</a>@endif</div>@endforeach</section>
@else
@php($sets=['organization'=>['company_name'=>'Company name','company_address'=>['Registered address','textarea'],'support'=>['Support email','email'],'website_url'=>['Official website','url'],'phone'=>'Telephone','udyam'=>'Udyam registration, if applicable','founder_name'=>'Founder','designation'=>'Founder designation','signatory'=>'Authorized signatory'],'branding'=>['accent'=>['Brand colour','color'],'footer'=>['Email footer','textarea'],'logo'=>['Company logo','file'],'signature_image'=>['Authorized founder signature image','file'],'remove_logo'=>['Use default logo','checkbox'],'remove_signature_image'=>['Remove signature image','checkbox']],'security'=>['hourly'=>['Recipient limit per hour · up to 120','number',true],'daily'=>['Recipient limit per day · up to 500','number',true]],'privacy'=>['copies'=>['Allow Super Admins to CC or BCC up to four additional addresses on ordinary messages','checkbox'],'stop_bounced'=>['Suppress addresses with confirmed bounces','checkbox']],'documents'=>['pdf'=>['Allow approved, valid certificate PDFs as attachments','checkbox'],'files'=>['Allow PDF, PNG, JPEG and text uploads for HR correspondence','checkbox']],'notifications'=>['notify'=>['Show failed and bounced email alerts on Overview','checkbox'],'live'=>['Allow live sending from verified, tested identities','checkbox']]])
<form method="post" action="{{$url}}" enctype="multipart/form-data" class="panel stack">@csrf<h2>{{$title}}</h2>
@if($tab==='notifications')
<p>Live sending applies to the whole Communication Center, including queued messages. Each address must pass its own test in <a href="{{$root}}/settings/identities">Sender Identities</a>. Testing the SMTP connection alone does not send a message.</p>
@endif
@if($tab==='routing')
<p>Changing these defaults resets sender choices for category templates. Founder approvals and experience letters keep their dedicated routing.</p>
<div class="fields">@foreach($p['routing'] as $cat=>$key)<label>{{$cat}}<select name="routing[{{$cat}}]">@foreach($names as $id=>$label)<option value="{{$id}}" @selected($key===$id)>{{$label}}</option>@endforeach</select></label>@endforeach</div>
@else
<div class="fields">@include('fields',['spec'=>$sets[$tab],'values'=>$p])</div>
@endif
@if($tab==='notifications'&&!$p['live'])<label class="check"><input type="checkbox" name="confirm" value="1"> I received the test message and authorize live delivery.</label>@endif
@if($tab==='security')<p>Only Super Admins manage accounts, verification responses and founder correspondence. Email access follows your team roles. Set up two-factor authentication in <a href="{{url('admin/account')}}">Account security</a>.</p>@endif
@if($tab==='branding')<p>Upload a PNG or JPEG up to 1 MB. The signature image appears only in approved founder correspondence.</p>@endif
@if($tab==='documents')<a href="{{url('admin/settings')}}">Manage public download permissions →</a>@endif
<div><button class="btn primary">Save settings</button></div></form>
@endif
</div></div>
@endsection
