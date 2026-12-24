@php($locale = str_replace('_', '-', app()->getLocale()))
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \Zarbinco\AccessCenter\Facades\AccessCenter::isRtl($locale) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? __('access-center::messages.title') }}</title>
    @livewireStyles
</head>
<body class="ac-body">
    <a class="ac-skip-link" href="#access-center">{{ __('access-center::messages.skip_to_content') }}</a>

    <main class="ac-main">
        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
