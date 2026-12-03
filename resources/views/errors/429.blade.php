@extends('layouts.app')
@section('title', 'Error 429')
@section('content')
<div style="max-width:520px;margin:64px auto;text-align:center">
  <div class="card">
    <div style="font-size:44px;font-weight:600;color:var(--brand-ink)">429</div>
    <p class="muted" style="margin:8px 0 20px">Too many requests. Slow down a little.</p>
    <a class="btn secondary" href="{{ url('/dashboard') }}">Back to the dashboard</a>
  </div>
</div>
@endsection
