{{-- resources/views/admin/buku-tamu/header.blade.php --}}
<div class="block block-rounded">
  <div class="block-content block-content-full">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
      <div>
        <h1 class="h4 fw-bold mb-1">Buku Tamu Perpustakaan</h1>
        <p class="fs-sm text-muted mb-0">Presensi kunjungan siswa lewat scan kartu atau ketik NIS.</p>
      </div>
      <span class="badge bg-success fs-sm align-self-start align-self-md-center" id="badge-didalam">Kapasitas {{ $stats['didalam'] }} Siswa</span>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-top pt-3 mt-3">
      <nav class="d-flex flex-wrap gap-2">
  <a href="{{ route($prefix . '.buku-tamu.kiosk') }}" class="btn {{ $active === 'kiosk' ? 'btn-primary' : 'btn-alt-secondary' }}">
    <i class="fa fa-fw fa-barcode me-1"></i>Presensi Mandiri
  </a>
  @auth
    <a href="{{ route($prefix . '.buku-tamu.log') }}" class="btn {{ $active === 'log' ? 'btn-primary' : 'btn-alt-secondary' }}">
      <i class="fa fa-fw fa-list me-1"></i>Log &amp; Rekap
      <span class="badge rounded-pill bg-white text-dark ms-1" title="Kunjungan hari ini">{{ $stats['logHariIni'] }}</span>
    </a>
  @endauth
</nav>

      @auth
        <a class="btn btn-success" href="{{ route($prefix . '.buku-tamu.export', request()->only('q', 'tanggal', 'jenjang', 'dari', 'sampai', 'keperluan')) }}">
          <i class="fa fa-fw fa-file-excel me-1"></i>Download Excel
        </a>
      @endauth
    </div>
  </div>
</div>

@if (session('success'))
  <div class="alert alert-success fs-sm">{{ session('success') }}</div>
@endif
@if ($errors->any())
  <div class="alert alert-danger fs-sm">{{ $errors->first() }}</div>
@endif