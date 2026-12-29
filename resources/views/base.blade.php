<!doctype html>
<html lang="en" data-color-mode="{{$site['theme_mode']}}" data-portal-path="{{request()->getBasePath()}}"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
@php($desk=request()->is('admin','admin/*') && !isset($preview))
@php($private=$desk||isset($state)||isset($mode))
@php($title=trim($__env->yieldContent('title')))
@php($org=$site['organization'])
<title>{{$title}} · {{$org}} Credentials</title>
@if($private)<meta name="robots" content="noindex,nofollow,noarchive">@else
<link rel="canonical" href="{{url()->current()}}"><meta property="og:url" content="{{url()->current()}}">
@endif
<meta name="description" content="Check the authenticity and current status of a credential issued by {{$org}}. Verify a certificate ID or scan the QR code on the document.">
<meta property="og:type" content="website"><meta property="og:title" content="{{$title}} · {{$org}} Credentials"><meta property="og:image" content="{{url('/brand/logo')}}">
<link rel="icon" href="{{request()->getBasePath()}}/brand/favicon">
<link rel="preload" href="{{request()->getBasePath()}}/brand.woff2" as="font" type="font/woff2" crossorigin>
<style>@font-face{font-family:Jakarta;src:url("{{asset('brand.woff2')}}") format('woff2');font-weight:100 900;font-display:swap}</style>
@vite(['resources/css/app.css','resources/js/app.js'])
@if($desk)
@vite('resources/css/workspace.css')
<script defer src="{{url('admin/workspace-ui.js')}}"></script>
@endif
@stack('styles')
</head>
<body style="--brand:{{$site['accent']}}" x-data="portal" @keydown.escape.window="close" class="{{$desk?'workspace':'visitor'}}">
<a href="#content" class="skip">Skip to content</a>
@php($theme='<button type="button" class="icon" aria-label="Switch colour theme" @click="theme"><i data-lucide="moon" class="day"></i><i data-lucide="sun" class="night"></i></button>')
@if($desk)
@include('console.navigation')
@else
@if($minimalHeader ?? false)
<header class="publicbar"><div class="wrap between"><strong>Credentials</strong>{!!$theme!!}</div></header>
@else
<header class="publicbar"><div class="wrap between"><div class="row">@include('brand')<span class="word">Credentials</span></div>
<nav class="row"><a href="{{request()->getBasePath()}}/about">About</a><a href="{{request()->getBasePath()}}/contact">Support</a><a class="desktop" href="{{$site['website']}}">{{$org}} <i data-lucide="arrow-up-right"></i></a>{!! $theme !!}</nav></div></header>
@endif
@endif
<main id="content" class="{{$desk?'work':'outer'}}">
@if(session('ok'))<div class="note" role="status">{{session('ok')}}</div>@endif
@if($errors->any())<div class="note error" role="alert">@foreach($errors->all() as $e)<p>{{$e}}</p>@endforeach</div>@endif
@yield('content')
</main>
@if(!$desk && empty($minimalHeader))
<footer><div class="wrap between"><span>© {{date('Y')}} {{$org}} @if($site['portal_footer']) · {{$site['portal_footer']}} @endif</span><nav class="row"><a href="{{request()->getBasePath()}}/verify">Verify</a><a href="{{request()->getBasePath()}}/privacy">Privacy</a><a href="{{request()->getBasePath()}}/report">Report a certificate</a><a href="{{request()->getBasePath()}}{{auth()->check()?'/admin':'/login'}}">{{auth()->check()?'Dashboard':'Staff sign in'}}</a></nav></div></footer>
@endif
</body></html>
