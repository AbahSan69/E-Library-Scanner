@extends('layouts.app')
@section('content')
<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    <div class="content">
      @include('partials.manajemen_pengguna_nav')

      <div class="mb-3">
        <h3 class="h4 fw-bold mb-1">Pengaturan Peran &amp; Izin Akses</h3>
        <p class="text-muted fs-sm mb-0">Atur hak akses granular untuk setiap peran pengguna. Perubahan langsung berlaku pada akun terkait.</p>
      </div>

      <div class="row g-3">
        @foreach ($roles as $role)
          @php
            $assigned = $role->permissions->pluck('key')->all();
          @endphp
          <div class="col-12 col-lg-4">
            <div class="block block-rounded h-100 mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">
                  <i class="fa fa-user-tag me-1 text-primary"></i> {{ $role->nama }}
                </h3>
                <span class="badge bg-primary-light text-primary">{{ count($assigned) }} Izin</span>
              </div>
              <div class="block-content block-content-full">
                <form action="{{ route('admin.roles.update', $role->id) }}" method="POST">
                  @csrf
                  @method('PUT')

                  @foreach ($permissionsByModule as $module => $perms)
                    <div class="mb-3">
                      <div class="fs-xs fw-bold text-uppercase text-muted mb-2 border-bottom pb-1">{{ $module }}</div>
                      @foreach ($perms as $perm)
                        @php
                          $isLocked = (int) $role->id === 1 && in_array($perm->key, [\App\Enums\PermissionKey::PENGGUNA_KELOLA, \App\Enums\PermissionKey::PENGATURAN_KELOLA], true);
                          $checked = in_array($perm->key, $assigned, true) || $isLocked;
                        @endphp
                        <div class="form-check mb-1">
                          <input class="form-check-input" type="checkbox"
                                 name="permissions[]"
                                 value="{{ $perm->key }}"
                                 id="perm_{{ $role->id }}_{{ $perm->id }}"
                                 {{ $checked ? 'checked' : '' }}
                                 {{ $isLocked ? 'disabled' : '' }}>
                          @if ($isLocked)
                            <input type="hidden" name="permissions[]" value="{{ $perm->key }}">
                          @endif
                          <label class="form-check-label fs-sm" for="perm_{{ $role->id }}_{{ $perm->id }}">
                            {{ $perm->name }}
                          </label>
                        </div>
                      @endforeach
                    </div>
                  @endforeach

                  <button type="submit" class="btn btn-primary w-100 btn-touch-sm mt-2">
                    <i class="fa fa-save me-1"></i> Simpan Izin {{ $role->nama }}
                  </button>
                </form>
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
