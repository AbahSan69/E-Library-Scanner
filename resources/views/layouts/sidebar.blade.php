@php
  $u = auth()->user();
  $roleId = (int) optional($u)->role_id;
  $prefix = $roleId === 2 ? 'petugas' : ($roleId === 3 ? 'auditor' : 'admin');
  $homeRoute = $roleId === 2 ? 'petugas.dashboard' : ($roleId === 3 ? 'auditor.laporan.index' : 'admin.dashboard');

  $canKeanggotaan = $u && ($u->hasPermission('anggota.kelola') || $u->hasPermission('kartu.cetak') || $u->hasPermission('bebas_perpus.terbitkan'));
  $canBuku        = $u && ($u->hasPermission('faktur.kelola') || $u->hasPermission('stok.audit'));
  $canSirkulasi   = $u && ($u->hasPermission('sirkulasi_bacaan.kelola') || $u->hasPermission('sirkulasi_paket.kelola'));
  $canBukuTamu    = $u && ($u->hasPermission('buku_tamu.lihat') || $u->hasPermission('buku_tamu.kelola'));
  $canLaporan     = $u && $u->hasPermission('laporan.lihat');
  $canPengguna    = $u && $roleId === 1 && $u->hasPermission('pengguna.kelola');
  $canPengaturan  = $u && $u->hasPermission('pengaturan.kelola');
