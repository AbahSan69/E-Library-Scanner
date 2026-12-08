<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>{{ app(\App\Services\LibrarySettingService::class)->get('school_name', 'E-Library') }} — Sistem Perpustakaan Digital</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
      $favicon = app(\App\Services\LibrarySettingService::class)->get('school_logo_path', 'assets/oneui/media/favicons/logo_sman1citeurep.png');
    @endphp
    <link rel="shortcut icon" href="{{ asset($favicon) }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset($favicon) }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset($favicon) }}">
    <link rel="stylesheet" id="css-main" href="{{ asset('assets/oneui/css/oneui.min.css') }}">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js"></script>
    @stack('styles')
</head>
