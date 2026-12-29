<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
@if (request()->hasSession())<meta name="csrf-token" content="{{ csrf_token() }}">@endif
<title>@yield('title') {{ __('| نظام ERP') }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
<link rel="icon" href="/icons/icon-192.png" type="image/png">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<meta name="theme-color" content="#16324f">
@auth('web')<link rel="manifest" href="{{ route('manifest', absolute: false) }}" crossorigin="use-credentials">@endauth
