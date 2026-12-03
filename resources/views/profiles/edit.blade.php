@extends('layouts.app')
@section('title', 'Edit '.$profile->name)
@section('content')
<h1>Edit: {{ $profile->name }}</h1>
<p class="sub">Changing the mapping or the sheet takes effect on the next run.</p>
@include('profiles._form')

<div class="card" style="margin-top:16px">
  <h2>Danger zone</h2>
  <form method="POST" action="{{ route('profiles.destroy', $profile) }}" onsubmit="return confirm('Delete this profile, its runs, conflicts and tracked state?')">
    @csrf @method('DELETE')
    <button type="submit" class="btn danger">Delete profile</button>
  </form>
</div>
@endsection
