<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Spreadsheet ↔ API Sync') — Abdallah Elhasany</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Hanken+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="topbar">
  <span class="wordmark">Abdallah Elhasany</span>
  <span class="product">Spreadsheet ↔ API Sync</span>
  @auth
  <nav>
    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">Dashboard</a>
    <a href="{{ route('profiles.index') }}" class="{{ request()->routeIs('profiles.*') ? 'active' : '' }}">Profiles</a>
  </nav>
  <div class="spacer"></div>
  <span class="muted" style="font-size:13px">{{ auth()->user()->name }} · {{ auth()->user()->role }}</span>
  <form method="POST" action="{{ route('logout') }}" class="inline">@csrf
    <button type="submit" class="btn quiet">Log out</button>
  </form>
  @endauth
</header>
<main class="wrap">
  @if(session('status'))<div class="flash ok">{{ session('status') }}</div>@endif
  @if(session('error'))<div class="flash error">{{ session('error') }}</div>@endif
  @yield('content')
</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>
