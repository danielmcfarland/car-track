<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body>
    <header>
        <a class="brand" href="{{ route('vehicles.index') }}">{{ config('app.name') }}</a>
        @auth
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <span class="muted">{{ auth()->user()->name }}</span>
                <button class="link">Sign out</button>
            </form>
        @endauth
    </header>
    <main>
        @if (session('status'))
            <p class="notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="notice error" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