@endphp
<nav id="sidebar" aria-label="Main Navigation">
  <div class="content-header">
    <a class="fw-semibold text-dual" href="{{ route($homeRoute) }}">
      <span class="smini-visible">
        <i class="fa fa-book text-primary"></i>
      </span>
      <span class="smini-hide fs-5 tracking-wider">E-Library</span>
    </a>
    <div class="d-flex align-items-center gap-1">
      <a class="d-lg-none btn btn-sm btn-alt-secondary ms-1" data-toggle="layout" data-action="sidebar_close" href="javascript:void(0)">
        <i class="fa fa-fw fa-times"></i>
      </a>
    </div>
  </div>
  <div class="js-sidebar-scroll" data-simplebar="init">
    <div class="content-side">
      <ul class="nav-main">
        @if($roleId !== 3)
        <li class="nav-main-item">
          <a class="nav-main-link {{ request()->routeIs($prefix . '.dashboard') ? 'active' : '' }}" href="{{ route($prefix . '.dashboard') }}">
            <i class="nav-main-link-icon si si-speedometer"></i>
            <span class="nav-main-link-name">Dashboard</span>
          </a>
        </li>
        @endif

        @if($roleId !== 3 && $canKeanggotaan)
          <li class="nav-main-heading">Siswa &amp; Keanggotaan</li>
          @if($u->hasPermission('anggota.kelola') || $u->hasPermission('kartu.cetak'))
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs($prefix . '.siswa*', $prefix . '.kartu_kelas*', $prefix . '.keanggotaan*') ? 'active' : '' }}"
               href="{{ $u->hasPermission('anggota.kelola') ? route($prefix . '.siswa') : route($prefix . '.kartu_kelas') }}">
              <i class="nav-main-link-icon fa fa-users"></i>
              <span class="nav-main-link-name">Keanggotaan Siswa</span>
            </a>
          </li>
          @endif
          @can('bebas_perpus.terbitkan')
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs($prefix . '.bebas_perpus*') ? 'active' : '' }}" href="{{ route($prefix . '.bebas_perpus.index') }}">
              <i class="nav-main-link-icon fa fa-id-card"></i>
              <span class="nav-main-link-name">Kartu Bebas Perpus</span>
            </a>
          </li>
          @endcan
        @endif

        @if($roleId !== 3 && ($canBuku || $canSirkulasi))
          <li class="nav-main-heading">Katalog &amp; Sirkulasi</li>
          @if($canBuku)
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs($prefix . '.buku', $prefix . '.faktur*') ? 'active' : '' }}" href="{{ route($prefix . '.buku') }}">
              <i class="nav-main-link-icon fa fa-book"></i>
              <span class="nav-main-link-name">Stok &amp; Pembelian Buku</span>
            </a>
          </li>
          @endif

          @if($canSirkulasi)
            @if($roleId === 1)
            <li class="nav-main-item">
              <a class="nav-main-link {{ request()->routeIs('admin.sirkulasi', 'admin.peminjaman*', 'admin.pengembalian*', 'admin.denda.index') ? 'active' : '' }}" href="{{ route('admin.sirkulasi') }}">
                <i class="nav-main-link-icon fa fa-exchange-alt"></i>
                <span class="nav-main-link-name">Sirkulasi &amp; Peminjaman</span>
              </a>
            </li>
            @else
            @php $isSirkulasiOpen = request()->routeIs('petugas.peminjaman*', 'petugas.pengembalian*', 'petugas.denda.index'); @endphp
            <li class="nav-main-item {{ $isSirkulasiOpen ? 'open' : '' }}">
              <a class="nav-main-link nav-main-link-submenu {{ $isSirkulasiOpen ? 'active' : '' }}" data-toggle="submenu" aria-haspopup="true" aria-expanded="{{ $isSirkulasiOpen ? 'true' : 'false' }}" href="#">
                <i class="nav-main-link-icon fa fa-exchange-alt"></i>
                <span class="nav-main-link-name">Sirkulasi</span>
              </a>
              <ul class="nav-main-submenu">
                <li class="nav-main-item">
                  <a class="nav-main-link {{ request()->routeIs('petugas.peminjaman*') ? 'active' : '' }}" href="{{ route('petugas.peminjaman') }}">
                    <span class="nav-main-link-name">Peminjaman</span>
                  </a>
                </li>
                <li class="nav-main-item">
                  <a class="nav-main-link {{ request()->routeIs('petugas.pengembalian*') ? 'active' : '' }}" href="{{ route('petugas.pengembalian') }}">
                    <span class="nav-main-link-name">Pengembalian</span>
                  </a>
                </li>
                <li class="nav-main-item">
                  <a class="nav-main-link {{ request()->routeIs('petugas.denda.index') ? 'active' : '' }}" href="{{ route('petugas.denda.index') }}">
                    <span class="nav-main-link-name">Daftar Denda</span>
                  </a>
                </li>
              </ul>
            </li>
            @endif
          @endif

          @can('sirkulasi_paket.kelola')
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs($prefix . '.sirkulasi_paket*') ? 'active' : '' }}" href="{{ route($prefix . '.sirkulasi_paket.index') }}">
              <i class="nav-main-link-icon fa fa-layer-group"></i>
              <span class="nav-main-link-name">Sirkulasi Buku Paket</span>
            </a>
          </li>
          @endcan
        @endif

        @if($roleId !== 3 && $canBukuTamu)
          <li class="nav-main-heading">Kunjungan</li>
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs($prefix . '.buku-tamu.*') ? 'active' : '' }}" href="{{ route($prefix . '.buku-tamu.log') }}">
              <i class="nav-main-link-icon fa fa-address-book"></i>
              <span class="nav-main-link-name">Buku Tamu</span>
            </a>
          </li>
        @endif

        @if($canLaporan)
          <li class="nav-main-heading">Laporan</li>
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs($prefix . '.laporan.*') ? 'active' : '' }}" href="{{ route($prefix . '.laporan.index') }}">
              <i class="nav-main-link-icon si si-docs"></i>
              <span class="nav-main-link-name">Rekap Laporan</span>
            </a>
          </li>
        @endif

        @if($canPengguna)
          <li class="nav-main-heading">Manajemen Pengguna</li>
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs('admin.akun*', 'admin.roles*', 'admin.logs*') ? 'active' : '' }}" href="{{ route('admin.akun') }}">
              <i class="nav-main-link-icon si si-people"></i>
              <span class="nav-main-link-name">Akun, Peran &amp; Log</span>
            </a>
          </li>
        @endif

        @if($canPengaturan)
          <li class="nav-main-heading">Setting</li>
          <li class="nav-main-item">
            <a class="nav-main-link {{ request()->routeIs($prefix . '.pengaturan.*', $prefix . '.denda.pengaturan*') ? 'active' : '' }}"
               href="{{ $roleId === 1 ? route('admin.pengaturan.index') : route('petugas.denda.pengaturan') }}">
              <i class="nav-main-link-icon fa fa-cog"></i>
              <span class="nav-main-link-name">{{ $roleId === 1 ? 'Pengaturan Perpustakaan' : 'Pengaturan Denda' }}</span>
            </a>
          </li>
        @endif
      </ul>
    </div>
  </div>
</nav>
