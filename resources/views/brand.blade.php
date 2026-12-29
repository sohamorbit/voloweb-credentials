<a class="brand" href="{{request()->getBasePath()}}{{$desk?'/admin':'/'}}" aria-label="{{$org}} Credentials home">
@if($site['logo'])
<img class="day" src="{{url('brand/logo')}}" alt="{{$org}}"><img class="night" src="{{url('brand/dark_logo')}}" alt="{{$org}}">
@else<span class="org-text">{{$org}}</span>@endif</a>
