@extends('layouts.app')
@section('content')
<style>
  #result .list-group-item {
      cursor: pointer; /* tangan */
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
            {{-- =====================================================================
     BAGIAN 1: TOOLBAR
     Ganti mulai dari <form ... .peminjaman> yang pertama
     sampai TEPAT SEBELUM <div class="block-content"> tabel.
     ===================================================================== --}}
@php
  $filter = request('today') ? 'today'
    : (request('start_date') && request('end_date') ? 'tanggal' : request('status', 'Semua'));

  $tabs = [
    'Semua'        => ['Semua', ['status' => 'Semua']],
    'today'        => ['Hari Ini', ['today' => 1]],
    'Dipinjam'     => ['Dipinjam', ['status' => 'Dipinjam']],
    'Dikembalikan' => ['Dikembalikan', ['status' => 'Dikembalikan']],
  ];
@endphp

<div class="block block-rounded">
  <div class="block-header block-header-default flex-wrap gap-2">
    <h3 class="block-title">Daftar Peminjaman</h3>
    <div class="block-options d-flex gap-2">
      <button type="button" class="btn btn-sm btn-alt-success" data-bs-toggle="modal" data-bs-target="#modal-block-vcenter-extra-large-export">
        <i class="fa fa-fw fa-file-excel me-1"></i>Export
      </button>
      <a href="{{ route($prefix . '.coba') }}" class="btn btn-sm btn-primary">
        <i class="fa fa-fw fa-plus me-1"></i>Tambah Peminjaman
      </a>
    </div>
  </div>

  <div class="block-content pb-0">
    <form action="{{ route($prefix . '.peminjaman') }}" method="GET" class="mb-3">
      @foreach (request()->only('status', 'today', 'start_date', 'end_date') as $nama => $nilai)
        <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
      @endforeach
      <div class="input-group">
        <input type="text" class="form-control" name="q" value="{{ request('q') }}" placeholder="Cari NISN atau nama siswa...">
        <button type="submit" class="btn btn-primary"><i class="fa fa-fw fa-search me-1"></i>Cari</button>
      </div>
    </form>

    <div class="d-flex flex-wrap gap-2">
      @foreach ($tabs as $key => [$label, $param])
        <a href="{{ route($prefix . '.peminjaman', $param + request()->only('q')) }}"
           class="btn btn-sm {{ $filter === $key ? 'btn-primary' : 'btn-alt-secondary' }}">{{ $label }}</a>
      @endforeach
      <button type="button" class="btn btn-sm {{ $filter === 'tanggal' ? 'btn-primary' : 'btn-alt-secondary' }}"
              data-bs-toggle="modal" data-bs-target="#modal-block-vcenter-extra-large-filterTanggal">
        <i class="fa fa-fw fa-calendar me-1"></i>Pilih Tanggal
      </button>
    </div>
  </div>
                <div class="block-content">
                  <div class="table-responsive">
                    <table class="table table-vcenter">
                      <thead>
                        <tr>
                          <th class="text-center" style="width: 100px;">
                            No
                          </th>
                          <th style="width: 100px;">NISN</th>
                          <th>Nama peminjaman</th>
                          {{-- <th style="width: 100px;">ISBN</th>
                          <th >Judul Buku</th> --}}
                          <th style="width: 100px;">Tanggal Pinjam</th>
                          <th style="width: 100px;">Tanggal Kembali</th>
                          <th style="width: 100px;">Status</th>
                          <th class="text-center" style="width: 100px;">Aksi</th>
                        </tr>
                      </thead>
                      @if ($peminjaman->count() > 0)
                      @php
                      $no = 0;
                    @endphp
                    @foreach ($peminjaman as $list_peminjaman)
                    <tbody>
                      <tr>
                        <td class="text-center">
                          {{ $no = $no + 1 }}
                        </td>
                        <td class="fw-semibold fs-sm">
                            {{ $list_peminjaman->siswa->nisn }}
                        </td>
                        <td class="fw-semibold fs-sm">
                            {{ $list_peminjaman->siswa->nama }}
                        </td>
                        {{-- <td class="fw-semibold fs-sm">
                          @if($list_peminjaman->detail->isNotEmpty())
                              <ul class="mb-0 ps-3">
                                  @foreach($list_peminjaman->detail as $detail)
                                      <li>{{ $detail->buku->isbn ?? '-' }}</li>
                                  @endforeach
                              </ul>
                          @else
                              <em class="text-muted">-</em>
                          @endif
                      </td>
                      
                      <td class="fw-semibold fs-sm">
                          @if($list_peminjaman->detail->isNotEmpty())
                              <ul class="mb-0 ps-3">
                                  @foreach($list_peminjaman->detail as $detail)
                                      <li>{{ $detail->buku->judul ?? 'Buku tidak ditemukan' }}</li>
                                  @endforeach
                              </ul>
                          @else
                              <em class="text-muted">Tidak ada buku</em>
                          @endif
                      </td> --}}
                      
                        <td class="fw-semibold fs-sm">
                          {{ $list_peminjaman->tanggal_pinjam }}
                        </td>
                        <td class="fw-semibold fs-sm">
                          {{ $list_peminjaman->tanggal_kembali }}
                        </td>
                        <td class="fw-semibold fs-sm">
                          @switch($list_peminjaman->status_aktif)
                              @case('Dipinjam')
                                  <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-success-light text-success">
                                      {{ $list_peminjaman->status_aktif }}
                                  </span>
                                  @break
                      
                              @case('Kembali')
                                  <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-info-light text-primary">
                                      {{ $list_peminjaman->status_aktif }}
                                  </span>
                                  @break
                      
                              @case('Terlambat')
                                  <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-warning-light text-warning">
                                      {{ $list_peminjaman->status_aktif }}
                                  </span>
                                  @break
                      
                              @default
                                  <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-secondary-light text-secondary">
                                      {{ $list_peminjaman->status_aktif }}
                                  </span>
                          @endswitch
                      </td>                       
                        <td class="text-center">
                          <div class="btn-group">
                            <button type="button" class="btn btn-sm btn-alt-info js-bs-tooltip-enabled me-2" title="Detail" data-bs-toggle="modal" data-bs-target="#modal-block-vcenter-extra-large-detail-{{ $list_peminjaman->id }}">
                              <i class="fa fa-fw fa-info"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-alt-warning js-bs-tooltip-enabled me-2" title="Edit" data-bs-toggle="modal" data-bs-target="#modal-block-vcenter-extra-large-tambah-{{ $list_peminjaman->id }}">
                              <i class="fa fa-fw fa-pencil"></i>
                            </button>
                            @if($list_peminjaman->status === 'Dipinjam' && (int) $list_peminjaman->renewal_count < app(\App\Services\LibrarySettingService::class)->getInt('max_renewal_count', 1))
                            <form action="{{ route($prefix . '.peminjaman.perpanjang', $list_peminjaman->id) }}" method="POST" class="d-inline me-2">
                              @csrf
                              <button type="submit" class="btn btn-sm btn-alt-success js-bs-tooltip-enabled" title="Perpanjang Masa Pinjam">
                                <i class="fa fa-fw fa-calendar-plus"></i>
                              </button>
                            </form>
                            @endif
                            <button type="button" class="btn btn-sm btn-alt-danger js-bs-tooltip-enabled" data-bs-toggle="tooltip" aria-label="Delete" data-bs-original-title="Delete" title="Hapus" onclick="confirmationHapusData('{{ route($prefix . '.hapus_peminjaman', $list_peminjaman->id) }}')">
                              <i class="fa fa-fw fa-trash"></i>
                            </button>
                          </div>
                        </td>
                      </tr>
                    </tbody>

                    <!-- Modal Detail Peminjaman -->
  <div class="modal fade" id="modal-block-vcenter-extra-large-detail-{{ $list_peminjaman->id }}" tabindex="-1" aria-labelledby="modalDetailLabel-{{ $list_peminjaman->id }}" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalDetailLabel-{{ $list_peminjaman->id }}">
            Detail Peminjaman - {{ $list_peminjaman->siswa->nama }}
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          @if($list_peminjaman->detail->isEmpty())
            <div class="alert alert-warning text-center">
              Tidak ada buku dalam peminjaman ini.
            </div>
          @else
            @foreach($list_peminjaman->detail as $i => $detail)
              <div class="border rounded p-3 mb-2 d-flex justify-content-between align-items-center">
                <div>
                  <div><strong>{{ $i+1 }}. {{ $detail->buku->judul }}</strong></div>
                  <div class="text-muted small">
                    Pengarang: {{ $detail->buku->pengarang ?? '-' }}<br>
                    Tahun: {{ $detail->buku->tahun_terbit ?? '-' }}<br>
                    Barcode: {{ $detail->buku->no_barcode }}
                  </div>
                </div>
                <div>
                  @switch($detail->status)
                  @case('Dipinjam')
                      <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-success-light text-success">
                          {{ $detail->status }}
                      </span>
                      @break
          
                  @case('Kembali')
                      <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-info-light text-primary">
                          {{ $detail->status }}
                      </span>
                      @break
          
                  @default
                      <span class="fs-xs fw-semibold d-inline-block py-1 px-3 rounded-pill bg-secondary-light text-secondary">
                          {{ $detail->status }}
                      </span>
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

                    <!-- modal Edit Data -->
                    <div class="modal fade" id="modal-block-vcenter-extra-large-tambah-{{ $list_peminjaman->id }}" tabindex="-1" aria-labelledby="modal-block-vcenter" style="display: none;" aria-hidden="true">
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
                          <div class="block-content fs-sm">
                          <form class="space-y-4" action="{{ route($prefix . '.edit_peminjaman') }}" method="POST">
                          @csrf
                            <input type="hidden" name="id" id="id" value="{{ $list_peminjaman->id }}">
                              <div class="row">
                                <div class="mb-4">
                                  <label class="col-sm-4 col-form-label" for="example-hf-nama">NISN <span class="text-danger">*</span></label>
                                  <input type="text" class="form-control" id="nisn" name="nisn"  placeholder="Masukan nisn ..." value="{{ $list_peminjaman->siswa->nisn }}" readonly required>
                                </div>
                                <div class="mb-4">
                                  <label class="col-sm-4 col-form-label" for="example-hf-nama">Nama <span class="text-danger">*</span></label>
                                  <input type="text" class="form-control" id="nama" name="nama"  placeholder="Masukan nama ..." value="{{ $list_peminjaman->siswa->nama }}" readonly required>
                                </div>
                                <div class="mb-4">
                                  <label for="tanggal-pinjam" class="form-label">Tanggal Pinjam <span class="text-danger">*</span></label>
                                  <input type="date" id="tanggal_pinjam" name="tanggal_pinjam" class="form-control" value="{{ $list_peminjaman->tanggal_pinjam }}" readonly required>
                                </div>
                                <div class="mb-4">
                                  <label for="tanggal-kembali" class="form-label">Tanggal Kembali <span class="text-danger">*</span></label>
                                  <input type="date" id="tanggal_kembali" name="tanggal_kembali" class="form-control" value="{{ $list_peminjaman->tanggal_kembali }}" required>
                                </div>
                              </div>
                            </div>
                            <div class="block-content block-content-full text-end bg-body">
                              <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Close</button>
                              <button type="submit" id="btn-register" class="btn btn-sm btn-primary"">Tambah</button>
                            </div>
                            </form>
                          </div>
                        </div>
                      </div>
                    </div>
                    @endforeach
                      @else
                      <tr>
                        <td colspan="9" class="text-center text-danger fw-semibold fs-sm">Peminjaman kosong atau tidak ditemukan</td>
                      </tr>
                      @endif
                    </table>
                    <div class="mt-3">
                      {{ $peminjaman->links() }}
                  </div>
                  </div>
                </div>
              </div>
        </div>

      <!-- modal Export Data -->
      <div class="modal fade" id="modal-block-vcenter-extra-large-export" tabindex="-1" aria-labelledby="modal-block-vcenter" style="display: none;" aria-hidden="true" data-bs-focus="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="block block-rounded block-transparent mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">Modal Export Peminjaman</h3>
                <div class="block-options">
                  <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa fa-fw fa-times"></i>
                  </button>
                </div>
              </div>
              <div class="block-content fs-sm">
                <form class="space-y-4" action="{{ route($prefix . '.export') }}" method="POST">
                  @csrf
                  <div class="row">
                    <!-- Hari Ini -->
                    <div class="mb-3">
                      <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="" id="todayCheck" name="todayCheck">
                        <label class="form-check-label" for="todayCheck">Hari Ini</label>
                      </div>
                    </div>

                    <!-- Range Tanggal -->
                    <div id="dateRange">
                      <div class="mb-3">
                        <label for="start_date" class="form-label">Dari Tanggal</label>
                        <input type="date" class="form-control" name="start_date" id="export_start_date">
                      </div>
                      <div class="mb-3">
                        <label for="end_date" class="form-label">Sampai Tanggal</label>
                        <input type="date" class="form-control" name="end_date" id="export_end_date">
                      </div>
                    </div>
            
                    <!-- Pilih Status -->
                    <div class="mb-3">
                      <label for="status" class="form-label">Status</label>
                      <select class="form-select" id="status_export" name="status" required>
                        <option selected="">Pilih Status Peminjaman</option>
                        <option value="Semua">Semua</option>
                        <option value="Dipinjam">Dipinjam</option>
                        <option value="Dikembalikan">Dikembalikan</option>
                      </select>
                    </div>
                  </div>
                  </div>
            </div>
            <div class="block-content block-content-full text-end bg-body">
              <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Close</button>
              <button type="submit" id="btn-register" class="btn btn-sm btn-primary"">Export Data</button>
            </div>
          </form>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- modal filter tanggal -->
  <div class="modal fade" id="modal-block-vcenter-extra-large-filterTanggal" tabindex="-1" aria-labelledby="modal-block-vcenter" style="display: none;" aria-hidden="true" data-bs-focus="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
      <div class="modal-content">
        <div class="block block-rounded block-transparent mb-0">
          <div class="block-header block-header-default">
            <h3 class="block-title">Modal Filter Tanggal Peminjaman</h3>
            <div class="block-options">
              <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                <i class="fa fa-fw fa-times"></i>
              </button>
            </div>
          </div>
          <div class="block-content fs-sm">
            <form class="space-y-4" action="{{ route($prefix . '.peminjaman') }}" method="GET">
              @csrf
              <div class="row">
                <!-- Range Tanggal -->
                <div id="dateRange">
                  <div class="mb-3">
                    <label for="start_date" class="form-label">Dari Tanggal</label>
                    <input type="date" class="form-control" name="start_date" id="start_date">
                  </div>
                  <div class="mb-3">
                    <label for="end_date" class="form-label">Sampai Tanggal</label>
                    <input type="date" class="form-control" name="end_date" id="end_date">
                  </div>
                </div>
              </div>
              </div>
        </div>
        <div class="block-content block-content-full text-end bg-body">
          <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Close</button>
          <button type="submit" id="btn-register" class="btn btn-sm btn-primary"">Filter</button>
        </div>
      </form>
      </div>
    </div>
  </div>
