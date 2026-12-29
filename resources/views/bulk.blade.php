@extends('base')
@section('title','Bulk issuance')
@section('content')
<div class="heading"><h1>Bulk issuance</h1><a href="{{request()->getBasePath()}}/admin/bulk/example" class="btn">Download CSV template</a></div>
@if(!$b)
<div class="split"><form method="post" enctype="multipart/form-data" class="panel stack">@csrf<h2>Import recipients</h2>
<p>Use UTF-8 with up to 500 rows. Use YYYY-MM-DD dates. For internships, enter Completed in status. Leave number blank for automatic numbering. Use individual issuance for existing recipients.</p>
@include('fields',['values'=>$site,'spec'=>['type_id'=>['Category',$types,true],'template_id'=>['Template',$templates,true],'signature_id'=>['Active signatory',$signatures,true]]])
@if(!$signatures->count())<p>Activate an authorized signature to import.</p>@endif
<label>CSV file<input type="file" accept=".csv" name="csv" required></label><button class="btn primary">Validate and preview</button></form>
<div class="panel stack"><h2>Previous batches</h2>@forelse($batches as $entry)<a class="between line" href="{{request()->getBasePath()}}/admin/bulk/{{$entry->id}}"><span>Batch #{{$entry->id}}<small>{{$entry->created_at}}</small></span><span class="tag">{{$entry->state}}</span></a>@empty<p>No imports yet.</p>@endforelse{{$batches->links()}}</div></div>
@else
<section class="panel stack"><div class="between"><h2>Batch #{{$b->id}} · {{$b->state}}</h2><a href="{{request()->getBasePath()}}/admin/bulk">All batches</a></div>
<p>{{count($rows)}} rows · {{$rows->where('state','issued')->count()}} issued · {{$rows->where('state','failed')->count()}} failed</p>
@if($b->state==='invalid')<p>Correct the indicated rows in your CSV and upload again. No rows in this file will be issued.</p>@endif
@if($b->state==='queued')<a href="{{request()->getBasePath()}}/admin/bulk/{{$b->id}}">Refresh progress</a>@endif
@foreach($rows as $record)
@php($data=json_decode($record->data,true))
<details class="line"><summary>Row {{$record->line}} · {{$data['name']??'Invalid'}} · {{$data['email']??''}} · {{$record->state}} {{$record->message}}</summary>
<dl class="fields">@foreach($data as $k=>$val)<div><dt>{{str_replace('_',' ',$k)}}</dt><dd>{{match($k){'template_id'=>$templates[$val]??$val,'signature_id'=>$signatures[$val]??$val,'type_id'=>$types[$val]??$val,default=>$val} }}</dd></div>@endforeach</dl>
@if($record->credential_id)<a href="{{request()->getBasePath()}}/admin/credentials/{{$record->credential_id}}">Open credential</a>@endif
</details>@endforeach
@can('issue')@if($b->state==='review')<form method="post" class="stack">@csrf<label class="check"><input name="approval" value="1" type="checkbox" required>I confirm every row and authorize issuance of this batch.</label><label class="check"><input name="notify" type="checkbox" value="1">Email each recipient</label><button class="btn primary">Approve batch</button></form>@endif @endcan
@can('export')<a href="{{request()->getBasePath()}}/admin/bulk/{{$b->id}}/export">Export results</a>@endcan</section>
@endif
@endsection
