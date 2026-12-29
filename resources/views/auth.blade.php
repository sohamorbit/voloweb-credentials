@extends('base')
@section('title',['login'=>'Staff sign in','forgot'=>'Recover access','reset'=>'Choose a new password'][$mode])
@section('content')
<section class="auth panel stack">
<div class="medal"><i data-lucide="lock-keyhole"></i></div><h1>{{trim($__env->yieldContent("title"))}}</h1>
<form method="post" action="{{request()->getBasePath()}}{{$mode==='login'?'/login':($mode==='forgot'?'/forgot-password':'/reset-password')}}" class="stack">@csrf
<label>Work email<input required type="email" autocomplete="username" name="email" value="{{old('email',request()->string('email'))}}"></label>
@if($mode!=='forgot')
<label>Password<input type="password" required name="password" autocomplete="{{$mode==='reset'?'new-password':'current-password'}}"></label>
@if($mode==='login')<label>Authenticator code <small>if enabled</small><input name="otp" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></label>
@else<input type="hidden" name="token" value="{{$token}}"><label>Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" required></label>@endif
@endif
<button class="btn primary">{{$mode==='login'?'Sign in':($mode==='reset'?'Save password':'Send recovery link')}}</button>
</form><a href="{{request()->getBasePath()}}{{$mode==='login'?'/forgot-password':'/login'}}">{{$mode==='login'?'Forgot your password?':'Back to sign in'}}</a>
</section>
@endsection
