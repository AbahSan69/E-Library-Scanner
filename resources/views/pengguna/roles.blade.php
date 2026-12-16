@extends('layouts.app')
@section('content')
<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    <div class="content">
      @include('partials.manajemen_pengguna_nav')

      <div class="mb-3">
        <h3 class="h4 fw-bold mb-1">Informasi Peran &amp; Izin Akses</h3>
        <p class="text-muted fs-sm mb-0">Daftar hak akses yang dimiliki setiap peran pengguna.</p>
      </div>

      <div class="row g-3">
        @foreach ($roles as $role)
          @php
            $assigned = $role->permissions->pluck('key')->all();

            // Role ID 1 selalu punya izin kelola pengguna & pengaturan
            if ((int) $role->id === 1) {
              $assigned = array_unique(array_merge($assigned, [
                \App\Enums\PermissionKey::PENGGUNA_KELOLA,
                \App\Enums\PermissionKey::PENGATURAN_KELOLA,
              ]));
            }
          @endphp
          <div class="col-12 col-lg-4">
            <div class="block block-rounded h-100 mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">
                  <i class="fa fa-user-tag me-1 text-primary"></i> {{ $role->nama }}
                </h3>
                <span class="badge bg-primary-light text-light">{{ count($assigned) }} Izin</span>
              </div>
              <div class="block-content block-content-full">
                @foreach ($permissionsByModule as $module => $perms)
                  <div class="mb-3">
                    <div class="fs-xs fw-bold text-uppercase text-muted mb-2 border-bottom pb-1">{{ $module }}</div>
                    <ul class="list-unstyled mb-0">
                      @foreach ($perms as $perm)
                        @php
                          $allowed = in_array($perm->key, $assigned, true);
                        @endphp
                        <li class="d-flex align-items-start mb-1 fs-sm {{ $allowed ? '' : 'text-muted' }}">
                          <i class="fa fa-fw {{ $allowed ? 'fa-check text-success' : 'fa-minus text-muted' }} me-2 mt-1" aria-hidden="true"></i>
                          <span>
                            {{ $perm->name }}
                            <span class="visually-hidden">({{ $allowed ? 'diizinkan' : 'tidak diizinkan' }})</span>
                          </span>
                        </li>
                      @endforeach
                    </ul>
                  </div>
                @endforeach
              </div>
            </div>
          </div>
        @endforeach
      </div>
    </div>
  </main>
  @include('layouts.footer')
</div>
@endsection