@extends('layouts.app')
@section('title', 'Log in')
@section('content')
<div style="max-width:420px;margin:48px auto">
  <div class="card">
    <h1 style="font-size:22px">Log in</h1>
    <p class="sub">Sign in to manage sync profiles.</p>
    <form method="POST" action="{{ route('login.attempt') }}">
      @csrf
      <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email')<div class="error-text">{{ $message }}</div>@enderror
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>
        @error('password')<div class="error-text">{{ $message }}</div>@enderror
      </div>
      <div class="field" style="display:flex;gap:8px;align-items:center">
        <input type="checkbox" id="remember" name="remember" style="width:auto">
        <label for="remember" style="margin:0">Remember me</label>
      </div>
      <button type="submit" class="btn" style="width:100%">Log in</button>
    </form>
  </div>
  <p class="demo-note">Demo accounts: <code>admin@sync.test</code> (admin), <code>member@sync.test</code> (member)<br>Password: <code>password</code></p>
</div>
@endsection
