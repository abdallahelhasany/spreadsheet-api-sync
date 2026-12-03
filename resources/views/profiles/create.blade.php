@extends('layouts.app')
@section('title', 'New profile')
@section('content')
<h1>New sync profile</h1>
<p class="sub">Link a spreadsheet to an API resource with a column mapping.</p>
@include('profiles._form')
@endsection
