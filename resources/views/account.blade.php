@extends('base')
@section('title','My account')
@section('content')
<h1>{{auth()->user()->name}}</h1><p>{{auth()->user()->email}} · {{auth()->user()->role->name}}</p>
<div class="split mt-6"><form class="panel stack" method="post">@csrf
<h2>Password</h2><label>Current password<input name="password" required type="password"></label>
<label>New password<input name="new_password" type="password" minlength="12" required autocomplete="new-password"></label>
<label>Confirm new password<input type="password" name="new_password_confirmation" required autocomplete="new-password"></label>
<button class="btn" name="action" value="password">Update password</button></form>
<form class="panel stack" method="post">@csrf<h2>Two-factor authentication</h2>
@php($enabled=auth()->user()->mfa_secret!==null)
<p>{{$enabled?'An authenticator code is required at sign-in.':'Use an authenticator app for an extra sign-in check.'}}</p>
@if($secret)<p>Scan this private code with your authenticator and enter the six digits.</p><img width="190" height="190" src="{{$qr}}" alt="Authenticator setup code"><code>{{$secret}}</code>@endif
<label>Current password<input type="password" name="password" required></label>
@if($enabled||$secret)<label>Six-digit code<input name="otp" inputmode="numeric" maxlength="6" required></label>@endif
<button class="btn" name="action" value="{{$enabled?'disable':($secret?'enable':'setup')}}">{{$enabled?'Disable':($secret?'Enable':'Set up')}} two-factor authentication</button></form></div>
@endsection
