<!DOCTYPE html>
<html lang="id">
@include('layouts.head')
<style>
  html, body { max-width: 100%; overflow-x: hidden; }
  @media (max-width: 767.98px) {
    .content { padding-left: 14px !important; padding-right: 14px !important; }
    .btn-touch-sm { min-height: 38px; display: inline-flex; align-items: center; justify-content: center; }
    .nav-pills-scroll { flex-wrap: nowrap !important; overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 4px; }
    .nav-pills-scroll .nav-link { white-space: nowrap; }
  }
</style>
<body>
  @include('sweetalert::alert')
  @yield('content')
  <script src="{{ asset('assets/oneui/js/oneui.app.min.js') }}"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  @stack('scripts')
</body>
</html>
