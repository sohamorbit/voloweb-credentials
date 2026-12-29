@extends('base')
@section('title', 'Communication Center')

@push('styles')
    @vite('resources/css/communication.css')
@endpush

@section('content')
    <div class="com">
        <div class="heading">
            <div><h1>@yield('heading')</h1></div>
            <div class="row wraprow">
                @if($owner)
                    <a class="btn" href="{{ $root }}/settings">
                        <i data-lucide="settings"></i>Email settings
                    </a>
                @endif
                @unless(request()->is('*/compose', '*/compose/*'))
                    <a class="btn primary" href="{{ $root }}/compose">
                        <i data-lucide="pen-line"></i>Compose email
                    </a>
                @endunless
            </div>
        </div>
        <nav class="mailTabs" aria-label="Communication Center">
            @foreach($mailTabs as $tab)
                <a href="{{ $root }}{{ $tab['path'] }}" @if($tab['active']) aria-current="page" @endif>
                    <i data-lucide="{{ $tab['icon'] }}"></i>{{ $tab['label'] }}
                </a>
            @endforeach
        </nav>
        <div class="stack">@yield('mailbody')</div>
    </div>
@endsection
