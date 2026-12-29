@extends('layouts.app')

@section('content')
@php
  $tabAktif = $tab_eksplisit ?? 'daftar';
  $tabs = [
    'daftar'  => ['icon' => 'fa-list',          'label' => 'Daftar Peminjaman', 'count' => $peminjaman->total()],
    'pinjam'  => ['icon' => 'fa-book-bookmark', 'label' => 'Peminjaman Baru',   'count' => null],
    'kembali' => ['icon' => 'fa-rotate-left',   'label' => 'Pengembalian',      'count' => null],
    'denda'   => ['icon' => 'fa-coins',         'label' => 'Denda',             'count' => $denda->total()],
    'export'  => ['icon' => 'fa-file-export',   'label' => 'Export',            'count' => null],
  ];
@endphp

<style>
  .sirkulasi-tabs { overflow-x: auto; scrollbar-width: thin; }
  .sirkulasi-tabs .nav-link { white-space: nowrap; }
  #pj-result .list-group-item, #pg-result .list-group-item { cursor: pointer; }
  #pj-result .list-group-item.disabled, #pg-result .list-group-item.disabled,
  #pj-result .list-group-item.active, #pg-result .list-group-item.active { cursor: default; }

  /* .block-options bawaan OneUI = flex:none; dibuat boleh wrap supaya tidak meluber di HP */
  #sirkulasi-root .block-header { flex-wrap: wrap; gap: .5rem; }
  #sirkulasi-root .block-options { flex: 1 1 auto !important; min-width: 0; padding-left: 0 !important; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; justify-content: flex-end; }

  .sirkulasi-tabs .nav-link:not(.active) {
    background-color: #e9ecef;
    color: #495057;
  }
  .sirkulasi-tabs .nav-link:not(.active):hover {
    background-color: #dde0e4;
    color: #212529;
  }
  .sirkulasi-tabs .nav-link.active .badge {
    background-color: #fff !important;
  }

  /* layar < 768px: tabel berubah jadi kartu per baris */
  @media (max-width: 767.98px) {
    .table-stack, .table-stack tbody { display: block; width: 100%; }
    .table-stack thead { display: none; }
    .table-stack tr {
      position: relative; display: flex; flex-direction: column;
      margin: .75rem; padding: .5rem .85rem;
      border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem;
      background: var(--bs-body-bg, #fff);
    }
    .table-stack td {
      display: flex; justify-content: space-between; align-items: center; gap: 1rem;
      width: 100%; padding: .4rem 0 !important; border: 0 !important; text-align: right !important;
    }
    .table-stack td::before {
      content: attr(data-label); flex: 0 0 40%; text-align: left;
      font-size: .75rem; font-weight: 600; text-transform: uppercase;
      color: var(--bs-secondary-color, #6c757d);
    }
    .table-stack td.stack-title { order: -1; display: block; text-align: left !important; }
    .table-stack td.stack-actions, .table-stack td.stack-full { display: block; text-align: center !important; }
    .table-stack td.stack-title::before, .table-stack td.stack-actions::before, .table-stack td.stack-full::before { display: none; }
    .table-stack td.stack-actions { margin-top: .35rem; padding-top: .6rem !important; border-top: 1px dashed var(--bs-border-color, #dee2e6) !important; }
    .table-stack td.stack-hide { display: none; }
    .table-stack td .stack-value { min-width: 0; text-align: right; }
  }
</style>

<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">

    {{-- Navbar (area gelap). Dua </div> penutup wrapper ada di dalam partial navbar --}}
    {{-- <div class="bg-primary-darker">
      <div class="content py-3">
        <div class="d-lg-none">
          <button type="button" class="btn w-100 btn-alt-secondary d-flex justify-content-between align-items-center"
                  data-toggle="class-toggle" data-target="#main-navigation" data-class="d-none">
            Menu
            <i class="fa fa-bars"></i>
          </button>
        </div>
        @include('admin.layouts.navbar') --}}

    <div class="content" id="sirkulasi-root">

      {{-- ========== HEADER + TAB ========== --}}
<div class="block block-rounded">
  <div class="block-content py-3">
    <div class="d-flex align-items-center gap-3 mb-3">
      <div class="rounded-3 bg-primary-lighter p-2 flex-shrink-0">
        <i class="fa fa-fw fa-arrows-rotate text-primary fs-3"></i>
      </div>
      <div>
        <h3 class="h4 fw-bold mb-0">Sirkulasi Pinjam</h3>
        <p class="text-muted fs-sm mb-0">Peminjaman, pengembalian, denda, dan export dalam satu halaman.</p>
      </div>
    </div>

    <ul class="nav nav-pills flex-nowrap overflow-auto gap-2 border-top pt-3 pb-1 sirkulasi-tabs" id="sirkulasi-tabs" role="tablist">
      @foreach ($tabs as $key => $t)
        <li class="nav-item flex-shrink-0" role="presentation">
          <button type="button"
                  class="nav-link d-flex align-items-center gap-2 text-nowrap {{ $tabAktif === $key ? 'active' : '' }}"
                  id="tab-{{ $key }}-btn" data-tab="{{ $key }}"
                  data-bs-toggle="tab" data-bs-target="#tab-{{ $key }}" role="tab"
                  aria-controls="tab-{{ $key }}"
                  aria-selected="{{ $tabAktif === $key ? 'true' : 'false' }}">
            <i class="fa fa-fw {{ $t['icon'] }}"></i>
            <span>{{ $t['label'] }}</span>
            @if (!is_null($t['count']))
              <span class="badge rounded-pill bg-body-dark text-dark">{{ number_format($t['count'], 0, ',', '.') }}</span>
            @endif
          </button>
        </li>
      @endforeach
    </ul>
  </div>
</div>

      <div class="tab-content">

        {{-- =====================================================
             TAB 1: DAFTAR PEMINJAMAN
             ===================================================== --}}
        <div class="tab-pane fade {{ $tabAktif === 'daftar' ? 'show active' : '' }}" id="tab-daftar" role="tabpanel">

          {{-- Filter sirkulasi --}}
<div class="block block-rounded">
  <div class="block-content py-3">
    <form action="{{ route('admin.sirkulasi') }}" method="GET" class="m-0">
      <div class="row g-2">
        <div class="col-12 col-lg-5">
          <label for="q" class="form-label fs-xs fw-semibold mb-1">Cari</label>
          <div class="input-group">
            <span class="input-group-text bg-body"><i class="fa fa-fw fa-search"></i></span>
            <input type="text" class="form-control" id="q" name="q" value="{{ request('q') }}" placeholder="Nama, NISN, atau judul buku...">
          </div>
        </div>
        <div class="col-12 col-md-4 col-lg-3">
          <label for="status" class="form-label fs-xs fw-semibold mb-1">Status</label>
          <select id="status" name="status" class="form-select">
            @foreach (['Semua', 'Dipinjam', 'Dikembalikan'] as $status)
              <option value="{{ $status }}" {{ request('status', 'Semua') === $status ? 'selected' : '' }}>{{ $status }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-8 col-lg-4">
          <label for="start_date" class="form-label fs-xs fw-semibold mb-1">Rentang Tanggal</label>
          <div class="input-group">
            <input type="date" class="form-control" id="start_date" name="start_date" value="{{ request('start_date') }}" aria-label="Dari tanggal">
            <span class="input-group-text">s/d</span>
            <input type="date" class="form-control" name="end_date" value="{{ request('end_date') }}" aria-label="Sampai tanggal">
          </div>
        </div>
      </div>

      <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
        <a href="{{ route('admin.sirkulasi', ['today' => 1]) }}" class="btn {{ request('today') ? 'btn-secondary' : 'btn-alt-secondary' }}">
          <i class="fa fa-fw fa-calendar-day me-1"></i>Hari Ini
        </a>

        <div class="d-flex gap-2 ms-auto">
          @if (request()->hasAny(['q', 'status', 'start_date', 'end_date', 'today']))
            <a href="{{ route('admin.sirkulasi') }}" class="btn btn-alt-secondary">
              <i class="fa fa-fw fa-times me-1"></i>Reset
            </a>
          @endif
          <button type="submit" class="btn btn-primary">
            <i class="fa fa-fw fa-filter me-1"></i>Terapkan Filter
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

          <div class="block block-rounded">
            <div class="block-header block-header-default">
              <h3 class="block-title">Daftar Peminjaman (Total : {{ $peminjaman->total() }})</h3>
              <div class="block-options d-flex flex-wrap align-items-center gap-2">
                <form id="bulkHapusPinjamForm" action="{{ route('admin.peminjaman.bulk_hapus') }}" method="POST" class="d-inline m-0">
                  @csrf
                  <button type="button" id="bulkHapusPinjamBtn" class="btn btn-sm btn-alt-danger" disabled>
                    <i class="fa fa-fw fa-trash me-1"></i>Hapus Terpilih
                  </button>
                </form>
                <button type="button" class="btn btn-sm btn-alt-success" data-go-tab="export">
                  <i class="fa fa-fw fa-file-excel me-1"></i>Export
                </button>
                <button type="button" class="btn btn-sm btn-alt-primary" data-go-tab="pinjam">
                  <i class="fa fa-fw fa-plus me-1"></i>Tambah Peminjaman
                </button>
              </div>
            </div>
            <div class="block-content p-0">
              <div class="table-responsive">
                <table class="table table-vcenter table-hover table-stack mb-0">
                  <thead class="bg-body-light">
                    <tr>
                      <th class="text-center" style="width: 45px;">
                        <input type="checkbox" id="selectAllPinjam">
                      </th>
                      <th class="text-center" style="width: 70px;">No</th>
                      <th style="width: 130px;">NISN</th>
                      <th>Nama Peminjam</th>
                      <th style="width: 140px;">Tanggal Pinjam</th>
                      <th style="width: 140px;">Tanggal Kembali</th>
                      <th style="width: 130px;">Status</th>
                      <th class="text-center" style="width: 150px;">Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($peminjaman as $list_peminjaman)
                      <tr>
                        <td class="text-center stack-check" data-label="Pilih">
                          <input type="checkbox" class="chk-pinjam" value="{{ $list_peminjaman->id }}">
                        </td>
                        <td class="text-center fs-sm stack-hide" data-label="No">{{ $peminjaman->firstItem() + $loop->index }}</td>
                        <td class="fw-semibold fs-sm" data-label="NISN">{{ optional($list_peminjaman->siswa)->nisn ?: '-' }}</td>
                        <td class="fw-semibold fs-sm stack-title">{{ optional($list_peminjaman->siswa)->nama ?: '-' }}</td>
                        <td class="fw-semibold fs-sm" data-label="Tgl Pinjam">{{ $list_peminjaman->tanggal_pinjam }}</td>
                        <td class="fw-semibold fs-sm" data-label="Tgl Kembali">{{ $list_peminjaman->tanggal_kembali }}</td>
                        <td class="fw-semibold fs-sm" data-label="Status">
                          @switch($list_peminjaman->status_aktif)
                            @case('Dipinjam')
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-success-light text-success">{{ $list_peminjaman->status_aktif }}</span>
                              @break
                            @case('Kembali')
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-info-light text-primary">{{ $list_peminjaman->status_aktif }}</span>
                              @break
                            @case('Terlambat')
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-warning-light text-warning">{{ $list_peminjaman->status_aktif }}</span>
                              @break
                            @default
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-secondary-light text-secondary">{{ $list_peminjaman->status_aktif }}</span>
                          @endswitch
                        </td>
                        <td class="text-center stack-actions" data-label="Aksi">
                          <div class="btn-group">
                            <button class="btn btn-sm btn-alt-info me-1" title="Detail Peminjaman" data-bs-toggle="modal" data-bs-target="#modal-detail-{{ $list_peminjaman->id }}">
                              <i class="fa fa-info"></i>
                            </button>
                            <button class="btn btn-sm btn-alt-warning me-1" title="Edit" data-bs-toggle="modal" data-bs-target="#modal-edit-{{ $list_peminjaman->id }}">
                              <i class="fa fa-pencil"></i>
                            </button>
                            @if($list_peminjaman->status === 'Dipinjam' && (int) $list_peminjaman->renewal_count < 1)
                              <form action="{{ route('admin.peminjaman.perpanjang', $list_peminjaman->id) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-alt-success js-bs-tooltip-enabled" title="Perpanjang Masa Pinjam">
                                  <i class="fa fa-fw fa-calendar-plus"></i>
                                </button>
                              </form>
                            @endif
                            <button class="btn btn-sm btn-alt-danger me-1" title="Hapus" onclick="confirmationHapusData('{{ route('admin.hapus_peminjaman', $list_peminjaman->id) }}')">
                              <i class="fa fa-trash"></i>
                            </button>
                          </div>
                        </td>
                      </tr>
                    @empty
                      <tr>
                        <td colspan="7" class="text-center text-danger fw-semibold fs-sm py-4 stack-full">Peminjaman kosong atau tidak ditemukan</td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
            <div class="block-content block-content-full overflow-auto">
              {{ $peminjaman->links() }}
            </div>
          </div>
        </div>

        {{-- =====================================================
             TAB 2: PEMINJAMAN BARU
             ===================================================== --}}
        <div class="tab-pane fade {{ $tabAktif === 'pinjam' ? 'show active' : '' }}" id="tab-pinjam" role="tabpanel">
          <div class="block block-rounded">
            <div class="block-header block-header-default">
              <h3 class="block-title">Tambah Data Peminjaman</h3>
            </div>
            <div class="block-content block-content-full">
              <p class="text-muted fs-sm">
                Scan barcode buku langsung (tanpa klik kolom apa pun). Untuk siswa, scan NISN di kolom siswa atau ketik nama/NISN.
              </p>
              <form action="{{ route('admin.simpan_peminjaman') }}" method="POST" id="form-pinjam">
                @csrf
                <div class="row">
                  <div class="col-md-5">
                    <div class="mb-4">
                      <label for="pj-search" class="form-label">Siswa <span class="text-danger">*</span></label>
                      <input type="text" id="pj-search" class="form-control" placeholder="Ketik nama atau NISN..." autocomplete="off">
                      <ul id="pj-result" class="list-group mt-2"></ul>
                      <input type="hidden" id="pj-siswa-id" name="siswa_id">
                    </div>

                    <div id="pj-info" class="block block-rounded block-mode-bordered bg-light" style="display:none;">
                      <div class="block-header p-2 bg-success-light">
                        <h6 class="block-title fs-sm text-success m-0"><i class="fa fa-user me-1"></i> SISWA TERPILIH</h6>
                        <div class="block-options">
                          <button type="button" class="btn-block-option text-danger" data-clear="pj">
                            <i class="fa fa-trash me-1"></i> Clear
                          </button>
                        </div>
                      </div>
                      <div class="block-content fs-sm p-3">
                        <p class="mb-1"><strong>Nama:</strong> <span id="pj-nama"></span></p>
                        <p class="mb-1"><strong>NISN:</strong> <span id="pj-nisn"></span></p>
                        <p class="mb-0"><strong>Kelas:</strong> <span id="pj-kelas"></span></p>
                      </div>
                    </div>

                    <div class="mb-4">
                      <label for="pj-tanggal" class="form-label">Tanggal Kembali <span class="text-danger">*</span></label>
                      <input type="date" name="tanggal_kembali" id="pj-tanggal" class="form-control" required>
                    </div>
                  </div>

                  <div class="col-md-7">
                    <div class="table-responsive">
                      <table class="table table-vcenter" id="pj-tabel">
                        <thead>
                          <tr>
                            <th style="width: 60px;">No</th>
                            <th style="width: 140px;">Barcode</th>
                            <th>Judul</th>
                            <th style="width: 130px;">Status</th>
                            <th style="width: 160px;">Kondisi</th>
                            <th style="width: 90px;">Qty</th>
                            <th style="width: 70px;">Aksi</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr class="text-center text-muted"><td colspan="7">📚 Belum ada buku yang discan.</td></tr>
                        </tbody>
                      </table>
                    </div>

                    <input type="hidden" name="barcodes" id="pj-barcodes">

                    <div class="text-end mt-3">
                      <button type="submit" id="pj-submit" class="btn btn-primary btn-sm" disabled>
                        <i class="fa fa-save me-1"></i> Simpan Peminjaman
                      </button>
                    </div>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </div>

        {{-- =====================================================
             TAB 3: PENGEMBALIAN
             ===================================================== --}}
        <div class="tab-pane fade {{ $tabAktif === 'kembali' ? 'show active' : '' }}" id="tab-kembali" role="tabpanel">
          <div class="block block-rounded">
            <div class="block-header block-header-default">
              <h3 class="block-title">Menu Pengembalian</h3>
            </div>
            <div class="block-content block-content-full">
              <p class="text-muted fs-sm">
                Scan barcode buku yang dikembalikan. Siswa terisi otomatis kalau hanya ada satu peminjam buku itu.
              </p>
              <form action="{{ route('admin.simpan_pengembalian') }}" method="POST" id="form-kembali">
                @csrf
                <div class="row">
                  <div class="col-md-5">
                    <div class="mb-4">
                      <label for="pg-search" class="form-label">Siswa <span class="text-danger">*</span></label>
                      <input type="text" id="pg-search" class="form-control" placeholder="Ketik nama atau NISN..." autocomplete="off">
                      <ul id="pg-result" class="list-group mt-2"></ul>
                      <input type="hidden" id="pg-siswa-id" name="siswa_id">
                    </div>

                    <div id="pg-info" class="block block-rounded block-mode-bordered bg-light" style="display:none;">
                      <div class="block-header p-2 bg-success-light">
                        <h6 class="block-title fs-sm text-success m-0"><i class="fa fa-user me-1"></i> SISWA TERPILIH</h6>
                        <div class="block-options">
                          <button type="button" class="btn-block-option text-danger" data-clear="pg">
                            <i class="fa fa-trash me-1"></i> Clear
                          </button>
                        </div>
                      </div>
                      <div class="block-content fs-sm p-3">
                        <p class="mb-1"><strong>Nama:</strong> <span id="pg-nama"></span></p>
                        <p class="mb-1"><strong>NISN:</strong> <span id="pg-nisn"></span></p>
                        <p class="mb-0"><strong>Kelas:</strong> <span id="pg-kelas"></span></p>
                      </div>
                    </div>
                  </div>

                  <div class="col-md-7">
                    <div class="table-responsive">
                      <table class="table table-vcenter" id="pg-tabel">
                        <thead>
                          <tr>
                            <th style="width: 60px;">No</th>
                            <th style="width: 140px;">Barcode</th>
                            <th>Judul</th>
                            <th style="width: 130px;">Status</th>
                            <th style="width: 160px;">Kondisi</th>
                            <th style="width: 90px;">Qty</th>
                            <th style="width: 70px;">Aksi</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr class="text-center text-muted"><td colspan="7">📚 Belum ada buku yang discan.</td></tr>
                        </tbody>
                      </table>
                    </div>

                    <input type="hidden" name="barcodes" id="pg-barcodes">

                    <div class="text-end mt-3">
                      <button type="submit" id="pg-submit" class="btn btn-primary btn-sm" disabled>
                        <i class="fa fa-save me-1"></i> Simpan Pengembalian
                      </button>
                    </div>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </div>

        {{-- =====================================================
             TAB 4: DENDA
             ===================================================== --}}
        <div class="tab-pane fade {{ $tabAktif === 'denda' ? 'show active' : '' }}" id="tab-denda" role="tabpanel">
          <div class="block block-rounded">
            <div class="block-header block-header-default">
              <h3 class="block-title">Daftar Denda (Total : {{ $denda->total() }})</h3>
              <div class="block-options">
                <form method="GET" action="{{ route('admin.sirkulasi') }}" class="m-0">
                  <select name="denda_status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua status</option>
                    <option value="unpaid" {{ request('denda_status') === 'unpaid' ? 'selected' : '' }}>Belum dibayar</option>
                    <option value="{{ \App\Models\Denda::PAID }}" {{ request('denda_status') === \App\Models\Denda::PAID ? 'selected' : '' }}>Lunas</option>
                    <option value="{{ \App\Models\Denda::WAIVED }}" {{ request('denda_status') === \App\Models\Denda::WAIVED ? 'selected' : '' }}>Dispensasi</option>
                  </select>
                </form>
                <a href="{{ route('admin.denda.pengaturan') }}" class="btn btn-sm btn-alt-secondary">
                  <i class="fa fa-fw fa-cog"></i> Pengaturan
                </a>
              </div>
            </div>

            <div class="block-content p-0">
              <div class="table-responsive">
                <table class="table table-vcenter table-hover table-stack mb-0">
                  <thead class="bg-body-light">
                    <tr>
                      <th>Siswa</th>
                      <th>Buku</th>
                      <th class="text-center">Qty</th>
                      <th class="text-center">Hari</th>
                      <th class="text-end">Total</th>
                      <th>Status</th>
                      <th style="width: 200px;">Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($denda as $d)
                      <tr>
                        <td class="fw-semibold stack-title">{{ optional($d->siswa)->nama ?: '-' }}</td>
                        <td data-label="Buku"><div class="stack-value">{{ optional(optional($d->detail)->buku)->judul ?: '-' }}</div></td>
                        <td class="text-center" data-label="Qty">{{ $d->qty_terlambat }}</td>
                        <td class="text-center" data-label="Hari">{{ $d->hari_terlambat }}</td>
                        <td class="text-end" data-label="Total">Rp {{ number_format($d->total_denda, 0, ',', '.') }}</td>
                        <td data-label="Status">
                          <div class="stack-value">
                            @if (!$d->is_final)
                              <span class="badge bg-warning text-dark">Berjalan</span>
                              <div class="fs-sm text-muted">Buku belum dikembalikan</div>
                            @elseif ($d->status === 'unpaid')
                              <span class="badge bg-danger">Belum dibayar</span>
                              <div class="fs-sm text-muted">Kembali {{ optional($d->tanggal_dikembalikan)->format('d/m/Y') }}</div>
                            @elseif ($d->status === \App\Models\Denda::PAID)
                              <span class="badge bg-success">Lunas</span>
                              <div class="fs-sm text-muted">{{ optional($d->dibayar_pada)->format('d/m/Y H:i') }}</div>
                            @else
                              <span class="badge bg-secondary">Dispensasi</span>
                              <div class="fs-sm text-muted">{{ $d->alasan_dispensasi }}</div>
                            @endif
                          </div>
                        </td>
                        <td class="stack-actions">
                          @if ($d->bisaDiproses())
                            <div class="d-inline-flex flex-wrap justify-content-center gap-1">
                              <form action="{{ route('admin.denda.bayar', $d->id) }}" method="POST" class="d-inline form-bayar"
                                    data-siswa="{{ optional($d->siswa)->nama ?: '-' }}"
                                    data-buku="{{ optional(optional($d->detail)->buku)->judul ?: '-' }}"
                                    data-total="Rp {{ number_format($d->total_denda, 0, ',', '.') }}">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm">Bayar</button>
                              </form>
                              <button type="button" class="btn btn-warning btn-sm"
                                      data-bs-toggle="modal" data-bs-target="#dispensasi{{ $d->id }}">
                                Dispensasi
                              </button>
                            </div>
                          @else
                            <span class="text-muted">-</span>
                          @endif
                        </td>
                      </tr>
                    @empty
                      <tr>
                        <td colspan="7" class="text-center text-muted py-4 stack-full">Belum ada data denda.</td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
            <div class="block-content block-content-full overflow-auto">
              {{ $denda->links() }}
            </div>
          </div>
        </div>

        {{-- =====================================================
             TAB 5: EXPORT
             ===================================================== --}}
        <div class="tab-pane fade {{ $tabAktif === 'export' ? 'show active' : '' }}" id="tab-export" role="tabpanel">
          <div class="block block-rounded">
            <div class="block-header block-header-default">
              <h3 class="block-title">Export Peminjaman ke Excel</h3>
            </div>
            <div class="block-content block-content-full">
              <form action="{{ route('admin.export') }}" method="POST" id="form-export">
                @csrf
                <div class="row g-3">
                  <div class="col-12">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" value="" id="export-today" name="todayCheck">
                      <label class="form-check-label" for="export-today">Hari Ini</label>
                    </div>
                  </div>

                  <div class="col-12">
                    <div class="row g-3" id="export-range">
                      <div class="col-12 col-md-6">
                        <label for="export-start" class="form-label">Dari Tanggal</label>
                        <input type="date" class="form-control" name="start_date" id="export-start">
                      </div>
                      <div class="col-12 col-md-6">
                        <label for="export-end" class="form-label">Sampai Tanggal</label>
                        <input type="date" class="form-control" name="end_date" id="export-end">
                      </div>
                    </div>
                  </div>

                  <div class="col-12 col-md-6">
                    <label for="export-status" class="form-label">Status</label>
                    <select class="form-select" id="export-status" name="status" required>
                      <option value="" disabled selected>Pilih Status Peminjaman</option>
                      <option value="Semua">Semua</option>
                      <option value="Dipinjam">Dipinjam</option>
                      <option value="Dikembalikan">Dikembalikan</option>
                    </select>
                  </div>

                  <div class="col-12 text-end">
                    <button type="submit" class="btn btn-success">
                      <i class="fa fa-fw fa-file-excel me-1"></i>Export Data
                    </button>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </div>

      </div>{{-- /tab-content --}}
    </div>{{-- /content --}}

    {{-- ========== MODAL DETAIL & EDIT PEMINJAMAN (di luar tabel) ========== --}}
    @foreach ($peminjaman as $list_peminjaman)
      <!-- Modal Detail -->
      <div class="modal fade" id="modal-detail-{{ $list_peminjaman->id }}" tabindex="-1" aria-labelledby="modalDetailLabel-{{ $list_peminjaman->id }}" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title" id="modalDetailLabel-{{ $list_peminjaman->id }}">
                Detail Peminjaman - {{ optional($list_peminjaman->siswa)->nama }}
              </h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
              @if ($list_peminjaman->detail->isEmpty())
                <div class="alert alert-warning text-center">Tidak ada buku dalam peminjaman ini.</div>
              @else
                @foreach ($list_peminjaman->detail as $i => $detail)
                  <div class="border rounded p-3 mb-2 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <div>
                      <div><strong>{{ $i + 1 }}. {{ optional($detail->buku)->judul ?: '(buku sudah dihapus)' }}</strong></div>
                      <div class="text-muted small">
                        Pengarang: {{ optional($detail->buku)->pengarang ?? '-' }}<br>
                        Tahun: {{ optional($detail->buku)->tahun_terbit ?? '-' }}<br>
                        Barcode: {{ optional($detail->buku)->no_barcode ?? '-' }}
                      </div>
                    </div>
                    <div>
                      @switch($detail->status)
                        @case('Dipinjam')
                          <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-success-light text-success">{{ $detail->status }}</span>
                          @break
                        @case('Kembali')
                          <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-info-light text-primary">{{ $detail->status }}</span>
                          @break
                        @default
                          <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-secondary-light text-secondary">{{ $detail->status }}</span>
                      @endswitch
                    </div>
                  </div>
                @endforeach
              @endif
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Edit -->
      <div class="modal fade" id="modal-edit-{{ $list_peminjaman->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="block block-rounded block-transparent mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">Modal Edit Peminjaman</h3>
                <div class="block-options">
                  <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa fa-fw fa-times"></i>
                  </button>
                </div>
              </div>
              <form action="{{ route('admin.edit_peminjaman') }}" method="POST">
                @csrf
                <input type="hidden" name="id" value="{{ $list_peminjaman->id }}">
                <div class="block-content fs-sm">
                  <div class="mb-4">
                    <label class="form-label">NISN <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="nisn" value="{{ optional($list_peminjaman->siswa)->nisn }}" readonly required>
                  </div>
                  <div class="mb-4">
                    <label class="form-label">Nama <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="nama" value="{{ optional($list_peminjaman->siswa)->nama }}" readonly required>
                  </div>
                  <div class="mb-4">
                    <label class="form-label">Tanggal Pinjam <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_pinjam" class="form-control" value="{{ $list_peminjaman->tanggal_pinjam }}" readonly required>
                  </div>
                  <div class="mb-4">
                    <label class="form-label">Tanggal Kembali <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_kembali" class="form-control" value="{{ $list_peminjaman->tanggal_kembali }}" required>
                  </div>
                </div>
                <div class="block-content block-content-full text-end bg-body">
                  <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Close</button>
                  <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    @endforeach

    {{-- ========== MODAL DISPENSASI DENDA (di luar tabel supaya HTML valid) ========== --}}
    @foreach ($denda as $d)
      @if ($d->bisaDiproses())
        <div class="modal fade" id="dispensasi{{ $d->id }}" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('admin.denda.dispensasi', $d->id) }}" method="POST" class="modal-content form-dispensasi"
                  data-siswa="{{ optional($d->siswa)->nama ?: '-' }}"
                  data-buku="{{ optional(optional($d->detail)->buku)->judul ?: '-' }}"
                  data-total="Rp {{ number_format($d->total_denda, 0, ',', '.') }}">
              @csrf
              <div class="modal-header">
                <h5 class="modal-title">Dispensasi Denda</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
              </div>
              <div class="modal-body">
                <label class="form-label">Alasan (wajib)</label>
                <textarea name="alasan_dispensasi" class="form-control" rows="3" required minlength="5"></textarea>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning">Hapus Denda</button>
              </div>
            </form>
          </div>
        </div>
      @endif
    @endforeach

  </main>
  @include('layouts.footer')
</div>

<script>
(function () {
  'use strict';

  /* ==================== KONSTANTA & HELPER ==================== */
  const NISN_LENGTH = 10;
  const EAN13_LENGTH = 13;
  const VALID = '✅ Valid';
  const LABEL_STATUS = { graduated: 'Lulus', transferred: 'Mutasi', inactive: 'Nonaktif' };

  const URL_SISWA_SEARCH = @json(route('admin.siswa.search'));
  const URL_BUKU         = @json(url('admin/get-buku'));
  const URL_SISWA_NISN   = @json(url('admin/get-siswa'));
  const URL_SISWA_BUKU   = @json(url('admin/get-siswa-by-buku'));
  const HEADERS = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

  function toast(icon, title) {
    Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2200, timerProgressBar: true });
  }

  function hitungCheckDigitEAN13(kode12) {
    let sum = 0;
    for (let i = 0; i < 12; i++) {
      const digit = parseInt(kode12.charAt(i), 10);
      sum += (i % 2 === 0) ? digit : digit * 3;
    }
    return (10 - (sum % 10)) % 10;
  }

  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  }

  /* ==================== MODUL SCAN (dipakai Peminjaman & Pengembalian) ==================== */
  /*  cfg: prefix (pj/pg), pane (id tab), cekAktif, blokirNonaktif, fokusTanggal, autoSiswaDariBuku  */
  function buatModul(cfg) {
    const $ = id => document.getElementById(cfg.prefix + '-' + id);
    const pane = document.getElementById(cfg.pane);
    const state = { daftar: [], buffer: '', timer: null, seq: 0, debounce: null };

    function isActive() { return pane.classList.contains('active'); }

    /* ---------- tabel buku ---------- */
    function renderTable() {
      const tbody = $('tabel').querySelector('tbody');
      tbody.replaceChildren();

      if (state.daftar.length === 0) {
        const tr = el('tr', 'text-center text-muted');
        const td = el('td', '', '📚 Belum ada buku yang discan.');
        td.colSpan = cfg.prefix === 'pg' ? 7 : 6;
        tr.appendChild(td);
        tbody.appendChild(tr);
      } else {
        state.daftar.forEach(function (b, i) {
          const invalid = b.status.startsWith('❌');
          const tr = el('tr', invalid ? 'table-danger' : '');
          [i + 1, b.kode, b.judul, b.status].forEach(function (v) { tr.appendChild(el('td', '', v)); });

          if (cfg.prefix === 'pg') {
            const tdKondisi = el('td');
            const sel = el('select', 'form-select form-select-sm mb-1');
            [
              ['baik', 'Baik'],
              ['rusak_ringan', 'Rusak (Perbaikan)'],
              ['rusak_berat', 'Rusak Berat']
            ].forEach(function (opt) {
              const o = document.createElement('option');
              o.value = opt[0];
              o.textContent = opt[1];
              if ((b.kondisi || 'baik') === opt[0]) o.selected = true;
              sel.appendChild(o);
            });
            sel.disabled = invalid;
            sel.addEventListener('change', function () {
              b.kondisi = sel.value;
              renderTable();
            });
            tdKondisi.appendChild(sel);
            if (b.kondisi && b.kondisi !== 'baik') {
              const ket = el('input', 'form-control form-control-sm');
              ket.type = 'text';
              ket.placeholder = 'Ket. rusak...';
              ket.value = b.keterangan || '';
              ket.addEventListener('input', function () {
                b.keterangan = ket.value;
                $('barcodes').value = JSON.stringify(
                  state.daftar.filter(x => x.status === VALID).map(x => ({ kode: x.kode, qty: x.qty, kondisi: x.kondisi || 'baik', keterangan: x.keterangan || '' }))
                );
              });
              tdKondisi.appendChild(ket);
            }
            tr.appendChild(tdKondisi);
          }

          const tdQty = el('td');
          const inp = el('input', 'form-control form-control-sm');
          inp.type = 'number'; inp.min = 1; inp.max = b.stok; inp.value = b.qty || 1; inp.disabled = invalid;
          inp.addEventListener('change', function () { ubahQty(b, inp.value); });
          tdQty.appendChild(inp);
          tr.appendChild(tdQty);

          const tdAksi = el('td');
          const btn = el('button', 'btn btn-sm btn-danger');
          btn.type = 'button';
          btn.innerHTML = '<i class="fa fa-trash"></i>';
          btn.addEventListener('click', function () { hapus(b); });
          tdAksi.appendChild(btn);
          tr.appendChild(tdAksi);

          tbody.appendChild(tr);
        });
      }

      const valid = state.daftar.filter(function (b) { return b.status === VALID; });
      $('submit').disabled = !$('siswa-id').value || valid.length === 0;
      $('barcodes').value = JSON.stringify(valid.map(function (b) {
        return cfg.prefix === 'pg'
          ? { kode: b.kode, qty: b.qty, kondisi: b.kondisi || 'baik', keterangan: b.keterangan || '' }
          : { kode: b.kode, qty: b.qty };
      }));
    }

    function ubahQty(b, value) {
      let qty = parseInt(value, 10);
      if (qty > b.stok) {
        toast('warning', 'Qty maksimal ' + b.stok);
        qty = b.stok;
      } else if (isNaN(qty) || qty < 1) {
        qty = 1;
      }
      b.qty = qty;
      renderTable();
    }

    function hapus(b) {
      const i = state.daftar.indexOf(b);
      if (i > -1) state.daftar.splice(i, 1);
      renderTable();
    }

    /* ---------- siswa ---------- */
    function tampilSiswa(data) {
      if (!data || !data.id) { clearSiswa(); return; }
      $('siswa-id').value = data.id;
      $('nisn').textContent = data.nisn || '-';
      $('nama').textContent = data.nama || '-';
      $('kelas').textContent = data.kelas || '-';
      $('search').style.display = 'none';
      $('info').style.display = 'block';
      $('result').replaceChildren();
      renderTable();
      if (cfg.fokusTanggal) $('tanggal').focus();
    }

    function clearSiswa() {
      $('siswa-id').value = '';
      $('search').value = '';
      $('search').style.display = 'block';
      $('info').style.display = 'none';
      $('result').replaceChildren();
      renderTable();
      $('search').focus();
    }

    function fetchSiswaByNisn(nisn) {
      fetch(URL_SISWA_NISN + '/' + encodeURIComponent(nisn), { headers: HEADERS })
        .then(function (res) {
          if (!res.ok) {
            throw new Error(res.status === 404 ? ('NISN ' + nisn + ' tidak ditemukan (404).') : ('Server error: ' + res.status));
          }
          return res.json();
        })
        .then(function (data) {
          if (data && data.id) {
            if (cfg.cekAktif && data.aktif === false) {
              Swal.fire({ icon: 'error', title: 'Tidak dapat meminjam', text: data.pesan || 'Anggota sudah tidak aktif/lulus' });
              clearSiswa();
              return;
            }
            toast('success', 'Siswa ditemukan: ' + data.nama + ' (NISN: ' + data.nisn + ')');
            tampilSiswa(data);
          } else {
            toast('error', 'NISN ' + nisn + ' tidak ditemukan');
            clearSiswa();
          }
        })
        .catch(function (err) {
          console.error(err);
          toast('error', 'Terjadi kesalahan server');
          clearSiswa();
        });
    }

    // Pengembalian: cari siswa yang sedang meminjam buku yang discan
    function fetchSiswaByBuku(kode) {
      fetch(URL_SISWA_BUKU + '/' + encodeURIComponent(kode), { headers: HEADERS })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          const ul = $('result');
          ul.replaceChildren();

          if (data.length === 1) {
            tampilSiswa({ id: data[0].id, nisn: data[0].nisn, nama: data[0].nama, kelas: data[0].kelas || '-' });
            return;
          }
          if (data.length > 1) {
            ul.appendChild(el('li', 'list-group-item active', '📌 Siswa yang sedang meminjam buku ini'));
            data.forEach(function (s) {
              const li = el('li', 'list-group-item list-group-item-action', s.nisn + ' - ' + s.nama + ' (' + (s.kelas || '-') + ')');
              Object.assign(li.dataset, { id: s.id, nisn: s.nisn, nama: s.nama, kelas: s.kelas || '-' });
              ul.appendChild(li);
            });
            $('search').focus();
            return;
          }
          ul.appendChild(el('li', 'list-group-item disabled', 'Tidak ada siswa yang sedang meminjam buku ini'));
        })
        .catch(function () { toast('error', 'Gagal mengambil data siswa peminjam'); });
    }

    /* ---------- buku ---------- */
    function prosesBuku(kode) {
      const existing = state.daftar.find(function (b) { return b.kode === kode; });
      if (existing) {
        if (existing.status === VALID && existing.qty < existing.stok) {
          existing.qty++;
        } else if (existing.status.startsWith('❌')) {
          toast('info', 'Barcode ' + kode + ' sudah discan');
        } else {
          toast('warning', 'Stok hanya ' + existing.stok);
        }
        renderTable();
        return;
      }

      const item = { kode: kode, judul: '-', status: 'Loading...', qty: 1, stok: 1 };
      state.daftar.push(item);
      renderTable();

      fetch(URL_BUKU + '/' + encodeURIComponent(kode), { headers: HEADERS })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (data && data.judul) {
            item.judul = data.judul;
            item.stok = data.stok || 1;
            item.status = VALID;
            if (cfg.autoSiswaDariBuku && state.daftar.length === 1 && !$('siswa-id').value) {
              fetchSiswaByBuku(kode);
            }
          } else {
            item.judul = '-';
            item.status = '❌ Tidak ditemukan';
            item.stok = 0;
          }
          renderTable();
        })
        .catch(function () {
          item.status = '❌ Error koneksi';
          item.stok = 0;
          renderTable();
        });
    }

    function prosesInput(kode) {
      kode = kode.replace(/[^0-9]/g, '');
      if (kode.length === 12) {
        prosesBuku(kode + hitungCheckDigitEAN13(kode));
      } else if (kode.length === EAN13_LENGTH) {
        prosesBuku(kode);
      } else {
        Swal.fire({
          icon: 'warning',
          title: 'Barcode Tidak Valid!',
          text: 'Barcode harus 12/13 digit untuk Buku. Untuk Siswa, arahkan kursor ke kolom siswa lalu scan di sana.'
        });
      }
    }

    // Scanner USB = ketikan cepat + Enter, hanya ditangkap kalau tidak sedang mengetik di kolom isian
    function handleKey(e) {
      const a = document.activeElement;
      if (a && (['INPUT', 'TEXTAREA', 'SELECT'].indexOf(a.tagName) > -1 || a.isContentEditable)) return;
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      if (document.body.classList.contains('modal-open')) return;
      if (e.key.length !== 1 && e.key !== 'Enter') return;

      if (e.key === 'Enter') {
        if (state.buffer.length === 0) return; // Enter biasa (mis. menekan tombol) dibiarkan
        e.preventDefault();
        if (state.buffer.length >= 10) prosesInput(state.buffer.trim());
        state.buffer = '';
        return;
      }

      e.preventDefault();
      state.buffer += e.key;
      clearTimeout(state.timer);
      state.timer = setTimeout(function () { state.buffer = ''; }, 300);
    }

    /* ---------- pencarian siswa ---------- */
    function renderHasil(data) {
      const ul = $('result');
      ul.replaceChildren();
      if (!data.length) {
        ul.appendChild(el('li', 'list-group-item disabled', 'Tidak ada hasil'));
        return;
      }
      data.forEach(function (s) {
        const label = s.nisn + ' - ' + s.nama;
        let li;
        if (cfg.blokirNonaktif && s.status && s.status !== 'active') {
          li = el('li', 'list-group-item disabled text-muted', label + ' ');
          li.appendChild(el('span', 'badge bg-secondary', LABEL_STATUS[s.status] || s.status));
        } else {
          li = el('li', 'list-group-item list-group-item-action', label);
          Object.assign(li.dataset, { id: s.id, nisn: s.nisn, nama: s.nama, kelas: s.kelas || '-' });
        }
        ul.appendChild(li);
      });
    }

    function cariSiswa(q) {
      const mine = ++state.seq;
      fetch(URL_SISWA_SEARCH + '?q=' + encodeURIComponent(q), { headers: HEADERS })
        .then(function (res) { return res.json(); })
        .then(function (data) { if (mine === state.seq) renderHasil(data); })
        .catch(function () {});
    }

    function init() {
      const search = $('search');

      search.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const v = search.value.trim();
        if (v.length === NISN_LENGTH && /^\d+$/.test(v)) {
          fetchSiswaByNisn(v);
        } else if (v.length > 0) {
          const first = $('result').querySelector('li[data-id]:not(.disabled)');
          if (first) {
            first.click();
          } else {
            toast('info', 'Silakan pilih siswa dari daftar hasil pencarian, atau masukkan/scan NISN 10 digit.');
          }
        }
      });

      search.addEventListener('input', function () {
        if ($('info').style.display !== 'none') return; // siswa sudah terpilih
        const q = search.value;
        clearTimeout(state.debounce);
        if (q.length > 1) {
          state.debounce = setTimeout(function () { cariSiswa(q); }, 250);
        } else {
          state.seq++;
          $('result').replaceChildren();
          if (q.length === 0) clearSiswa();
        }
      });

      $('result').addEventListener('click', function (e) {
        const li = e.target.closest('li[data-id]');
        if (!li || li.classList.contains('disabled')) return;
        tampilSiswa({ id: li.dataset.id, nisn: li.dataset.nisn, nama: li.dataset.nama, kelas: li.dataset.kelas });
      });

      pane.querySelectorAll('[data-clear="' + cfg.prefix + '"]').forEach(function (b) {
        b.addEventListener('click', clearSiswa);
      });

      // tanggal sudah dipilih -> lepas fokus supaya scanner buku kembali aktif
      if (cfg.fokusTanggal) {
        $('tanggal').addEventListener('change', function () { this.blur(); });
      }

      renderTable();
    }

    init();
    return { isActive: isActive, handleKey: handleKey };
  }

  const pinjam  = buatModul({ prefix: 'pj', pane: 'tab-pinjam',  cekAktif: true,  blokirNonaktif: true,  fokusTanggal: true,  autoSiswaDariBuku: false });
  const kembali = buatModul({ prefix: 'pg', pane: 'tab-kembali', cekAktif: false, blokirNonaktif: false, fokusTanggal: false, autoSiswaDariBuku: true  });

  document.addEventListener('keydown', function (e) {
    [pinjam, kembali].forEach(function (m) { if (m.isActive()) m.handleKey(e); });
  });

  /* ==================== TAB (ingat tab aktif) ==================== */
  const TAB_KEYS = ['daftar', 'pinjam', 'kembali', 'denda', 'export'];

  // Hapus massal daftar peminjaman dengan konfirmasi SweetAlert2
  (function () {
    const selectAll = document.getElementById('selectAllPinjam');
    const btn = document.getElementById('bulkHapusPinjamBtn');
    const form = document.getElementById('bulkHapusPinjamForm');
    if (!btn || !form) return;

    const getChecked = () => Array.from(document.querySelectorAll('.chk-pinjam:checked')).map(c => c.value);
    const syncBtn = () => { btn.disabled = getChecked().length === 0; };

    selectAll?.addEventListener('change', () => {
      document.querySelectorAll('.chk-pinjam').forEach(c => c.checked = selectAll.checked);
      syncBtn();
    });
    document.querySelectorAll('.chk-pinjam').forEach(c => c.addEventListener('change', syncBtn));

    btn.addEventListener('click', () => {
      const ids = getChecked();
      if (ids.length === 0) return;
      Swal.fire({
        title: 'Batalkan & Hapus Peminjaman?',
        text: `Anda akan membatalkan/menghapus ${ids.length} transaksi peminjaman terpilih. Stok buku akan dikembalikan.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#B22222',
        cancelButtonColor: '#A9A9A9',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal'
      }).then((result) => {
        if (!result.isConfirmed) return;
        form.querySelectorAll('input[name="selected[]"]').forEach(el => el.remove());
        ids.forEach(id => {
          const i = document.createElement('input');
          i.type = 'hidden'; i.name = 'selected[]'; i.value = id;
          form.appendChild(i);
        });
        form.submit();
      });
    });
  })();
  const tabEksplisit = @json($tab_eksplisit ?? null);
  const tabServer = tabEksplisit || 'daftar';

  function showTab(key) {
    const btn = document.getElementById('tab-' + key + '-btn');
    if (btn && window.bootstrap) bootstrap.Tab.getOrCreateInstance(btn).show();
  }

  document.querySelectorAll('#sirkulasi-tabs [data-bs-toggle="tab"]').forEach(function (btn) {
    btn.addEventListener('shown.bs.tab', function (e) {
      const key = e.target.dataset.tab;
      history.replaceState(null, '', location.pathname + location.search + '#' + key);
      try { sessionStorage.setItem('sirkulasiTab', key); } catch (err) {}
    });
  });

  document.querySelectorAll('[data-go-tab]').forEach(function (b) {
    b.addEventListener('click', function () { showTab(b.dataset.goTab); });
  });

  (function pilihTabAwal() {
    const hash = location.hash.replace('#', '');
    let awal = null;
    if (TAB_KEYS.indexOf(hash) > -1) {
      awal = hash;                       // 1) hash di URL (paginasi, tautan langsung)
    } else if (tabEksplisit) {
      awal = tabEksplisit;               // 2) menu lama (/pengembalian, /denda, ...)
    } else {
      try { awal = sessionStorage.getItem('sirkulasiTab'); } catch (err) {}  // 3) tab terakhir (setelah simpan/redirect)
    }
    if (awal && TAB_KEYS.indexOf(awal) > -1 && awal !== tabServer) showTab(awal);
  })();

  /* ==================== EXPORT ==================== */
  const exToday = document.getElementById('export-today');
  const exRange = document.getElementById('export-range');
  exToday.addEventListener('change', function () {
    exRange.querySelectorAll('input').forEach(function (i) { i.disabled = exToday.checked; });
  });
  document.getElementById('form-export').addEventListener('submit', function (e) {
    const start = document.getElementById('export-start').value;
    const end = document.getElementById('export-end').value;
    if (!exToday.checked && (!start || !end)) {
      e.preventDefault();
      Swal.fire({ icon: 'warning', title: 'Oops...', text: 'Pilih Hari Ini atau isi Range Tanggal terlebih dahulu!', confirmButtonText: 'OK' });
    }
  });

  /* ==================== HAPUS PEMINJAMAN ==================== */
  window.confirmationHapusData = function (url) {
    Swal.fire({
      title: 'Apakah Anda Yakin?',
      text: 'Data yang dipilih akan dihapus dari sistem!',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#B22222',
      cancelButtonColor: '#A9A9A9',
      confirmButtonText: 'Ya'
    }).then(function (result) {
      if (result.isConfirmed) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = url;
        form.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}"><input type="hidden" name="_method" value="DELETE">';
        document.body.appendChild(form);
        form.submit();
      }
    });
  };

  /* ==================== DENDA: konfirmasi bayar & dispensasi ==================== */
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function rincian(f) {
    return '<div class="text-start">' +
      '<div><b>Siswa</b>: ' + esc(f.dataset.siswa) + '</div>' +
      '<div><b>Buku</b>: ' + esc(f.dataset.buku) + '</div>' +
      '<div><b>Total</b>: ' + esc(f.dataset.total) + '</div></div>';
  }

  document.addEventListener('submit', function (e) {
    const form = e.target;

    if (form.classList.contains('form-bayar')) {
      e.preventDefault();
      Swal.fire({
        title: 'Catat pembayaran denda?', html: rincian(form), icon: 'question',
        showCancelButton: true, confirmButtonText: 'Ya, catat lunas', cancelButtonText: 'Batal',
        confirmButtonColor: '#198754', reverseButtons: true
      }).then(function (r) { if (r.isConfirmed) form.submit(); });
      return;
    }

    if (form.classList.contains('form-dispensasi')) {
      e.preventDefault();
      Swal.fire({
        title: 'Hapus denda ini?',
        html: rincian(form) + '<div class="mt-2 text-muted fs-sm">Denda akan ditandai dispensasi dan tidak ditagih.</div>',
        icon: 'warning', showCancelButton: true, confirmButtonText: 'Ya, hapus denda', cancelButtonText: 'Batal',
        confirmButtonColor: '#ffc107', reverseButtons: true,
        target: form.closest('.modal') // render di dalam modal supaya fokus tidak direbut Bootstrap
      }).then(function (r) { if (r.isConfirmed) form.submit(); });
    }
  });

  /* ==================== PESAN SESI ==================== */
  @if (session('success'))
    toast('success', @json(session('success')));
  @endif
  @if ($errors->any())
    Swal.fire({
      icon: 'error',
      title: 'Periksa kembali',
      html: @json('<ul class="text-start mb-0 fs-sm">' . collect($errors->all())->map(fn ($e) => '<li>' . e($e) . '</li>')->implode('') . '</ul>')
    });
  @endif
})();
</script>
@endsection