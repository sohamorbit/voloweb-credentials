@extends('base')
@section('title','HR workspace')
@section('content')
<div class="panel stack"><h1>Private HR workspace</h1>
@can('manage')
<p>Set up separate tables for people, HR records and documents. This keeps existing credentials and team accounts in place. Super Admins and HR Managers will have access.</p>
<form method="post" action="{{url('admin/hr/activate')}}">@csrf<button class="btn primary">Enable HR workspace</button></form>
@else
<p>Ask a Super Admin to enable the HR workspace.</p>
@endcan
</div>
@endsection
