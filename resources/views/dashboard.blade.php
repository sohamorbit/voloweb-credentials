@extends('base')
@section('title',request()->is('*/analytics')?'Verification analytics':'Dashboard')
@section('content')
@php
    $analytics=request()->is('*/analytics');
    $root=url('admin');
    $checksTotal=array_sum(array_column($dates,0));
    $issueTotal=array_sum(array_column($dates,1));
@endphp
<div class="vw-board">
    <div class="heading">
        <h1>{{$analytics?'Verification analytics':'Dashboard'}}</h1>
        @can('prepare')<a href="{{$root}}/credentials/new" class="btn primary"><i data-lucide="plus"></i>Create credential</a>@endcan
    </div>
    @if(!$analytics)
    <section class="panel vw-summary">
        <h2>Overview</h2>
        <p>Credential status and verification requests</p>
        <div class="vw-stats">
            @foreach([
              ['award','Total issued',$counts['Total issued'],'Active',$counts['Active'],'issued'],
              ['clock-3','Inactive',$counts['Revoked']+$counts['Expired'],'Revoked',$counts['Revoked'],'issued'],
              ['file-text','Pending drafts',$counts['Pending drafts'],'Issued this month',$counts['Issued this month'],'pending'],
              ['scan-line','Verifications',$total,'Last '.$days.' days',$checksTotal,null]
            ] as [$icon,$label,$number,$sub,$qty,$filter])
            <a href="{{$filter?$root.'/credentials?filter='.$filter:$root.'/analytics?days='.$days}}">
                <span class="row"><i data-lucide="{{$icon}}"></i>{{$label}}</span>
                <div class="vw-stat-line"><strong>{{number_format($number)}}</strong>
                @if($filter==='pending' && $number>0)<span class="vw-review">Review drafts <i data-lucide="arrow-right"></i></span>@endif
                </div><span class="vw-captions">
                <small class="{{$loop->index===1?'vw-red':($loop->first?'vw-green':'')}}">{{number_format($qty)}} {{lcfirst($sub)}}</small>
                @if($loop->index===1)<small class="vw-amber">{{number_format($counts['Expired'])}} expired</small>@endif
                </span>
            </a>
            @endforeach
        </div>
    </section>
    @endif
    <div class="vw-cards">
        @foreach(['Verification activity','Credentials issued'] as $series=>$label)
        @php($values=array_map('intval',array_values(array_column($dates,$series))))
        <section class="panel vw-plot {{$series?'vw-issues':''}}" data-values="{{json_encode($values)}}" data-days="{{json_encode(array_keys($dates))}}" data-name="{{$label}}">
            <div class="between">
                <h2>{{$label}}</h2>
                <div class="row">
                    @if(!$series)
                    <form method="get"><select name="days" aria-label="Chart period" title="Date range for both charts" data-period>
                      @foreach([7,14,30,90] as $n)<option value="{{$n}}" @selected($days===$n)>Last {{$n}} days</option>@endforeach
                    </select></form>
                    @else
                    <small>{{array_key_first($dates)}} – {{array_key_last($dates)}}</small>
                    @endif
                    <details class="vw-options">
                        <summary aria-label="{{$label}} options" title="Chart options"><span></span></summary>
                        <div>@foreach(['line'=>'Line chart','columns'=>'Bar chart','table'=>'Daily counts'] as $key=>$option)
                            <button type="button" data-vw-mode="{{$key}}" aria-pressed="{{$key==='line'?'true':'false'}}">{{$option}}</button>
                        @endforeach
                            <button type="button" data-vw-expand>Expand</button>
                            @can('export')<button type="button" data-vw-export>Download CSV</button>@endcan
                        </div>
                    </details>
                </div>
            </div>
            <div class="vw-graph" role="img" aria-label="{{$label}} over {{$days}} days"></div>
            <div class="vw-data" hidden>
                <table><thead><tr><th>Date</th><th>{{$label}}</th></tr></thead>
                <tbody>@foreach($dates as $day=>$pair)<tr><td>{{$day}}</td><td>{{number_format($pair[$series])}}</td></tr>@endforeach</tbody></table>
            </div>
            <div class="vw-legend"><span>{{$series?'Issued':'Requests'}} <strong>{{number_format(array_sum($values))}}</strong></span>
                <small>{{$series?'This month':'All time'}} <strong>{{number_format($series?$counts['Issued this month']:$total)}}</strong></small>
            </div>
        </section>
        @endforeach
        <section class="panel">
          <div class="between"><h2>{{$analytics?'Results':'Pending drafts'}}</h2>@if(!$analytics)<a href="{{$root}}/credentials?filter=pending">View all</a>@endif</div>
          @if($analytics)
            @forelse(collect($activity)->countBy('event') as $name=>$amount)<div class="between line"><span>{{ucfirst($name)}}</span><strong>{{$amount}}</strong></div>@empty<p>No recent results.</p>@endforelse<small>Based on the latest 40 requests.</small>
          @else
            @forelse($drafts as $draft)<a class="row line record" href="{{$root}}/credentials/{{$draft->id}}"><span class="avatar">{{mb_substr($draft->draft['name'],0,1)}}</span><span><strong>{{$draft->draft['name']}}</strong><small>{{$draft->draft['title']}}</small></span><i data-lucide="chevron-right"></i></a>@empty<p class="line">All drafts have been reviewed.</p>@endforelse
            @can('batch')<a href="{{$root}}/bulk" class="quiet"><i data-lucide="file-up"></i>Import a CSV</a>@endcan
          @endif
        </section>
        <section class="panel">
          <div class="between"><h2>Recently issued</h2><a href="{{$root}}/credentials?filter=issued">View all</a></div>
          @forelse($recent as $v)<a class="between line record" href="{{$root}}/credentials/{{$v->credential_id}}"><span>{{$v->snapshot['name']}}<small>{{$v->snapshot['number']}}</small></span><span class="tag {{$v->validity()}}">{{$v->validity()}}</span></a>
          @empty<div class="empty"><i data-lucide="award"></i><p>No credentials issued yet.</p></div>@endforelse
        </section>
        <section class="panel {{$analytics?'':'span'}}"><h2>Recent verifications</h2>
          @forelse($activity as $log)<div class="between line"><span class="tag {{$log->event}}">{{$log->event}}</span><small>{{$log->created_at}}</small></div>@empty<div class="empty"><i data-lucide="scan-line"></i><p>Waiting for the first verification.</p></div>@endforelse
        </section>
        @if($analytics)<section class="panel"><details open><summary>Daily counts</summary><div class="vw-data">
          <table><thead><tr><th>Date</th><th>Requests</th><th>Issued</th></tr></thead><tbody>@foreach($dates as $day=>[$v,$i])<tr><td>{{$day}}</td><td>{{$v}}</td><td>{{$i}}</td></tr>@endforeach</tbody></table>
        </div></details></section>@endif
    </div>
</div>
@endsection