</div>
</div>
    </main>
    @include('layouts.footer')
</div>
      <script>
  function confirmationHapusData(url) {
    Swal.fire({
      title: 'Apakah Anda Yakin?',
      text: 'Data yang dipilih akan dihapus dari sistem!',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#B22222',
      cancelButtonColor: '#A9A9A9',
      confirmButtonText: 'Ya, hapus',
      cancelButtonText: 'Batal'
    }).then((result) => {
      if (!result.isConfirmed) return;
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = url;
      form.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}"><input type="hidden" name="_method" value="DELETE">';
      document.body.appendChild(form);
      form.submit();
    });
  }

  const todayCheck = document.getElementById('todayCheck');
  const tglAwal = document.getElementById('export_start_date');
  const tglAkhir = document.getElementById('export_end_date');

  todayCheck.addEventListener('change', () => {
    tglAwal.disabled = tglAkhir.disabled = todayCheck.checked;
  });

  todayCheck.closest('form').addEventListener('submit', (e) => {
    if (!todayCheck.checked && (!tglAwal.value || !tglAkhir.value)) {
      e.preventDefault();
      Swal.fire({ icon: 'warning', title: 'Oops...', text: 'Pilih Hari Ini atau isi rentang tanggal dulu!' });
    }
  });
</script>
</div>
@endsection