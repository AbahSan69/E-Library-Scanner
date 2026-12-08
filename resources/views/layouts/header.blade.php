@php
  $u = auth()->user();
  $roleId = (int) optional($u)->role_id;
  $homeRoute = $roleId === 2 ? 'petugas.dashboard' : ($roleId === 3 ? 'auditor.laporan.index' : 'admin.dashboard');
  $libCfg = app(\App\Services\LibrarySettingService::class);
  $schoolName = $libCfg->get('school_name', 'SMAN 1 CITEUREUP');
  $schoolLogo = $libCfg->get('school_logo_path', 'assets/oneui/media/favicons/logo_sman1citeurep.png');
@endphp
<header id="page-header">
  <div class="content-header">
    <div class="d-flex align-items-center">
      <button type="button" class="btn btn-sm btn-alt-secondary me-2 d-lg-none" data-toggle="layout" data-action="sidebar_toggle" aria-label="Toggle Menu">
        <i class="fa fa-fw fa-bars"></i>
      </button>
      <a class="fw-semibold fs-5 tracking-wider text-dual me-3 d-flex align-items-center" href="{{ route($homeRoute) }}">
        <img src="{{ asset($schoolLogo) }}" alt="Logo {{ $schoolName }}" class="me-2" style="height: 32px; object-fit: contain;">
        <span class="d-none d-sm-inline">{{ $schoolName }}</span>
      </a>
    </div>
    <div class="d-flex align-items-center">
      <div class="dropdown d-inline-block ms-2">
        <button type="button" class="btn btn-sm btn-alt-secondary" id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
          <img class="rounded-circle" src="{{ asset('assets/oneui/media/avatars/avatar10.jpg') }}" alt="Header Avatar" style="width: 21px;">
          <span class="d-none d-sm-inline-block ms-1">{{ optional($u)->name }}</span>
          <i class="fa fa-fw fa-angle-down d-none d-sm-inline-block"></i>
        </button>
        <div class="dropdown-menu dropdown-menu-md dropdown-menu-end p-0 border-0" aria-labelledby="page-header-user-dropdown">
          <div class="p-3 text-center bg-body-light border-bottom rounded-top">
            <img class="img-avatar img-avatar48 img-avatar-thumb" src="{{ asset('assets/oneui/media/avatars/avatar10.jpg') }}" alt="">
            <p class="mt-2 mb-0 fw-medium">{{ optional($u)->name }}</p>
            <p class="mb-0 text-muted fs-sm fw-medium">{{ optional(optional($u)->role)->nama ?? 'Pengguna' }}</p>
          </div>
          <div role="separator" class="dropdown-divider m-0"></div>
          <div class="p-2">
            <form action="{{ route('logout') }}" method="POST">
              @csrf
              <button type="submit" class="dropdown-item d-flex align-items-center justify-content-between">
                <span class="fs-sm fw-medium">Log Out</span>
                <i class="fa fa-fw fa-sign-out-alt opacity-50"></i>
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div id="page-header-loader" class="overlay-header bg-primary-lighter">
    <div class="content-header">
      <div class="w-100 text-center">
        <i class="fa fa-fw fa-circle-notch fa-spin text-primary"></i>
      </div>
    </div>
  </div>
</header>
