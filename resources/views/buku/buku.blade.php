@extends('layouts.app')
@section('content')
<style>
  .tab-switch .btn.active {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: #fff;
  }

  /* ===== RESPONSIVE ===== */
  #tab-katalog .block-header, #tab-faktur .block-header { flex-wrap: wrap; gap: .5rem; }
  #tab-katalog .block-options { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

  /* baris item di modal faktur */
  .faktur-row .fr-kode  { width: 160px; }
  .faktur-row .fr-judul { flex: 1 1 160px; min-width: 160px; }
  .faktur-row .fr-qty   { width: 90px; }
  .faktur-row .fr-harga { width: 130px; }

  /* HP: tab, pencarian, toolbar, aksi massal */
  @media (max-width: 575.98px) {
    .tab-switch { width: 100%; }
    .tab-switch .btn { flex: 1 1 50%; }

    .search-group { flex-wrap: wrap; }
    .search-group .form-control { flex: 1 1 calc(100% - 3rem); }
    .search-group .form-select { max-width: none !important; flex: 1 1 100%; margin-top: .5rem; border-radius: .375rem !important; }
    .search-group .btn { flex: 1 1 100%; margin-top: .5rem; border-radius: .375rem !important; }

    .toolbar-actions .btn { flex: 1 1 auto; }
    .toolbar-actions > form { flex: 1 1 auto; }
    .toolbar-actions > form .btn { width: 100%; }

    /* .block-options bawaan OneUI = flex:none (selebar isinya), makanya form di dalamnya meluber */
    #tab-katalog .block-header { min-width: 0; }
    #tab-katalog .block-options { flex: 1 1 100% !important; width: 100%; min-width: 0; padding-left: 0 !important; margin-left: 0 !important; }
    #bulkKategoriForm, #bulkDownloadForm { width: 100%; max-width: 100%; margin-right: 0 !important; }
    #bulkKategoriForm { flex-wrap: nowrap; }
    #bulkKategoriForm select { flex: 1 1 0; min-width: 0; width: auto !important; }
    #bulkKategoriForm .btn { flex: 0 0 auto; }

    .faktur-row .fr-kode, .faktur-row .fr-judul { width: 100%; flex: 1 1 100%; }
    .faktur-row .fr-qty   { width: auto; flex: 1 1 30%; }
    .faktur-row .fr-harga { width: auto; flex: 1 1 50%; }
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
    .table-stack td.stack-title { order: -1; display: block; text-align: left !important; padding-right: 2rem !important; }
    .table-stack td.stack-actions,
    .table-stack td.stack-full { display: block; text-align: center !important; }
    .table-stack td.stack-title::before,
    .table-stack td.stack-actions::before,
    .table-stack td.stack-full::before,
    .table-stack td.stack-check::before { display: none; }
    .table-stack td.stack-actions { margin-top: .35rem; padding-top: .6rem !important; border-top: 1px dashed var(--bs-border-color, #dee2e6) !important; }
    .table-stack td.stack-check { position: absolute; top: .6rem; right: .85rem; width: auto; display: block; padding: 0 !important; }
    .table-stack td.stack-hide { display: none; }
    .table-stack td .stack-value { min-width: 0; text-align: right; }
  }
</style>
<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
    @include('layouts.sidebar')
    @include('layouts.header')

    <main id="main-container">

      {{-- <div class="bg-primary-darker">
        <div class="content py-3">
          <div class="d-lg-none">
            <button type="button" class="btn w-100 btn-alt-secondary d-flex justify-content-between align-items-center" data-toggle="class-toggle" data-target="#main-navigation" data-class="d-none">
              Menu
              <i class="fa fa-bars"></i>
            </button>
          </div>
          @include('admin.layouts.navbar') --}}

      <div class="content">

        {{-- ========== HEADER + TAB ========== --}}
        <div class="block block-rounded">
          <div class="block-content py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

              <div class="d-flex align-items-center gap-3">
                <i class="fa fa-fw fa-book-open text-primary fs-2"></i>
                <div>
                  <h3 class="h4 fw-bold mb-0">Manajemen Stok &amp; Pembelian Buku</h3>
                  <p class="text-muted fs-sm mb-0">Katalog buku dan catatan pengadaan (faktur) dikelola terpisah.</p>
                </div>
              </div>

              <div class="btn-group tab-switch" role="tablist">
                <button type="button" class="btn btn-sm btn-alt-secondary active" id="tab-katalog-btn"
                        data-bs-toggle="tab" data-bs-target="#tab-katalog" role="tab" aria-selected="true">
                  <i class="fa fa-fw fa-book me-1"></i>Katalog Buku ({{ $total_buku }})
                </button>
                <button type="button" class="btn btn-sm btn-alt-secondary" id="tab-faktur-btn"
                        data-bs-toggle="tab" data-bs-target="#tab-faktur" role="tab" aria-selected="false">
                  <i class="fa fa-fw fa-file-invoice me-1"></i>Faktur Pembelian ({{ $total_faktur ?? 0 }})
                </button>
              </div>

            </div>
          </div>
        </div>

        <div class="tab-content">

          {{-- =====================================================
               TAB 1: KATALOG BUKU (data master)
               ===================================================== --}}
          <div class="tab-pane fade show active" id="tab-katalog" role="tabpanel">

            {{-- Banner ringkasan --}}
            <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3" role="alert">
              <div class="fs-sm">
                <strong>Sinkronisasi otomatis stok &amp; faktur.</strong>
                Setiap faktur pembelian yang disimpan menambah jumlah stok buku di katalog. Data buku lama tetap aman.
              </div>
              <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="badge bg-primary-light text-light">Bacaan: {{ number_format($total_bacaan ?? 0, 0, ',', '.') }} Eks</span>
                <span class="badge bg-warning-light text-warning">Paket: {{ number_format($total_paket ?? 0, 0, ',', '.') }} Eks</span>
                <span class="badge bg-danger-light text-danger">Rusak: {{ number_format($total_rusak ?? 0, 0, ',', '.') }} Eks</span>
                <span class="fw-bold text-nowrap">Total Tersedia: {{ number_format($total_eksemplar ?? 0, 0, ',', '.') }} Eks</span>
              </div>
            </div>

            {{-- Filter Cepat Jenis Koleksi --}}
            <div class="d-flex flex-wrap gap-2 mb-3 bg-white border rounded-4 shadow-sm p-2">
              <a href="{{ route($prefix . '.buku', request()->only('q', 'kategori', 'kondisi')) }}"
                 class="btn btn-sm {{ empty($jenis) ? 'btn-primary' : 'btn-alt-secondary' }}">
                Semua Koleksi
              </a>
              <a href="{{ route($prefix . '.buku', array_merge(request()->only('q', 'kategori', 'kondisi'), ['jenis' => 'bacaan'])) }}"
                 class="btn btn-sm {{ ($jenis ?? '') === 'bacaan' ? 'btn-primary' : 'btn-alt-secondary' }}">
                <i class="fa fa-book me-1"></i> Buku Bacaan
              </a>
              <a href="{{ route($prefix . '.buku', array_merge(request()->only('q', 'kategori', 'kondisi'), ['jenis' => 'paket'])) }}"
                 class="btn btn-sm {{ ($jenis ?? '') === 'paket' ? 'btn-warning' : 'btn-alt-secondary' }}">
                <i class="fa fa-layer-group me-1"></i> Buku Paket (Teks/BOS)
              </a>
            </div>

{{-- Toolbar katalog --}}
<div class="block block-rounded">
  <div class="block-content py-3">
    <div class="d-flex flex-column flex-xl-row align-items-xl-center gap-3">

      {{-- Cari & filter --}}
      <form action="{{ route($prefix . '.buku') }}" method="GET" class="flex-grow-1 m-0" style="min-width:0">
        @if(!empty($jenis))<input type="hidden" name="jenis" value="{{ $jenis }}">@endif
        <div class="row g-2 flex-column flex-md-row flex-md-nowrap">
          <div class="col-md" style="min-width:0">
            <div class="input-group flex-nowrap">
              <span class="input-group-text bg-body"><i class="fa fa-fw fa-search"></i></span>
              <input type="text" class="form-control" name="q" value="{{ request('q') }}" placeholder="Cari judul, kode/barcode, pengarang, ISBN..." aria-label="Cari buku">
              @if (request()->filled('q') || request()->filled('kategori') || request()->filled('kondisi'))
                <a href="{{ route($prefix . '.buku', array_filter(['jenis' => $jenis ?? null])) }}"
                   class="btn btn-alt-secondary" title="Reset pencarian" aria-label="Reset pencarian">
                  <i class="fa fa-fw fa-times"></i>
                </a>
              @endif
              <button class="btn btn-primary" type="submit">Cari</button>
            </div>
          </div>
          <div class="col-md-auto">
            <select name="kategori" class="form-select" style="min-width:180px" onchange="this.form.submit()" aria-label="Filter kategori">
              <option value="">Semua Kategori</option>
              @foreach (($kategori_list ?? []) as $k)
                <option value="{{ $k->id }}" {{ (string) request('kategori') === (string) $k->id ? 'selected' : '' }}>{{ $k->nama }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-auto">
            <select name="kondisi" class="form-select" style="min-width:150px" onchange="this.form.submit()" aria-label="Filter kondisi">
              <option value="">Semua Kondisi</option>
              <option value="baik" {{ ($kondisi ?? '') === 'baik' ? 'selected' : '' }}>Kondisi Baik</option>
              <option value="rusak" {{ ($kondisi ?? '') === 'rusak' ? 'selected' : '' }}>Ada Eksemplar Rusak</option>
            </select>
          </div>
        </div>
      </form>

      {{-- Aksi --}}
      <div class="d-flex flex-wrap gap-2 toolbar-actions flex-shrink-0">
        <button type="button" class="btn btn-alt-secondary text-nowrap" data-bs-toggle="modal" data-bs-target="#modal-scan">
          <i class="fa fa-fw fa-barcode me-1"></i>Scan
        </button>

        <div class="dropdown">
          <button type="button" class="btn btn-alt-success dropdown-toggle text-nowrap" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fa fa-fw fa-file-excel me-1"></i>Excel
          </button>
          <div class="dropdown-menu dropdown-menu-end">
            @can('faktur.kelola')
            <button type="button" class="dropdown-item" onclick="document.getElementById('fileInput').click();">
              <i class="fa fa-fw fa-file-import me-2"></i>Import data buku
            </button>
            @endcan
            <a class="dropdown-item" href="{{ route($prefix . '.buku.export', request()->only('q', 'kategori', 'jenis', 'kondisi')) }}">
              <i class="fa fa-fw fa-file-export me-2"></i>Export data buku (.xlsx)
            </a>
            <div class="dropdown-divider"></div>
            <a class="dropdown-item" href="{{ route($prefix . '.format_buku') }}">
              <i class="fa fa-fw fa-download me-2"></i>Unduh template import
            </a>
          </div>
        </div>

        @can('faktur.kelola')
        <button type="button" class="btn btn-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#modal-block-vcenter-extra-large-tambah">
          <i class="fa fa-fw fa-plus me-1"></i>Tambah Judul Baru
        </button>
        @endcan
      </div>

    </div>
  </div>

  {{-- Form import (tersembunyi) --}}
  <form action="{{ route($prefix . '.import') }}" method="POST" enctype="multipart/form-data" id="importForm" class="d-none">
    @csrf
    <input type="file" name="file" id="fileInput" accept=".xlsx,.xls,.csv" required>
  </form>
</div>

            {{-- Tabel katalog --}}
            <div class="block block-rounded">
              <div class="block-header block-header-default">
                <h3 class="block-title">List Buku (Total : {{ $total_buku }})</h3>
                <div class="block-options">
                  {{-- Aksi massal: set kategori untuk buku terpilih --}}
                  <form id="bulkKategoriForm" action="{{ route($prefix . '.buku.bulk_kategori') }}" method="POST" class="d-inline-flex align-items-center gap-1 m-0 me-3">
                    @csrf
                    <select name="kategori_id" class="form-select form-select-sm" style="width: 170px;" required>
                      <option value="" disabled selected>Set kategori...</option>
                      @foreach (($kategori_list ?? []) as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                      @endforeach
                    </select>
                    <button type="submit" id="bulkKategoriBtn" class="btn btn-sm btn-alt-warning text-nowrap" disabled>
                      <i class="fa fa-fw fa-tags me-1"></i>Terapkan
                    </button>
                  </form>

                  <form id="bulkDownloadForm" action="{{ route($prefix . '.downloadBulkBarcode') }}" method="POST" target="_blank" class="d-inline-flex align-items-center m-0 me-2">
                    @csrf
                    <span id="selectedCount" class="me-2 text-muted fw-semibold fs-sm"></span>
                    <button type="submit" id="downloadBtn" class="btn btn-sm btn-alt-info text-nowrap" title="Download Barcode Terpilih" disabled>
                      <i class="fa fa-fw fa-barcode me-1"></i>Download Barcode
                    </button>
                  </form>

                  @can('faktur.kelola')
                  <form id="bulkHapusForm" action="{{ route($prefix . '.buku.bulk_hapus') }}" method="POST" class="d-inline-flex align-items-center m-0">
                    @csrf
                    <button type="button" id="bulkHapusBtn" class="btn btn-sm btn-alt-danger text-nowrap" title="Hapus Buku Terpilih" disabled>
                      <i class="fa fa-fw fa-trash me-1"></i>Hapus Terpilih
                    </button>
                  </form>
                  @endcan
                </div>
              </div>

              <div class="block-content p-0">
                <div class="d-md-none px-3 pt-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="select-all-mobile">
                    <label class="form-check-label fs-sm" for="select-all-mobile">Pilih semua di halaman ini</label>
                  </div>
                </div>
                <div class="table-responsive">
                  <table class="table table-vcenter table-hover table-stack mb-0">
                    <thead class="bg-body-light">
                      <tr>
                        <th class="text-center" style="width: 90px;">
                          <input type="checkbox" id="select-all"><br><small>Pilih</small>
                        </th>
                        <th class="text-center" style="width: 70px;">No</th>
                        <th style="width: 170px;">No Barcode</th>
                        <th>Judul &amp; Informasi</th>
                        <th style="width: 200px;">Kategori &amp; Rak</th>
                        <th class="text-center" style="width: 90px;">Jumlah</th>
                        <th style="width: 190px;">Harga Beli &amp; Sumber Dana</th>
                        <th class="text-center" style="width: 120px;">Status</th>
                        <th class="text-center" style="width: 240px;">Aksi</th>
                      </tr>
                    </thead>
                    <tbody>
                      @forelse ($buku as $list_buku)
                        <tr>
                          <td class="text-center stack-check" data-label="Pilih">
<input type="checkbox" name="selected[]" value="{{ $list_buku->id }}" class="checkbox-buku">
                          </td>
                          <td class="fw-semibold fs-sm text-center stack-hide" data-label="No">{{ $buku->firstItem() + $loop->index }}</td>
                          <td class="fw-semibold fs-sm" data-label="No Barcode">{{ $list_buku->no_barcode }}</td>
                          <td class="stack-title">
<div class="fw-semibold fs-sm">
  {{ $list_buku->judul }}
  @if(($list_buku->collection_type ?? 'bacaan') === 'paket')
    <span class="badge bg-warning-light text-warning ms-1">Paket{{ $list_buku->kelas_sasaran ? ' ' . $list_buku->kelas_sasaran : '' }}</span>
  @else
    <span class="badge bg-primary-light text-primary ms-1">Bacaan</span>
  @endif
</div>
                            <div class="text-muted fs-xs">
                              {{ $list_buku->pengarang ?: '-' }}@if($list_buku->penerbit) &middot; {{ $list_buku->penerbit }}@endif
                              @if($list_buku->tahun_terbit) ({{ $list_buku->tahun_terbit }})@endif
                              @if($list_buku->mapel) &middot; Mapel: {{ $list_buku->mapel }}@endif
                            </div>
                          </td>
                          <td data-label="Kategori &amp; Rak">
<div class="stack-value">
@if (optional($list_buku->kategori)->nama)
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-2 rounded-pill bg-primary-light text-primary">{{ $list_buku->kategori->nama }}</span>
                            @else
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-2 rounded-pill bg-secondary-light text-secondary">Belum dikategorikan</span>
                            @endif
                            @if($list_buku->rusak_count > 0)
                              <span class="badge bg-danger-light text-danger ms-1">Rusak: {{ $list_buku->rusak_count }}</span>
                            @endif
                            <div class="text-muted fs-xs mt-1">Lokasi rak : <i class="fa fa-fw fa-location-dot me-1"></i>{{ $list_buku->lokasi_rak ?: '-' }}</div>
                          </div>
</td>
                          <td class="fw-semibold fs-sm text-center" data-label="Jumlah">{{ $list_buku->stok }}</td>
                          <td class="fs-sm" data-label="Harga Beli &amp; Sumber Dana">
<div class="stack-value">
{{-- dari faktur terakhir buku ini; buku lama tanpa faktur tampil "-" --}}
                            @if (!is_null($list_buku->harga_beli_terakhir))
                              <div class="fw-semibold">Rp {{ number_format($list_buku->harga_beli_terakhir, 0, ',', '.') }}</div>
                              @if ($list_buku->sumber_dana_terakhir)
                                <span class="fs-xs fw-semibold d-inline-block py-1 px-2 rounded-pill bg-info-light text-info">{{ $list_buku->sumber_dana_terakhir }}</span>
                              @endif
                            @else
                              <span class="text-muted">-</span>
                            @endif
                          </div>
</td>
                          <td class="text-center" data-label="Status">
@if ($list_buku->status == 'Dipinjam')
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-success-light text-success">{{ $list_buku->status }}</span>
                            @elseif ($list_buku->status == 'Tersedia')
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-info-light text-primary">{{ $list_buku->status }}</span>
                            @else
                              <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-secondary-light text-secondary">{{ $list_buku->status }}</span>
                            @endif
                          </td>
                          <td class="text-text-center stack-actions" data-label="Aksi">
                            <div class="btn-group">
                              <button class="btn btn-sm btn-alt-info me-1" title="Detail & Pratinjau Buku" data-bs-toggle="modal" data-bs-target="#modal-block-vcenter-extra-large-detail-{{ $list_buku->id }}">
                                <i class="fa fa-info"></i>
                              </button>
                              <a href="{{ route($prefix . '.downloadBarcodeSatuan', $list_buku->id) }}" class="btn btn-sm btn-alt-secondary" title="Download Barcode">
                                <i class="fa fa-barcode"></i>
                              </a>
                              @can('faktur.kelola')
                              <button class="btn btn-sm btn-alt-warning me-1" title="Edit" data-bs-toggle="modal" data-bs-target="#modal-block-vcenter-extra-large-tambah-{{ $list_buku->id }}">
                                <i class="fa fa-pencil"></i>
                              </button>
                              <button class="btn btn-sm btn-alt-danger me-1" title="Catat Buku Rusak" data-bs-toggle="modal" data-bs-target="#modal-rusak-{{ $list_buku->id }}">
                                <i class="fa fa-triangle-exclamation"></i>
                              </button>
                              @endcan
                              @can('stok.koreksi')
                              <button class="btn btn-sm btn-alt-secondary me-1" title="Sesuaikan Stok" data-bs-toggle="modal" data-bs-target="#modal-stok-{{ $list_buku->id }}">
                                <i class="fa fa-boxes-stacked"></i>
                              </button>
                              @endcan
                              @can('faktur.kelola')
                              <button class="btn btn-sm btn-alt-danger me-1" title="Hapus" onclick="confirmationHapusData('{{ route($prefix . '.hapus_buku', $list_buku->id) }}')">
                                <i class="fa fa-trash"></i>
                              </button>
                              @endcan
                            </div>
                          </td>
                        </tr>
                      @empty
                        <tr>
                          <td colspan="9" class="text-center text-danger fw-semibold fs-sm py-4 stack-full">Buku kosong atau tidak ditemukan</td>
                        </tr>
                      @endforelse
                    </tbody>
                  </table>
                </div>
              </div>

              <div class="block-content block-content-full overflow-auto">
{{ $buku->links() }}
              </div>
            </div>
          </div>

          {{-- =====================================================
               TAB 2: FAKTUR PEMBELIAN (riwayat pengadaan)
               ===================================================== --}}
          <div class="tab-pane fade" id="tab-faktur" role="tabpanel">

            {{-- Toolbar faktur --}}
            <div class="block block-rounded">
              <div class="block-content py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                  <div>
                    <h3 class="h5 fw-bold mb-0">Rekapitulasi Faktur Pembelian Buku</h3>
                    <p class="text-muted fs-sm mb-0">Catatan transaksi pengadaan buku perpustakaan.</p>
                  </div>

                  <div class="d-flex flex-wrap align-items-center gap-2 toolbar-actions">
                    <a href="{{ route($prefix . '.faktur.template') }}" class="btn btn-sm btn-alt-secondary text-nowrap">
                      <i class="fa fa-fw fa-download me-1"></i>Template Excel
                    </a>

                    <form action="{{ route($prefix . '.faktur.import') }}" method="POST" enctype="multipart/form-data" id="importFakturForm" class="m-0">
                      @csrf
                      <input type="file" name="file" id="fileFakturInput" class="d-none" accept=".xlsx,.xls,.csv" required>
                      <button type="button" class="btn btn-sm btn-alt-success text-nowrap" onclick="document.getElementById('fileFakturInput').click();">
                        <i class="fa fa-fw fa-file-excel me-1"></i>Import Excel
                      </button>
                    </form>

                    <a href="{{ route($prefix . '.faktur.export') }}" class="btn btn-sm btn-success text-nowrap">
                      <i class="fa fa-fw fa-file-excel me-1"></i>Download Excel
                    </a>

                    <button type="button" class="btn btn-sm btn-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#modal-faktur-baru">
                      <i class="fa fa-fw fa-plus me-1"></i>Input Faktur Baru
                    </button>
                  </div>
                </div>
              </div>
            </div>

            {{-- Tabel faktur --}}
            <div class="block block-rounded">
              <div class="block-header block-header-default">
                <h3 class="block-title">List Faktur (Total : {{ $total_faktur ?? 0 }})</h3>
                <div class="block-options">
                  <form action="{{ route($prefix . '.buku') }}#faktur" method="GET" class="d-flex align-items-center gap-1 m-0">
                    @if(request()->filled('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
                    @if(request()->filled('kategori'))<input type="hidden" name="kategori" value="{{ request('kategori') }}">@endif
                    @if(request()->filled('jenis'))<input type="hidden" name="jenis" value="{{ request('jenis') }}">@endif
                    @if(request()->filled('kondisi'))<input type="hidden" name="kondisi" value="{{ request('kondisi') }}">@endif
                    <div class="input-group input-group-sm" style="min-width: 260px;">
                      <span class="input-group-text bg-body"><i class="fa fa-fw fa-search"></i></span>
                      <input type="text" name="faktur_q" value="{{ request('faktur_q') }}" class="form-control" placeholder="Cari faktur, judul buku, supplier...">
                      @if(request()->filled('faktur_q'))
                        <a href="{{ route($prefix . '.buku', request()->only('q', 'kategori', 'jenis', 'kondisi')) }}#faktur" class="btn btn-alt-secondary" title="Reset pencarian faktur">
                          <i class="fa fa-fw fa-times"></i>
                        </a>
                      @endif
                      <button type="submit" class="btn btn-primary">Cari</button>
                    </div>
                  </form>
                </div>
              </div>
              <div class="block-content p-0">
                <div class="table-responsive">
                  <table class="table table-vcenter table-hover table-stack mb-0">
                    <thead class="bg-body-light">
                      <tr>
                        <th class="text-center" style="width: 70px;">No</th>
                        <th style="width: 180px;">No Faktur</th>
                        <th style="width: 140px;">Tanggal</th>
                        <th>Daftar Buku</th>
                        <th style="width: 140px;">Sumber Dana</th>
                        <th class="text-center" style="width: 110px;">Jml Item</th>
                        <th class="text-end" style="width: 170px;">Total</th>
                        <th class="text-center" style="width: 140px;">Aksi</th>
                      </tr>
                    </thead>
                    <tbody>
                      @forelse (($faktur ?? []) as $f)
                        <tr>
                          <td class="fw-semibold fs-sm text-center stack-hide" data-label="No">{{ $faktur->firstItem() + $loop->index }}</td>
                          <td class="fw-semibold fs-sm stack-title">{{ $f->no_faktur }}</td>
                          <td class="fs-sm" data-label="Tanggal">{{ $f->tanggal->format('d M Y') }}</td>
                          <td class="fs-sm" data-label="Daftar Buku">
                            <div class="stack-value">
                              @forelse ($f->details->take(2) as $d)
                                <div class="text-truncate" style="max-width: 280px;">
                                  &bull; {{ optional($d->buku)->judul ?: '(buku dihapus)' }}
                                  <span class="text-muted fs-xs">({{ $d->qty }} eks)</span>
                                </div>
                              @empty
                                <span class="text-muted">-</span>
                              @endforelse
                              @if ($f->details->count() > 2)
                                <button type="button" class="btn btn-link btn-sm p-0 fs-xs text-primary"
                                        data-bs-toggle="modal" data-bs-target="#modal-faktur-detail-{{ $f->id }}">
                                  +{{ $f->details->count() - 2 }} buku lainnya (Lihat Detail)
                                </button>
                              @endif
                            </div>
                          </td>
                          <td class="fs-sm" data-label="Sumber Dana">
<span class="fs-xs fw-semibold d-inline-block py-1 px-2 rounded-pill bg-info-light text-info">{{ $f->sumber_dana }}</span>
                          </td>
                          <td class="fs-sm text-center" data-label="Jml Item">{{ $f->details_count }}</td>
                          <td class="fw-semibold fs-sm text-end" data-label="Total">Rp {{ number_format($f->total, 0, ',', '.') }}</td>
                          <td class="text-center stack-actions">
<div class="d-inline-flex flex-wrap justify-content-center gap-1">
<button type="button" class="btn btn-sm btn-alt-info js-bs-tooltip-enabled" title="Detail"
 data-bs-toggle="modal" data-bs-target="#modal-faktur-detail-{{ $f->id }}">
                                <i class="fa fa-fw fa-eye"></i>
                              </button>
                              <button type="button" class="btn btn-sm btn-alt-danger js-bs-tooltip-enabled" title="Hapus"
                                      onclick="confirmHapusFaktur('{{ route($prefix . '.faktur.hapus', $f->id) }}')">
                                <i class="fa fa-fw fa-trash"></i>
                              </button>
                            </div>
                          </td>
                        </tr>
                      @empty
                        <tr>
                          <td colspan="8" class="py-5 stack-full">
                            <div class="text-center">
                              <div class="d-inline-flex align-items-center justify-content-center rounded-3 mb-3 bg-body-light" style="width:56px;height:56px;">
                                <i class="fa fa-fw fa-file-invoice fs-4 text-primary"></i>
                              </div>
                              <h4 class="h5 fw-bold mb-1">Belum ada faktur pembelian</h4>
                              <p class="text-muted fs-sm mx-auto mb-0" style="max-width:420px;">
                                Catat pengadaan buku lewat "Input Faktur Baru" atau import dari Excel.
                                Stok buku akan bertambah otomatis sesuai jumlah di faktur.
                              </p>
                            </div>
                          </td>
                        </tr>
                      @endforelse
                    </tbody>
                  </table>
                </div>
              </div>

              @if (isset($faktur) && method_exists($faktur, 'links'))
                <div class="block-content block-content-full overflow-auto">
{{ $faktur->links() }}
                </div>
              @endif
            </div>
          </div>

        </div>{{-- /tab-content --}}
      </div>{{-- /content --}}

      {{-- ========== MODAL DETAIL, EDIT & SESUAIKAN STOK (di luar tabel) ========== --}}
      @foreach ($buku as $list_buku)
        <!-- Modal Detail -->
        <div class="modal fade" id="modal-block-vcenter-extra-large-detail-{{ $list_buku->id }}" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="block block-rounded block-transparent mb-0">
                <div class="block-header block-header-default">
                  <h3 class="block-title">Modal Detail Buku</h3>
                  <div class="block-options">
                    <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                      <i class="fa fa-fw fa-times"></i>
                    </button>
                  </div>
                </div>
                <div class="block-content fs-sm mb-2">
                  <div class="row g-3">
                    <div class="col-12 col-md-7">
                      <div class="mb-2"><strong>Kode Buku:</strong> {{ $list_buku->kode_buku ?: '-' }}</div>
                      <div class="mb-2"><strong>No Barcode:</strong> <span class="font-monospace">{{ $list_buku->no_barcode }}</span></div>
                      <div class="mb-2"><strong>ISBN:</strong>
                        @if($list_buku->isbn)
                          {{ $list_buku->isbn }}
                        @else
                          <span class="badge bg-warning">Tanpa ISBN</span>
                        @endif
                      </div>
                      <div class="mb-2"><strong>Judul:</strong> {{ $list_buku->judul }}</div>
                      <div class="mb-2"><strong>Pengarang:</strong> {{ $list_buku->pengarang }}</div>
                      <div class="mb-2"><strong>Penerbit:</strong> {{ $list_buku->penerbit }}</div>
                      <div class="mb-2"><strong>Tahun Terbit:</strong> {{ $list_buku->tahun_terbit }}</div>
                      <div class="mb-2"><strong>Kategori:</strong> {{ optional($list_buku->kategori)->nama ?: 'Belum dikategorikan' }}@if($list_buku->sub_kategori) <span class="badge bg-info-light text-info">{{ $list_buku->sub_kategori }}</span>@endif</div>
                      <div class="mb-2"><strong>Lokasi Rak:</strong> {{ $list_buku->lokasi_rak }}</div>
                      <div class="mb-2"><strong>Status:</strong> {{ $list_buku->status }}</div>
                    </div>
                    <div class="col-12 col-md-5 text-center d-flex justify-content-center align-items-center">
                      @php
                        $barcodeCode = $list_buku->no_barcode;
                        $barcodeFmt  = preg_match('/^\d{12,13}$/', (string) $barcodeCode) ? 'EAN13' : 'C128';
                      @endphp
                      <div class="border rounded p-2 mb-3">
                        <div><strong>Barcode</strong></div>
                        <img src="data:image/png;base64,{{ DNS1D::getBarcodePNG($barcodeCode, $barcodeFmt, 2, 50, [0,0,0], true) }}" class="img-fluid" alt="barcode"><br>
                        <small class="font-monospace">{{ $barcodeCode }}</small>
                      </div>
                    </div>
                  </div>
                  <hr class="my-2">
                  <div class="fw-bold mb-2">Rincian Stok &amp; Kondisi Eksemplar</div>
                  <div class="row g-2 text-center mb-2">
                    <div class="col-4 col-md-2">
                      <div class="border rounded p-2 bg-body-light">
                        <div class="fs-5 fw-bold">{{ (int) $list_buku->stok_tercatat }}</div>
                        <div class="fs-xs text-muted">Stok Total</div>
                      </div>
                    </div>
                    <div class="col-4 col-md-2">
                      <div class="border rounded p-2">
                        <div class="fs-5 fw-bold text-success">{{ (int) ($list_buku->tersedia_count ?? 0) }}</div>
                        <div class="fs-xs text-muted">Tersedia</div>
                      </div>
                    </div>
                    <div class="col-4 col-md-2">
                      <div class="border rounded p-2">
                        <div class="fs-5 fw-bold text-info">{{ (int) ($list_buku->dipinjam_count ?? 0) }}</div>
                        <div class="fs-xs text-muted">Dipinjam</div>
                      </div>
                    </div>
                    <div class="col-4 col-md-2">
                      <div class="border rounded p-2">
                        <div class="fs-5 fw-bold text-warning">{{ (int) ($list_buku->rusak_perbaikan_count ?? 0) }}</div>
                        <div class="fs-xs text-muted">Rusak Ringan</div>
                      </div>
                    </div>
                    <div class="col-4 col-md-2">
                      <div class="border rounded p-2">
                        <div class="fs-5 fw-bold text-danger">{{ (int) ($list_buku->rusak_berat_count ?? 0) }}</div>
                        <div class="fs-xs text-muted">Rusak Berat</div>
                      </div>
                    </div>
                    <div class="col-4 col-md-2">
                      <div class="border rounded p-2">
                        <div class="fs-5 fw-bold text-secondary">{{ (int) ($list_buku->hilang_count ?? 0) }}</div>
                        <div class="fs-xs text-muted">Hilang</div>
                      </div>
                    </div>
                  </div>
                  @if($list_buku->damageLogs && $list_buku->damageLogs->isNotEmpty())
                    <div class="mt-2">
                      <div class="fw-semibold fs-xs text-uppercase text-muted mb-1">Catatan Kerusakan Terbaru</div>
                      <ul class="list-unstyled mb-0 fs-xs">
                        @foreach($list_buku->damageLogs as $dl)
                          <li>&bull; {{ optional($dl->tanggal)->format('d/m/Y') }} — <strong>{{ $dl->jenis_kerusakan === 'berat_permanen' ? 'Rusak Berat' : 'Rusak Ringan' }}</strong>: {{ $dl->keterangan }}@if($dl->siswa) ({{ $dl->siswa->nama }})@endif</li>
                        @endforeach
                      </ul>
                    </div>
                  @endif
                </div>
                <div class="block-content block-content-full text-end bg-body">
                  <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Close</button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Modal Edit -->
        <div class="modal fade" id="modal-block-vcenter-extra-large-tambah-{{ $list_buku->id }}" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="block block-rounded block-transparent mb-0">
                <div class="block-header block-header-default">
                  <h3 class="block-title">Modal Edit Buku</h3>
                  <div class="block-options">
                    <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                      <i class="fa fa-fw fa-times"></i>
                    </button>
                  </div>
                </div>
                <form class="space-y-4" action="{{ route($prefix . '.edit_buku') }}" method="POST">
                  @csrf
                  <input type="hidden" name="id" value="{{ $list_buku->id }}">
                  <div class="block-content fs-sm">
                    <div class="row">
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Kode Buku (Opsional)</label>
                        <input type="text" class="form-control font-monospace" name="kode_buku" placeholder="Biarkan kosong jika tidak dipakai" value="{{ $list_buku->kode_buku }}">
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">ISBN</label>
                        <input type="text" class="form-control" name="isbn" placeholder="Masukan isbn ..." value="{{ $list_buku->isbn }}">
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Judul <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="judul" placeholder="Masukan judul ..." value="{{ $list_buku->judul }}" required>
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Pengarang</label>
                        <input type="text" class="form-control" name="pengarang" placeholder="Masukan pengarang ..." value="{{ $list_buku->pengarang }}">
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Penerbit</label>
                        <input type="text" class="form-control" name="penerbit" placeholder="Masukan penerbit ..." value="{{ $list_buku->penerbit }}">
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Tahun Terbit</label>
                        <input type="text" class="form-control" name="tahun_terbit" placeholder="Masukan tahun terbit ..." value="{{ $list_buku->tahun_terbit }}">
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Lokasi Rak <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="lokasi_rak" placeholder="Masukan lokasi rak ..." value="{{ $list_buku->lokasi_rak }}">
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Kategori <span class="text-danger">*</span></label>
                        <select name="kategori_id" class="form-select" required>
                          @foreach (($kategori_list ?? []) as $k)
                            <option value="{{ $k->id }}" {{ $list_buku->kategori_id == $k->id ? 'selected' : '' }}>{{ $k->nama }}</option>
                          @endforeach
                        </select>
                        <small class="form-text text-muted">Mengubah kategori ke Buku Paket / Buku Bacaan otomatis memperbarui menu &amp; sirkulasi terkait.</small>
                      </div>
                      <div class="mb-4">
                        <label class="form-label">Sub-Kategori / Genre (Opsional)</label>
                        <input type="text" class="form-control" name="sub_kategori" value="{{ $list_buku->sub_kategori }}" placeholder="Mis. Fiksi, Non-Fiksi, Sains, Referensi">
                      </div>
                      <div class="mb-4">
                        <label class="form-label">Mata Pelajaran (untuk Buku Paket)</label>
                        <input type="text" class="form-control" name="mapel" value="{{ $list_buku->mapel }}" placeholder="Mis. Matematika">
                      </div>
                      <div class="mb-4">
                        <label class="form-label">Kelas Sasaran (untuk Buku Paket)</label>
                        <input type="text" class="form-control" name="kelas_sasaran" value="{{ $list_buku->kelas_sasaran }}" placeholder="Mis. X / XI / XII">
                      </div>
                      <div class="mb-4">
                        <label class="col-sm-4 col-form-label">Stok</label>
                        <input type="number" class="form-control" value="{{ $list_buku->stok }}" readonly disabled>
                        <small class="form-text text-muted">
                          Stok bertambah lewat Faktur Pembelian. Untuk koreksi (hilang/rusak/stok opname) pakai tombol Sesuaikan Stok.
                        </small>
                      </div>
                      <div class="mb-4">
                        <label class="form-label">Status <span class="text-danger">*</span></label>
                        <select name="status" class="form-select select-search instructor" required>
                          <option value="" disabled>Pilih Status</option>
                          <option value="Tersedia" {{ old('status', $list_buku->status ?? '') == 'Tersedia' ? 'selected' : '' }}>Tersedia</option>
                          <option value="Dipinjam" {{ old('status', $list_buku->status ?? '') == 'Dipinjam' ? 'selected' : '' }}>Dipinjam</option>
                        </select>
                      </div>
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

        <!-- Modal Sesuaikan Stok -->
        <div class="modal fade" id="modal-stok-{{ $list_buku->id }}" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="block block-rounded block-transparent mb-0">
                <div class="block-header block-header-default">
                  <h3 class="block-title">Sesuaikan Stok</h3>
                  <div class="block-options">
                    <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                      <i class="fa fa-fw fa-times"></i>
                    </button>
                  </div>
                </div>
                <form action="{{ route($prefix . '.sesuaikan_stok') }}" method="POST">
                  @csrf
                  <input type="hidden" name="id" value="{{ $list_buku->id }}">
                  <div class="block-content fs-sm">
                    <div class="fw-semibold mb-1">{{ $list_buku->judul }}</div>
                    <div class="text-muted mb-3">Stok saat ini: <strong>{{ $list_buku->stok }}</strong> eks</div>
                    <div class="mb-3">
                      <label class="form-label fw-semibold">Stok Baru <span class="text-danger">*</span></label>
                      <input type="number" class="form-control" name="stok_baru" min="0" value="{{ $list_buku->stok }}" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label fw-semibold">Alasan <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="alasan" maxlength="255" placeholder="Contoh: 2 eks hilang, hasil stock opname" required>
                    </div>
                  </div>
                  <div class="block-content block-content-full text-end bg-body">
                    <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary">Simpan Penyesuaian</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>

        <!-- Modal Catat Buku Rusak -->
        <div class="modal fade" id="modal-rusak-{{ $list_buku->id }}" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="block block-rounded block-transparent mb-0">
                <div class="block-header block-header-default">
                  <h3 class="block-title">Catat Buku Rusak</h3>
                  <div class="block-options">
                    <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                      <i class="fa fa-fw fa-times"></i>
                    </button>
                  </div>
                </div>
                <form action="{{ route($prefix . '.buku.catat_rusak') }}" method="POST">
                  @csrf
                  <input type="hidden" name="buku_id" value="{{ $list_buku->id }}">
                  <div class="block-content fs-sm">
                    <div class="fw-semibold mb-1">{{ $list_buku->judul }}</div>
                    <div class="text-muted mb-3">Stok tersedia saat ini: <strong>{{ $list_buku->stok }}</strong> eks (Rusak: {{ $list_buku->rusak_count }})</div>
                    <div class="row g-2 mb-3">
                      <div class="col-md-6">
                        <label class="form-label fw-semibold">Jumlah Eksemplar <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" name="qty" min="1" max="{{ max(1, (int) $list_buku->stok) }}" value="1" required>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label fw-semibold">Tanggal <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" name="tanggal" value="{{ now()->toDateString() }}" required>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label class="form-label fw-semibold">Tingkat Kerusakan <span class="text-danger">*</span></label>
                      <select name="jenis_kerusakan" class="form-select" required>
                        <option value="ringan_perbaikan">Rusak Ringan / Dalam Perbaikan (Masih Aset)</option>
                        <option value="berat_permanen">Rusak Berat / Permanen (Keluar dari Stok Tercatat)</option>
                      </select>
                    </div>
                    <div class="mb-3">
                      <label class="form-label fw-semibold">Keterangan Kerusakan <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="keterangan" maxlength="255" placeholder="Contoh: Sampul robek / halaman lepas" required>
                    </div>
                  </div>
                  <div class="block-content block-content-full text-end bg-body">
                    <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-danger">Catat Buku Rusak</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      @endforeach

      <!-- Modal Scan Barcode -->
      <div class="modal fade" id="modal-scan" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="block block-rounded block-transparent mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">Scan Barcode Buku</h3>
                <div class="block-options">
                  <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa fa-fw fa-times"></i>
                  </button>
                </div>
              </div>
              <div class="block-content fs-sm">
                <p class="text-muted">Arahkan scanner ke barcode buku (atau ketik kodenya), lalu Enter. Katalog akan menampilkan buku tersebut.</p>
                <div class="input-group mb-3">
                  <span class="input-group-text bg-body"><i class="fa fa-fw fa-barcode"></i></span>
                  <input type="text" id="scanInput" class="form-control font-monospace" placeholder="Scan / ketik kode..." autocomplete="off">
                </div>
              </div>
              <div class="block-content block-content-full text-end bg-body">
                <button type="button" class="btn btn-sm btn-alt-secondary" data-bs-dismiss="modal">Close</button>
              </div>
            </div>
          </div>
        </div>
      </div>

      @can('faktur.kelola')
      <!-- Modal Tambah Judul Baru -->
      <div class="modal fade" id="modal-block-vcenter-extra-large-tambah" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="block block-rounded block-transparent mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">Tambah Judul Buku Baru ke Katalog</h3>
                <div class="block-options">
                  <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa fa-fw fa-times"></i>
                  </button>
                </div>
              </div>
              <form action="{{ route($prefix . '.simpan_buku') }}" method="POST">
                @csrf
                <input type="hidden" name="status" value="Tersedia">
                <div class="block-content fs-sm">
                  <div class="row g-3 mb-3">
                    <div class="col-md-6">
                      <label class="form-label fw-semibold">Kode Buku (Opsional)</label>
                      <input type="text" class="form-control font-monospace" name="kode_buku"
                             value="{{ old('kode_buku') }}" placeholder="Biarkan kosong jika tidak dipakai">
                    </div>
                    <div class="col-md-6">
                      <label class="form-label fw-semibold">ISBN</label>
                      <input type="text" class="form-control" name="isbn" value="{{ old('isbn') }}" placeholder="978-602-...">
                    </div>
                    <div class="col-12">
                      <label class="form-label fw-semibold">Judul Lengkap Buku <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="judul" value="{{ old('judul') }}" placeholder="Judul buku sesuai sampul" required>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label fw-semibold">Penulis / Pengarang <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="pengarang" value="{{ old('pengarang') }}" placeholder="Nama penulis" required>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label fw-semibold">Penerbit</label>
                      <input type="text" class="form-control" name="penerbit" value="{{ old('penerbit') }}" placeholder="Penerbit">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Kategori <span class="text-danger">*</span></label>
                      <select name="kategori_id" class="form-select" required>
                        @foreach (($kategori_list ?? []) as $k)
                          <option value="{{ $k->id }}" {{ (string) old('kategori_id') === (string) $k->id || (($jenis ?? '') === 'paket' && $k->nama === 'Buku Paket') ? 'selected' : '' }}>{{ $k->nama }}</option>
                        @endforeach
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Sub-Kategori / Genre</label>
                      <input type="text" class="form-control" name="sub_kategori" value="{{ old('sub_kategori') }}" placeholder="Mis. Fiksi, Sains, Referensi">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Mata Pelajaran (Paket)</label>
                      <input type="text" class="form-control" name="mapel" value="{{ old('mapel') }}" placeholder="Mis. Matematika">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Kelas Sasaran (Paket)</label>
                      <input type="text" class="form-control" name="kelas_sasaran" value="{{ old('kelas_sasaran') }}" placeholder="Mis. X / XI / XII">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Lokasi Rak <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="lokasi_rak" value="{{ old('lokasi_rak') }}" placeholder="Rak A-01" required>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Tahun Terbit</label>
                      <input type="text" class="form-control" name="tahun_terbit" value="{{ old('tahun_terbit') }}" placeholder="{{ now()->year }}" maxlength="4">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Total Stok (Eks) <span class="text-danger">*</span></label>
                      <input type="number" class="form-control" name="stok" value="{{ old('stok', 1) }}" min="1" required>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Harga Satuan (Rp)</label>
                      <input type="number" class="form-control" name="harga" value="{{ old('harga') }}" min="0" placeholder="50000">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Sumber Dana</label>
                      <select name="sumber_dana" class="form-select">
                        <option value="">Pilih...</option>
                        @foreach (\App\Models\FakturPembelian::SUMBER_DANA as $sd)
                          <option value="{{ $sd }}" {{ old('sumber_dana') === $sd ? 'selected' : '' }}>{{ $sd }}</option>
                        @endforeach
                      </select>
                    </div>
                  </div>

                  <div class="rounded border p-3 mb-3" style="background:#faf5ff;border-color:#e9d5ff !important;">
                    <div class="fw-bold text-uppercase mb-2" style="color:#6b21a8;">Data Pengadaan (dicantumkan pada label buku):</div>
                    <div class="row g-3">
                      <div class="col-md-6">
                        <label class="form-label fs-xs fw-semibold">No. Faktur / Kwitansi</label>
                        <input type="text" class="form-control font-monospace" name="no_faktur" value="{{ old('no_faktur') }}" placeholder="Contoh: INV/BOS/2026/001">
                      </div>
                      <div class="col-md-6">
                        <label class="form-label fs-xs fw-semibold">Tanggal Pembelian</label>
                        <input type="date" class="form-control" name="tanggal_pembelian" value="{{ old('tanggal_pembelian') }}">
                      </div>
                    </div>
                    <small class="form-text text-muted d-block mt-2">
                      Kalau No. Faktur diisi, harga, sumber dana, dan tanggal wajib diisi; faktur ikut tercatat dan stok masuk lewat faktur.
                      Kosongkan untuk buku lama / tanpa faktur. Barcode EAN-13 tetap dibuat otomatis.
                    </small>
                  </div>
                </div>
                <div class="block-content block-content-full text-end bg-body">
                  <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                  <button type="submit" class="btn btn-sm btn-primary">Simpan Buku ke Katalog</button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
      @endcan

      <!-- Modal Catat Pengadaan / Faktur -->
      <div class="modal fade" id="modal-faktur-baru" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="block block-rounded block-transparent mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title"><i class="fa fa-fw fa-file-invoice text-primary me-1"></i>Catat Pengadaan / Pembelian Buku</h3>
                <div class="block-options">
                  <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa fa-fw fa-times"></i>
                  </button>
                </div>
              </div>
              <form action="{{ route($prefix . '.faktur.simpan') }}" method="POST" id="formFaktur">
                @csrf
                <div class="block-content fs-sm">
                  <div class="row g-3 mb-3">
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">No. Faktur / Kwitansi <span class="text-danger">*</span></label>
                      <input type="text" class="form-control font-monospace" name="no_faktur" value="{{ old('no_faktur') }}" placeholder="INV/BOS/2026/001" required>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Tanggal Pembelian <span class="text-danger">*</span></label>
                      <input type="date" class="form-control" name="tanggal" value="{{ old('tanggal', now()->format('Y-m-d')) }}" required>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label fw-semibold">Sumber Dana Anggaran <span class="text-danger">*</span></label>
                      <select name="sumber_dana" class="form-select" required>
                        @foreach (\App\Models\FakturPembelian::SUMBER_DANA as $sd)
                          <option value="{{ $sd }}" {{ old('sumber_dana') === $sd ? 'selected' : '' }}>{{ $sd }}</option>
                        @endforeach
                      </select>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label fw-semibold">Nama Toko / Penerbit / Vendor <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="supplier" value="{{ old('supplier') }}" placeholder="Contoh: Penerbit Erlangga / Gramedia" required>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label fw-semibold">Catatan Pengadaan</label>
                      <input type="text" class="form-control" name="catatan" value="{{ old('catatan') }}" placeholder="Contoh: Pengadaan buku teks semester genap">
                    </div>
                  </div>

                  <div class="rounded border p-3 mb-3 bg-body-light">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                      <div class="fw-bold text-uppercase fs-xs">Daftar Item Buku yang Dibeli</div>
                      <button type="button" class="btn btn-sm btn-alt-primary" id="btnTambahBaris">
                        <i class="fa fa-fw fa-plus me-1"></i>Tambah Baris Buku
                      </button>
                    </div>
                    <div id="faktur-rows"></div>
                    <div class="d-flex justify-content-between align-items-center pt-2">
                      <span class="fw-semibold fs-sm">Total Kalkulasi:</span>
                      <span class="fw-bold fs-5" style="color:#7e22ce;" id="faktur-total">Rp 0</span>
                    </div>
                  </div>
                </div>
                <div class="block-content block-content-full text-end bg-body">
                  <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                  <button type="submit" class="btn btn-sm btn-primary">Simpan Faktur &amp; Tambah Stok Buku</button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Detail Faktur (satu per faktur) -->
      @foreach (($faktur ?? []) as $f)
        <div class="modal fade" id="modal-faktur-detail-{{ $f->id }}" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="block block-rounded block-transparent mb-0">
                <div class="block-header block-header-default">
                  <h3 class="block-title">Faktur {{ $f->no_faktur }}</h3>
                  <div class="block-options">
                    <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                      <i class="fa fa-fw fa-times"></i>
                    </button>
                  </div>
                </div>
                <div class="block-content fs-sm">
                  <div class="row g-2 mb-3">
                    <div class="col-md-6"><strong>Tanggal:</strong> {{ $f->tanggal->format('d M Y') }}</div>
                    <div class="col-md-6"><strong>Sumber Dana:</strong> {{ $f->sumber_dana }}</div>
                    <div class="col-md-6"><strong>Supplier:</strong> {{ $f->supplier ?: '-' }}</div>
                    <div class="col-md-6"><strong>Catatan:</strong> {{ $f->catatan ?: '-' }}</div>
                  </div>
                  <div class="table-responsive">
                    <table class="table table-sm table-vcenter">
                      <thead class="bg-body-light">
                        <tr>
                          <th>No Barcode</th>
                          <th>Judul</th>
                          <th class="text-center">Qty</th>
                          <th class="text-end">Harga</th>
                          <th class="text-end">Subtotal</th>
                        </tr>
                      </thead>
                      <tbody>
                        @foreach ($f->details as $d)
                          <tr>
                            <td class="font-monospace">{{ optional($d->buku)->no_barcode ?: '-' }}</td>
                            <td>{{ optional($d->buku)->judul ?: '(buku sudah dihapus)' }}</td>
                            <td class="text-center">{{ $d->qty }}</td>
                            <td class="text-end">Rp {{ number_format($d->harga, 0, ',', '.') }}</td>
                            <td class="text-end">Rp {{ number_format($d->subtotal, 0, ',', '.') }}</td>
                          </tr>
                        @endforeach
                      </tbody>
                      <tfoot>
                        <tr>
                          <th colspan="4" class="text-end">Total</th>
                          <th class="text-end">Rp {{ number_format($f->total, 0, ',', '.') }}</th>
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                </div>
                <div class="block-content block-content-full text-end bg-body">
                  <button type="button" class="btn btn-sm btn-alt-secondary" data-bs-dismiss="modal">Close</button>
                </div>
              </div>
            </div>
          </div>
        </div>
      @endforeach

      {{-- form tersembunyi untuk hapus faktur (method DELETE) --}}
      <form id="formHapusFaktur" method="POST" class="d-none">
        @csrf
        @method('DELETE')
      </form>

    </main>
    @include('layouts.footer')
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    // Import Excel buku: submit otomatis setelah pilih file
    const fileInput = document.getElementById('fileInput');
    if (fileInput) {
      fileInput.addEventListener('change', function () {
        if (this.files.length > 0) {
          document.getElementById('importForm').submit();
        }
      });
    }

    // Import Excel faktur: submit otomatis setelah pilih file
    const fileFaktur = document.getElementById('fileFakturInput');
    if (fileFaktur) {
      fileFaktur.addEventListener('change', function () {
        if (this.files.length > 0) {
          document.getElementById('importFakturForm').submit();
        }
      });
    }

    // Ingat tab aktif lewat hash (#faktur) supaya tidak reset setelah reload/paginasi
    if (window.bootstrap) {
      if (location.hash === '#faktur' || @json(request()->filled('faktur_q') || request()->filled('faktur_page'))) {
        bootstrap.Tab.getOrCreateInstance(document.getElementById('tab-faktur-btn')).show();
      }
      document.querySelectorAll('.tab-switch [data-bs-toggle="tab"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function (e) {
          const hash = e.target.id === 'tab-faktur-btn' ? '#faktur' : '#katalog';
          history.replaceState(null, '', location.pathname + location.search + hash);
        });
      });
    }

    // Modal Scan: fokus ke input, Enter = cari kode itu di katalog
    const scanModal = document.getElementById('modal-scan');
    const scanInput = document.getElementById('scanInput');
    if (scanModal && scanInput) {
      scanModal.addEventListener('shown.bs.modal', function () {
        scanInput.value = '';
        scanInput.focus();
      });
      scanInput.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault(); // scanner USB biasanya mengakhiri dengan Enter
        const kode = scanInput.value.trim();
        if (kode) {
          window.location.href = @json(route($prefix . '.buku')) + '?q=' + encodeURIComponent(kode);
        }
      });
    }
  });

  function confirmationHapusData(url) {
    Swal.fire({
      title: 'Apakah Anda Yakin?',
      text: 'Data yang dipilih akan dihapus dari sistem!',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#B22222',
      cancelButtonColor: '#A9A9A9',
      confirmButtonText: 'Ya',
    }).then((result) => {
      if (result.isConfirmed) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = url;
        form.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}"><input type="hidden" name="_method" value="DELETE">';
        document.body.appendChild(form);
        form.submit();
      }
    });
  }

  const selectAll = document.getElementById('select-all');
  const checkboxes = document.querySelectorAll('.checkbox-buku');
  const downloadBtn = document.getElementById('downloadBtn');
  const selectedCount = document.getElementById('selectedCount');
  const bulkKategoriBtn = document.getElementById('bulkKategoriBtn');

  function getSelectedBooks() {
    return JSON.parse(localStorage.getItem('selectedBooks') || '[]');
  }

  function saveSelectedBooks(ids) {
    localStorage.setItem('selectedBooks', JSON.stringify(ids));
  }

  function toggleDownloadBtn() {
    let ids = getSelectedBooks();
    downloadBtn.disabled = ids.length === 0;
    if (bulkKategoriBtn) bulkKategoriBtn.disabled = ids.length === 0;
    const bulkHapusBtn = document.getElementById('bulkHapusBtn');
    if (bulkHapusBtn) bulkHapusBtn.disabled = ids.length === 0;
    selectedCount.textContent = ids.length > 0 ? ids.length + " buku dipilih" : "";
  }

  document.addEventListener('DOMContentLoaded', () => {
    let selected = getSelectedBooks();

    checkboxes.forEach(cb => {
      if (selected.includes(cb.value)) {
        cb.checked = true;
      }
      cb.addEventListener('change', () => {
        let ids = getSelectedBooks();
        if (cb.checked) {
          if (!ids.includes(cb.value)) ids.push(cb.value);
        } else {
          ids = ids.filter(id => id !== cb.value);
          selectAll.checked = false;
        }
        saveSelectedBooks(ids);
        toggleDownloadBtn();
      });
    });

    if (selectAll) {
      selectAll.addEventListener('change', function (e) {
        let ids = getSelectedBooks();
        checkboxes.forEach(cb => {
          cb.checked = e.target.checked;
          if (e.target.checked) {
            if (!ids.includes(cb.value)) ids.push(cb.value);
          } else {
            ids = ids.filter(id => id !== cb.value);
          }
        });
        saveSelectedBooks(ids);
        toggleDownloadBtn();
      });
    }

    toggleDownloadBtn();

    // Pilih semua versi HP (header tabel disembunyikan di layar kecil)
    const selectAllMobile = document.getElementById('select-all-mobile');
    if (selectAllMobile && selectAll) {
      selectAllMobile.addEventListener('change', function () {
        selectAll.checked = selectAllMobile.checked;
        selectAll.dispatchEvent(new Event('change'));
      });
      const syncMobile = () => { selectAllMobile.checked = selectAll.checked; };
      selectAll.addEventListener('change', syncMobile);
      checkboxes.forEach(cb => cb.addEventListener('change', syncMobile));
    }
  });

  document.getElementById('bulkDownloadForm').addEventListener('submit', function (e) {
    let ids = getSelectedBooks();
    if (ids.length === 0) {
      e.preventDefault();
      alert('Pilih minimal 1 buku!');
      return;
    }

    this.querySelectorAll('input[name="selected[]"][type="hidden"]').forEach(el => el.remove());

    ids.forEach(id => {
      let input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'selected[]';
      input.value = id;
      this.appendChild(input);
    });
  });

  // Aksi massal set kategori: kirim id buku terpilih, lalu bersihkan pilihan
  document.getElementById('bulkKategoriForm').addEventListener('submit', function (e) {
    let ids = getSelectedBooks();
    if (ids.length === 0) {
      e.preventDefault();
      alert('Pilih minimal 1 buku!');
      return;
    }
    this.querySelectorAll('input[name="selected[]"][type="hidden"]').forEach(el => el.remove());
    ids.forEach(id => {
      let input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'selected[]';
      input.value = id;
      this.appendChild(input);
    });
    saveSelectedBooks([]);
  });

  // Hapus massal buku terpilih dengan konfirmasi SweetAlert2
  const bulkHapusBtn = document.getElementById('bulkHapusBtn');
  if (bulkHapusBtn) {
    bulkHapusBtn.addEventListener('click', function () {
      const ids = getSelectedBooks();
      if (ids.length === 0) return;

      Swal.fire({
        title: 'Hapus Massal Buku?',
        text: `Anda akan menghapus ${ids.length} buku terpilih. Lanjutkan?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#B22222',
        cancelButtonColor: '#A9A9A9',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal'
      }).then((result) => {
        if (!result.isConfirmed) return;
        const form = document.getElementById('bulkHapusForm');
        form.querySelectorAll('input[name="selected[]"][type="hidden"]').forEach(el => el.remove());
        ids.forEach(id => {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'selected[]';
          input.value = id;
          form.appendChild(input);
        });
        saveSelectedBooks([]);
        form.submit();
      });
    });
  }
</script>
<script>
  (function () {
    const lookupUrl = @json(route($prefix . '.buku.lookup'));
    const rowsEl = document.getElementById('faktur-rows');
    const totalEl = document.getElementById('faktur-total');
    let rowIdx = 0;

    function rupiah(n) {
      return 'Rp ' + (n || 0).toLocaleString('id-ID');
    }

    function hitungTotal() {
      let total = 0;
      rowsEl.querySelectorAll('.faktur-row').forEach(function (row) {
        const qty = parseInt(row.querySelector('.row-qty').value, 10) || 0;
        const harga = parseInt(row.querySelector('.row-harga').value, 10) || 0;
        total += qty * harga;
      });
      totalEl.textContent = rupiah(total);
    }

    async function cariJudul(row) {
      const kode = row.querySelector('.row-kode').value.trim();
      const judul = row.querySelector('.row-judul');
      judul.classList.remove('text-danger');
      if (!kode) { judul.value = ''; return; }
      try {
        const res = await fetch(lookupUrl + '?kode=' + encodeURIComponent(kode), { headers: { 'Accept': 'application/json' } });
        if (!res.ok) throw new Error('not found');
        const b = await res.json();
        judul.value = b.judul;
      } catch (e) {
        judul.value = 'Kode tidak ditemukan';
        judul.classList.add('text-danger');
      }
    }

    function tambahBaris(item) {
      item = item || {};
      const i = rowIdx++;
      const row = document.createElement('div');
      row.className = 'faktur-row d-flex flex-wrap align-items-end gap-2 bg-white border rounded p-2 mb-2';
      row.innerHTML =
        '<div class="fr-kode">' +
          '<label class="form-label fs-xs fw-semibold mb-1">No Barcode</label>' +
          '<input type="text" class="form-control form-control-sm font-monospace row-kode" name="items[' + i + '][kode]" placeholder="8990000001270" required>' +
        '</div>' +
        '<div class="fr-judul">' +
          '<label class="form-label fs-xs fw-semibold mb-1">Judul Buku</label>' +
          '<input type="text" class="form-control form-control-sm row-judul" placeholder="Judul buku" readonly tabindex="-1">' +
        '</div>' +
        '<div class="fr-qty">' +
          '<label class="form-label fs-xs fw-semibold mb-1">Qty (Eks)</label>' +
          '<input type="number" class="form-control form-control-sm row-qty" name="items[' + i + '][qty]" min="1" required>' +
        '</div>' +
        '<div class="fr-harga">' +
          '<label class="form-label fs-xs fw-semibold mb-1">Harga (Rp)</label>' +
          '<input type="number" class="form-control form-control-sm row-harga" name="items[' + i + '][harga]" min="0" required>' +
        '</div>' +
        '<button type="button" class="btn btn-sm btn-link text-danger px-1 row-hapus" title="Hapus baris"><i class="fa fa-fw fa-times"></i></button>';

      // isi nilai lewat properti DOM (aman dari karakter khusus)
      row.querySelector('.row-kode').value = item.kode || '';
      row.querySelector('.row-qty').value = item.qty || 1;
      row.querySelector('.row-harga').value = item.harga || '';

      const kode = row.querySelector('.row-kode');
      kode.addEventListener('change', function () { cariJudul(row); });
      kode.addEventListener('keydown', function (e) {
        // scanner barcode biasanya kirim Enter: jangan submit form, pindah ke qty
        if (e.key === 'Enter') {
          e.preventDefault();
          cariJudul(row);
          row.querySelector('.row-qty').focus();
        }
      });
      row.querySelector('.row-qty').addEventListener('input', hitungTotal);
      row.querySelector('.row-harga').addEventListener('input', hitungTotal);
      row.querySelector('.row-hapus').addEventListener('click', function () {
        if (rowsEl.children.length > 1) { row.remove(); hitungTotal(); }
      });

      rowsEl.appendChild(row);
      if (item.kode) cariJudul(row);
      hitungTotal();
    }

    document.getElementById('btnTambahBaris').addEventListener('click', function () { tambahBaris(); });

    document.addEventListener('DOMContentLoaded', function () {
      // kalau validasi gagal, isi ulang baris dari input sebelumnya & buka lagi modalnya
      const oldItems = @json(array_values(old('items', [])));
      if (oldItems.length) {
        oldItems.forEach(tambahBaris);
      } else {
        tambahBaris();
      }

      if (window.bootstrap) {
        @if (old('items'))
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-faktur-baru')).show();
        @elseif (old('judul') && !old('id'))
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-block-vcenter-extra-large-tambah')).show();
        @endif
      }

      // Error validasi/import ditampilkan lewat popup, karena kalau modal terbuka lagi
      // daftar error di halaman akan tertutup backdrop modal.
      @if ($errors->any())
        if (window.Swal) {
          Swal.fire({
            icon: 'error',
            title: 'Periksa kembali',
            html: @json('<ul class="text-start mb-0 fs-sm">' . collect($errors->all())->map(fn ($e) => '<li>' . e($e) . '</li>')->implode('') . '</ul>'),
          });
        }
      @endif
    });
  })();

  function confirmHapusFaktur(url) {
    Swal.fire({
      title: 'Hapus faktur ini?',
      text: 'Stok buku di faktur ini akan dikurangi kembali.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#B22222',
      cancelButtonColor: '#A9A9A9',
      confirmButtonText: 'Ya, hapus',
    }).then((result) => {
      if (result.isConfirmed) {
        const f = document.getElementById('formHapusFaktur');
        f.action = url;
        f.submit();
      }
    });
  }
</script>
@endsection