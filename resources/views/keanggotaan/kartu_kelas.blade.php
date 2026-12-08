@extends('layouts.app')

@section('content')
@php
  $prefix    = $routePrefix ?? (auth()->user()->role_id == 2 ? 'petugas' : 'admin');
  $isPetugas = $prefix === 'petugas';
@endphp
<style>
  .kk-card { background:#fff; border:1px solid #e5e9f2; border-radius:16px; box-shadow:0 1px 3px rgba(16,24,40,.04); }
  .kk-badge { background:#e0efff; color:#1d6fd8; font-size:.68rem; font-weight:700; padding:2px 10px; border-radius:20px; }
  .kk-badge-gray { background:#f1f5f9; color:#475569; font-size:.72rem; font-weight:600; padding:4px 12px; border-radius:20px; }
  .kk-kelas { border:1px solid #e5e9f2; border-radius:14px; padding:16px; height:100%; background:#fff; }
  .kk-kelas:hover { border-color:#93c5fd; box-shadow:0 2px 8px rgba(59,130,246,.12); }
  .kk-contoh { font-size:.68rem; color:#94a3b8; min-height:32px; }
  .kk-btn { display:flex; align-items:center; justify-content:center; gap:6px; width:100%; font-size:.75rem; font-weight:700; border-radius:8px; padding:8px 10px; border:1px solid transparent; text-decoration:none; }
  .kk-green { background:#059669; color:#fff; }
  .kk-green:hover { background:#047857; color:#fff; }
  .kk-indigo { background:#eef2ff; color:#3730a3; border-color:#c7d2fe; }
  .kk-indigo:hover { background:#e0e7ff; color:#312e81; }
  .kk-amber { background:#fff7ed; color:#c2410c; border-color:#fed7aa; }
  .kk-amber:hover { background:#ffedd5; color:#9a3412; }
  .kk-light { background:#f8fafc; color:#475569; border-color:#e2e8f0; font-weight:600; }
  .kk-light:hover { background:#f1f5f9; color:#334155; }
  .kk-blue { background:#2563eb; color:#fff; width:auto; }
  .kk-blue:hover { background:#1d4ed8; color:#fff; }
</style>

<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    {{-- <div class="bg-primary-darker">
      <div class="content py-3">
        <div class="d-lg-none">
          <button type="button" class="btn w-100 btn-alt-secondary d-flex justify-content-between align-items-center"
                  data-toggle="class-toggle" data-target="#main-navigation" data-class="d-none">
            Menu <i class="fa fa-bars"></i>
          </button>
        </div>
        @include($isPetugas ? 'petugas.layouts.navbar' : 'admin.layouts.navbar') --}}

    <div class="content">

      {{-- Sub-navigasi Modul Keanggotaan Siswa --}}
      @include('partials.keanggotaan_nav', ['prefix' => $prefix])

      @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
      @if (session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif

      {{-- Header --}}
      <div class="kk-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
          <div style="max-width:560px;">
            <div class="fw-bold fs-5">Kartu Perpustakaan per Kelas (ZIP PNG &amp; Lembar A4)</div>
            <p class="text-muted mb-0" style="font-size:.8rem;">
              Setiap kartu memuat logo &amp; nama sekolah, foto/inisial, nama, NIS/NISN, kelas, tahun ajaran, dan barcode Code128 resolusi 300 DPI siap scanner USB &amp; kamera.
            </p>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <a href="{{ route($prefix . '.kartu_kelas.zip') }}" class="kk-btn kk-blue">
              <i class="fa fa-download"></i> Download ZIP Semua Kelas ({{ $totalKelas }} Kelas)
            </a>
            @can('bebas_perpus.terbitkan')
              <a href="{{ route($prefix . '.bebas_perpus.index') }}" class="kk-btn kk-amber" style="width:auto;">
                <i class="fa fa-certificate"></i> Buka Menu Kartu Bebas Perpus
              </a>
            @endcan
          </div>
        </div>
      </div>

      {{-- Grid Pilih Rombel / Kelas --}}
      <div class="kk-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
          <div class="d-flex gap-3 align-items-start">
            <i class="fa fa-folder-open text-primary mt-1"></i>
            <div>
              <div class="fw-bold" style="font-size:.95rem;">Pilih Rombel / Kelas</div>
              <div class="text-muted" style="font-size:.72rem;">Pilih unduhan ZIP berisi PNG individual (untuk cetak kartu PVC/ID Card) atau PDF Lembar A4 (10 kartu CR80 per halaman).</div>
            </div>
          </div>
          <span class="kk-badge-gray">Total {{ $totalKelas }} Rombel Kelas &bull; {{ $totalSiswa }} Siswa Aktif</span>
        </div>

        <div class="row g-3">
          @forelse ($kelasData as $k)
            <div class="col-12 col-md-6 col-xl-3">
              <div class="kk-kelas">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <div class="fw-bold"><i class="fa fa-graduation-cap text-primary me-1"></i> Kelas {{ $k->kelas }}</div>
                  <span class="kk-badge">{{ $k->total }} Siswa</span>
                </div>
                <div class="kk-contoh mb-2">Contoh: {{ $k->contoh }}...</div>

                <div class="d-grid gap-2">
                  <a href="{{ route($prefix . '.kartu_kelas.zip', ['kelas' => $k->kelas]) }}" class="kk-btn kk-green">
                    <i class="fa fa-download"></i> Download ZIP Kelas ({{ $k->total }})
                  </a>
                  <a href="{{ route($prefix . '.kartu_kelas.a4', ['kelas' => $k->kelas]) }}" class="kk-btn kk-indigo">
                    <i class="fa fa-print"></i> Cetak Lembar A4 (PDF)
                  </a>
                  @can('anggota.kelola')
                    <a href="{{ route($prefix . '.siswa', ['kelas' => $k->kelas]) }}" class="kk-btn kk-light">
                      <i class="fa fa-eye"></i> Lihat Daftar Siswa
                    </a>
                  @endcan
                </div>
              </div>
            </div>
          @empty
            <div class="col-12 text-center text-muted py-5">Belum ada data siswa aktif yang memiliki kelas.</div>
          @endforelse
        </div>
      </div>

    </div>
  </main>

  @include('layouts.footer')
</div>
@endsection
