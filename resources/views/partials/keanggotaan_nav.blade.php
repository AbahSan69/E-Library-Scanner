@php
  $prefix = $prefix ?? (auth()->user()->role_id == 2 ? 'petugas' : 'admin');
@endphp
<div class="bg-white border rounded-4 shadow-sm p-2 mb-3 d-flex flex-wrap gap-2 align-items-center">
  @can('anggota.kelola')
    <a href="{{ route($prefix . '.siswa') }}"
       class="btn btn-sm btn-touch-sm {{ request()->routeIs($prefix . '.siswa*') ? 'btn-primary' : 'btn-alt-secondary' }}">
      <i class="fa fa-users me-1"></i> Direktori Data Siswa
    </a>
  @endcan
  @can('kartu.cetak')
    <a href="{{ route($prefix . '.kartu_kelas') }}"
       class="btn btn-sm btn-touch-sm {{ request()->routeIs($prefix . '.kartu_kelas*') ? 'btn-primary' : 'btn-alt-secondary' }}">
      <i class="fa fa-id-card me-1"></i> Kartu Perpustakaan (Per Kelas / A4)
    </a>
  @endcan
  @can('anggota.kelola')
    <a href="{{ route($prefix . '.keanggotaan.index') }}"
       class="btn btn-sm btn-touch-sm {{ request()->routeIs($prefix . '.keanggotaan.index') ? 'btn-primary' : 'btn-alt-secondary' }}">
      <i class="fa fa-user-check me-1"></i> Status &amp; Arsip Anggota
    </a>
    <a href="{{ route($prefix . '.keanggotaan.kenaikan') }}"
       class="btn btn-sm btn-touch-sm {{ request()->routeIs($prefix . '.keanggotaan.kenaikan*') ? 'btn-primary' : 'btn-alt-secondary' }}">
      <i class="fa fa-level-up-alt me-1"></i> Kenaikan Kelas &amp; Kelulusan
    </a>
  @endcan
</div>
