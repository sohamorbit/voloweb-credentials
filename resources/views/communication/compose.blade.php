@php($root=url('admin/communication'))
@php($owner=\App\Communication\Hub::admin())
@extends('communication.layout')
@section('heading',$draft?'Edit draft':'Compose email')
@section('mailbody')
<form class="mailGrid" method="post" enctype="multipart/form-data" action="{{$form}}" id="composer">
@csrf<input type="hidden" name="nonce" value="{{$input['nonce']}}"><input type="hidden" name="revision" value="{{$input['revision']??''}}">
<div class="stack">
<section class="panel stack">
<div class="fields"><label>Category<select name="category" required>@foreach(\App\Communication\Hub::categories() as $category)<option data-sender="{{$preferences['routing'][$category]}}" @selected($input['category']===$category)>{{$category}}</option>@endforeach</select></label>
<label>Template<select name="template"><option value="">Write from scratch</option>
@foreach($templates as $template)<option value="{{$template->code}}" data-cat="{{$template->category}}" data-sender="{{$template->sender}}" data-attach="{{$template->attach}}" data-subject="{{$template->subject}}" data-body="{{$template->body}}" @selected(($input['template']??null)===$template->code)>{{$template->name}}</option>@endforeach</select></label>
<label>From<select name="sender" required>@foreach($senders as $sender)<option data-address="{{$sender->email}}" data-state="{{$sender->tested?'Tested':($sender->verified?'Verified':'Unverified')}}" value="{{$sender->code}}" @selected($sender->code===$input['sender'])>{{$sender->name}}</option>@endforeach</select><small id="sender-help"></small></label>
<label>Signature<select name="signature"><option value="">Sender default</option>@foreach($signatures as $signature)<option data-sender="{{$signature->sender}}" value="{{$signature->id}}" @selected(($input['signature']??0)==$signature->id)>{{$signature->label}}</option>@endforeach</select></label></div>
<label data-kind="profile">Recipient profile<select name="target"><option value="">Enter address or use linked record</option>
@foreach($people as $key=>$name)<option value="{{$key}}" @selected(($input['target']??'')===$key)>{{$name}}</option>@endforeach</select></label>
<label data-kind="Credentials">Approved certificate<select name="version_id"><option value="">Select an issued version</option>@foreach($versions as $field=>$name)<option value="{{$field}}" @selected(($input['version_id']??0)==$field)>{{$name}}</option>@endforeach</select></label>
@if($owner)<label data-kind="Verification">Verification request<select name="request_id"><option value="">Select a request</option>@foreach($checks as $check)<option value="{{$check->id}}" @selected(($input['request_id']??0)==$check->id)>#{{$check->id}} · {{$check->organization}} · {{$check->number}} · {{$check->state}}</option>@endforeach</select></label>@endif
<div data-kind="manual" class="fields">@include('fields',['spec'=>['name'=>'Recipient name','to'=>['To','email']],'values'=>$input])</div>
<p class="tiny" id="address-note">Linked records use the saved address. Preview the message to check the recipient.</p>
@if($owner&&$preferences['copies'])<details data-kind="general"><summary>CC and BCC</summary><div class="fields">@include('fields',['spec'=>['cc'=>'CC','bcc'=>'BCC'],'values'=>$input])</div><small>Separate addresses with commas. Up to five recipients including To. Private documents cannot be copied.</small></details>@endif
<label>Subject<input name="subject" maxlength="240" value="{{$input['subject']}}" placeholder="Subject line"></label>
<div class="fieldbox">
<div class="toolset" aria-label="Formatting">
@foreach(['bold'=>'Bold','italic'=>'Italic','underline'=>'Underline','insertUnorderedList'=>'Bullets','insertOrderedList'=>'Numbered','removeFormat'=>'Clear format'] as $action=>$label)<button class="quiet" type="button" data-command="{{$action}}">{{$label}}</button>@endforeach</div>
<textarea name="body" aria-label="Message body" rows="12">{{$input['body']}}</textarea>
<div id="rich" role="textbox" aria-label="Rich text message" aria-multiline="true" contenteditable="true" class="editor" hidden></div>
</div>
<label>Insert a variable<select id="variable"><option value="">Choose a field…</option>@foreach(explode(' ',\App\Communication\Library::VARS) as $version)<option value="{{str_repeat('{',2).$version.str_repeat('}',2)}}">{{ucfirst(str_replace('_',' ',$version))}}</option>@endforeach</select></label>
<details @if(!empty($input['instructions'])||!empty($input['task_name'])) open @endif id="extra"><summary>Interview, assignment and instructions</summary>
<div class="fields">@include('fields',['spec'=>['interview_time'=>'Interview date, time and zone','interview_location'=>'Interview link or venue','task_name'=>'Assignment','instructions'=>['Instructions','textarea']],'values'=>$input])</div></details>
</section>
</div>
<div class="stack">
<section class="panel stack"><h2>Attachments</h2>
<label data-kind="general">Private HR letter<select name="document_id"><option value="">No linked letter</option>
@foreach($docs as $document)<option value="{{$document->id}}" data-target="hr:{{$document->person_id}}" @selected(($input['document_id']??0)==$document->id)>{{$document->kind}} · {{$document->reference}}</option>@endforeach</select><small>Select a letter template and its owner’s profile. Review the PDF before sending. Use Letters & NDA to invite a candidate to sign.</small></label>
<label class="check" data-kind="Credentials"><input type="checkbox" name="attach" data-allowed="{{(int)$preferences['pdf']}}" value="1" @checked($input['attach']&&$preferences['pdf']) @disabled(!$preferences['pdf'])> Attach the issued PDF {{$preferences['pdf']?'':'(disabled in Document Settings)'}}</label>
@if($preferences['files'])<label data-kind="general">Add files<input name="uploads[]" type="file" multiple accept=".pdf,.png,.jpg,.jpeg,.txt"><small>PDF, JPEG, PNG or text. Up to 4 MB each, 6 MB total.</small></label>@endif
@foreach($input['files'] as $field=>$file)<label class="check"><input type="checkbox" name="keep[]" value="{{$field}}" checked>Keep {{$file['name']}}</label>@endforeach
</section>
<section class="panel stack"><h2>Review and send</h2>
@if(!$preferences['live'])<p class="tiny">Live sending is disabled. You can save drafts, preview and test a verified address.</p>@endif
<div class="row wraprow"><button class="btn" name="action" value="draft">Save draft</button><button class="btn" name="action" value="preview">Preview</button></div>
<button class="btn" name="action" value="test">Send test to my email</button>
<label class="check"><input type="checkbox" name="approval" value="1"> I approve this message, the recipient, disclosure and all attachments.</label>
<button class="btn primary" name="action" value="send" @disabled(!$preferences['live'])><i data-lucide="send"></i>Send now</button>
<label>Schedule in {{config('app.timezone')}}<input type="datetime-local" name="when" value="{{$input['when']??''}}"></label><button class="btn" name="action" value="schedule" @disabled(!$preferences['live'])>Schedule email</button>
</section></div>
</form>
<script defer src="{{$root}}/editor.js"></script>
@endsection
