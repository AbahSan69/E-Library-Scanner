@extends('layouts.app')
@section('content')
@php
  $prefix    = $routePrefix ?? (auth()->user()->role_id == 2 ? 'petugas' : 'admin');
  $isPetugas = $prefix === 'petugas';
  $schoolName = app(\App\Services\LibrarySettingService::class)->get('school_name', 'SMAN 1 CITEUREUP');
@endphp
<style>
  .dir-card { background:#fff; border:1px solid #e5e9f2; border-radius:16px; box-shadow:0 1px 3px rgba(16,24,40,.04); }
  .dir-title { font-size:1.15rem; font-weight:700; color:#1e293b; }
  .dir-badge { background:#e0efff; color:#1d6fd8; font-size:.7rem; font-weight:600; padding:2px 10px; border-radius:20px; }
  .dir-desc { font-size:.75rem; color:#64748b; max-width:540px; }
  .dir-btn { font-size:.75rem; font-weight:600; border-radius:8px; padding:6px 14px; border:1px solid transparent; text-decoration:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; }
  .dir-btn-green { background:#059669; color:#fff; }
  .dir-btn-green:hover { background:#047857; color:#fff; }
  .dir-btn-light { background:#f1f5f9; color:#475569; border-color:#e2e8f0; }
  .dir-btn-light:hover { background:#e2e8f0; color:#334155; }
  .dir-btn-violet { background:#4f46e5; color:#fff; }
  .dir-btn-violet:hover { background:#4338ca; color:#fff; }
  .dir-btn-amber { background:#fff7ed; color:#c2410c; border-color:#fed7aa; }
  .dir-btn-amber:hover { background:#ffedd5; color:#9a3412; }
  .dir-search { background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; font-size:.8rem; }
  .dir-table th { font-size:.7rem; letter-spacing:.04em; text-transform:uppercase; color:#475569; font-weight:700; border-bottom:1px solid #e5e9f2; padding:14px 16px; white-space:nowrap; }
  .dir-table td { padding:12px 16px; font-size:.82rem; vertical-align:middle; border-color:#f1f5f9; }
  .dir-code { font-family:monospace; background:#f1f5f9; border-radius:6px; padding:2px 8px; font-size:.75rem; }
  .dir-empty { padding:60px 0; text-align:center; }
  .dir-empty i { font-size:2.5rem; color:#cbd5e1; }
  .lib-card { width:100%; max-width:380px; aspect-ratio:1.586; margin:0 auto; border-radius:16px; padding:16px; color:#fff; position:relative; overflow:hidden; background:linear-gradient(135deg,#08185a 0%,#1d4ed8 55%,#0ea5e9 100%); box-shadow:0 6px 18px rgba(29,78,216,.25); display:flex; flex-direction:column; }
  .lib-card::after { content:''; position:absolute; right:-60px; top:-60px; width:200px; height:200px; border-radius:50%; background:rgba(255,255,255,.12); }
  .lib-head { display:flex; align-items:center; gap:10px; position:relative; z-index:1; }
  .lib-logo { width:38px; height:38px; border-radius:50%; background:#fff; padding:3px; object-fit:contain; }
  .lib-sub { font-size:.55rem; letter-spacing:.18em; color:#bae6fd; font-weight:600; line-height:1; }
  .lib-school { font-size:.85rem; font-weight:700; line-height:1.2; }
  .lib-name { font-size:1rem; font-weight:700; margin-top:14px; line-height:1.2; position:relative; z-index:1; }
  .lib-kelas { display:inline-block; background:#fff; color:#0c266e; font-size:.65rem; font-weight:600; border-radius:20px; padding:2px 10px; margin-top:4px; align-self:flex-start; position:relative; z-index:1; }
  .lib-bar { background:#fff; color:#0f172a; border-radius:10px; margin-top:auto; padding:6px 8px 4px; text-align:center; position:relative; z-index:1; }
  .lib-bar img { height:34px; max-width:100%; }
  .lib-bar div { font-size:.65rem; font-weight:600; letter-spacing:.16em; }
</style>

<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    {{-- <div class="bg-primary-darker">
      <div class="content py-3">
        <div class="d-lg-none">
          <button type="button" class="btn w-100 btn-alt-secondary d-flex justify-content-between align-items-center" data-toggle="class-toggle" data-target="#main-navigation" data-class="d-none">
            Menu <i class="fa fa-bars"></i>
          </button>
        </div>
        @include($isPetugas ? 'petugas.layouts.navbar' : 'admin.layouts.navbar') --}}

    <div class="content">

      {{-- Sub-navigasi Modul Keanggotaan Siswa --}}
      @include('partials.keanggotaan_nav', ['prefix' => $prefix])

      @if (session('import_errors'))
        <div class="alert alert-danger">
          <strong>Laporan baris gagal saat impor Excel:</strong>
          <ul class="mb-0 mt-2 fs-sm">
            @foreach (session('import_errors') as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      @if (session('arsip_ditahan') && count(session('arsip_ditahan')) > 0)
        <div class="alert alert-warning">
          <strong>Daftar siswa yang ditahan (belum diarsipkan karena masih memiliki tanggungan):</strong>
          <ul class="mb-0 mt-2 fs-sm">
            @foreach (session('arsip_ditahan') as $dt)
              <li><b>{{ $dt->nama }}</b> ({{ $dt->nisn }} — {{ $dt->kelas }}): {{ implode(', ', $dt->reasons ?? []) }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      {{-- HEADER --}}
<div class="dir-card p-3 p-md-4 mb-3">
  <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">

    {{-- Judul --}}
    <div>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <i class="fa fa-graduation-cap text-primary"></i>
        <span class="dir-title">Direktori Data Siswa</span>
        <span class="dir-badge">{{ number_format($total_siswa, 0, ',', '.') }} Siswa</span>
        <span class="dir-badge">{{ count($kelasList) }} Rombel Aktif</span>
      </div>
      <p class="dir-desc mt-2 mb-0">Kelola data siswa, kartu perpustakaan, dan arsip kelulusan.</p>
    </div>

    {{-- Aksi --}}
    <div class="d-flex flex-wrap gap-2 flex-shrink-0">

      {{-- Excel --}}
      <div class="dropdown">
        <button type="button" class="dir-btn dir-btn-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
          <i class="fa fa-file-excel text-success"></i> Excel
        </button>
        <ul class="dropdown-menu shadow-sm">
          <li>
            <button type="button" class="dropdown-item" id="btnImportTrigger" onclick="document.getElementById('fileInput').click();">
              <i class="fa fa-fw fa-file-import me-2"></i> Import data siswa
            </button>
          </li>
          <li>
            <a class="dropdown-item" href="{{ route($prefix . '.export_siswa', request()->only('q', 'kelas', 'status')) }}">
              <i class="fa fa-fw fa-file-export me-2"></i> Export data siswa (.xlsx)
            </a>
          </li>
          <li><hr class="dropdown-divider"></li>
          <li>
            <a class="dropdown-item" href="{{ route($prefix . '.download_format_siswa') }}">
              <i class="fa fa-fw fa-download me-2"></i> Unduh template import
            </a>
          </li>
        </ul>
      </div>

      {{-- Kartu --}}
      @can('kartu.cetak')
        <div class="dropdown">
          <button type="button" class="dir-btn dir-btn-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fa fa-id-card text-primary"></i> Kartu
          </button>
          <ul class="dropdown-menu shadow-sm">
            <li><h6 class="dropdown-header">Siswa yang dicentang</h6></li>
            <li>
              <button type="button" id="printSelectedA4Btn" class="dropdown-item">
                <i class="fa fa-fw fa-print me-2"></i> Cetak A4
              </button>
            </li>
            <li>
              <button type="button" id="downloadSelectedBtn" class="dropdown-item">
                <i class="fa fa-fw fa-file-archive me-2"></i> Unduh ZIP
              </button>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item" href="{{ route($prefix . '.kartu_kelas') }}">
                <i class="fa fa-fw fa-users me-2"></i> Unduh ZIP kartu per kelas
              </a>
            </li>
          </ul>
        </div>
      @endcan

      {{-- Arsip --}}
      <button type="button" class="dir-btn dir-btn-amber" data-bs-toggle="modal" data-bs-target="#modal-arsip-kelas">
        <i class="fa fa-archive"></i> Arsipkan Kelas
      </button>

      {{-- Aksi utama --}}
      <button type="button" class="dir-btn dir-btn-green" data-bs-toggle="modal" data-bs-target="#modal-tambah-siswa">
        <i class="fa fa-plus"></i> Tambah Siswa
      </button>
    </div>
  </div>

  {{-- Form import (tersembunyi) --}}
  <form action="{{ route($prefix . '.import_siswa') }}" method="POST" enctype="multipart/form-data" id="importForm" class="d-none">
    @csrf
    <input type="file" name="file" id="fileInput" accept=".xlsx,.xls,.csv" required>
  </form>
</div>

      {{-- FILTER --}}
      <form action="{{ route($prefix . '.siswa') }}" method="GET" class="dir-card p-3 mb-3">
        <div class="row g-2 align-items-center">
          <div class="col-lg-6">
            <div class="position-relative">
              <i class="fa fa-search position-absolute text-muted" style="left:14px; top:50%; transform:translateY(-50%);"></i>
              <input type="text" name="q" class="form-control dir-search ps-5" placeholder="Cari nama siswa, NIS, NISN, atau kode barcode kartu..." value="{{ request('q') }}">
            </div>
          </div>
          <div class="col-6 col-lg-3">
            <select name="kelas" class="form-select dir-search" onchange="this.form.submit()">
              <option value="">Semua Rombel / Kelas ({{ count($kelasList) }} Kelas)</option>
              @foreach($kelasList as $kelas)
                <option value="{{ $kelas }}" {{ request('kelas') == $kelas ? 'selected' : '' }}>{{ $kelas }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6 col-lg-3">
            <select name="status" class="form-select dir-search" onchange="this.form.submit()">
              <option value="">Status: Aktif &amp; Terdaftar</option>
              @foreach(\App\Models\Siswa::statusList() as $stKey => $stLabel)
                <option value="{{ $stKey }}" {{ request('status') === $stKey ? 'selected' : '' }}>Status: {{ $stLabel }}</option>
              @endforeach
              <option value="archived" {{ request('status') === 'archived' ? 'selected' : '' }}>Diarsipkan (Lulus)</option>
            </select>
          </div>
        </div>
      </form>

      {{-- TABEL --}}
      <div class="dir-card overflow-hidden">
        <div class="table-responsive">
          <table class="table dir-table mb-0">
            <thead>
              <tr>
                <th style="width:40px;"><input type="checkbox" id="checkAll"></th>
                <th>NIS &amp; NISN</th>
                <th>Nama Lengkap Siswa</th>
                <th>Kelas</th>
                <th>L/P</th>
                <th>Status</th>
                <th>Kode Barcode Kartu</th>
                <th class="text-end">Aksi &amp; Kartu</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($siswa as $s)
                @php
                  $st = $s->status ?: 'active';
                  $stBadge = ['active' => 'bg-success-light text-success', 'graduated' => 'bg-info-light text-info', 'transferred' => 'bg-warning-light text-warning', 'inactive' => 'bg-secondary text-white'][$st] ?? 'bg-secondary text-white';
                @endphp
                <tr>
                  <td><input type="checkbox" class="checkItem" value="{{ $s->id }}"></td>
                  <td>
                    @if(!empty($s->nis))<div class="fw-semibold">{{ $s->nis }}</div>@endif
                    <div class="text-muted" style="font-size:.75rem;">{{ $s->nisn }}</div>
                  </td>
                  <td class="fw-semibold">{{ $s->nama }}</td>
                  <td>{{ $s->kelas }}</td>
                  <td>{{ $s->jenis_kelamin == 'L' ? 'Laki-laki' : ($s->jenis_kelamin == 'P' ? 'Perempuan' : '-') }}</td>
                  <td>
                    <span class="badge {{ $stBadge }}">{{ $s->status_label }}</span>
                    @if($s->trashed()) <span class="badge bg-secondary">Arsip</span> @endif
                  </td>
                  <td><span class="dir-code">{{ $s->kode_kartu }}</span></td>
                  <td class="text-end">
                    <div class="btn-group">
                      @can('kartu.cetak')
                        <button class="btn btn-sm btn-alt-primary download-barcode me-1" data-id="{{ $s->id }}" title="Download Kartu Perpustakaan (PNG)">
                          <i class="fa fa-id-card"></i>
                        </button>
                      @endcan
                      <button class="btn btn-sm btn-alt-info me-1" title="Detail & Pratinjau Kartu" data-bs-toggle="modal" data-bs-target="#modal-detail-{{ $s->id }}">
                        <i class="fa fa-info"></i>
                      </button>
                      <button class="btn btn-sm btn-alt-warning me-1" title="Edit" data-bs-toggle="modal" data-bs-target="#modal-edit-{{ $s->id }}">
                        <i class="fa fa-pencil"></i>
                      </button>
                      <a href="{{ route($prefix . '.keanggotaan.index', ['q' => $s->nisn]) }}" class="btn btn-sm btn-alt-secondary" title="Kelola status keanggotaan">
                        <i class="fa fa-user-cog"></i>
                      </a>
                    </div>
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="8">
                    <div class="dir-empty">
                      <i class="fa fa-users"></i>
                      <div class="fw-bold mt-3">Belum Ada Data Siswa Sesuai Filter</div>
                      <div class="text-muted mb-3" style="font-size:.75rem;">Klik "Import Excel Siswa" untuk mengunggah daftar siswa SMA Negeri 1 Citeureup (.xlsx / .csv).</div>
                      <button type="button" class="dir-btn dir-btn-green" onclick="document.getElementById('fileInput').click();"><i class="fa fa-file-import"></i> Import Data Siswa dari Excel</button>
                      <a href="{{ route($prefix . '.download_format_siswa') }}" class="dir-btn dir-btn-light"><i class="fa fa-download"></i> Download Template Excel (.xlsx)</a>
                    </div>
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-3 border-top" style="font-size:.75rem; color:#64748b;">
          <div>
            Menampilkan <span class="text-primary">{{ $siswa->firstItem() ?? 0 }} - {{ $siswa->lastItem() ?? 0 }}</span> dari {{ $siswa->total() }} siswa
          </div>
          <div>{{ $siswa->links() }}</div>
        </div>
      </div>
    </div>

    {{-- MODAL DETAIL + EDIT PER SISWA --}}
    @foreach ($siswa as $s)
      <div class="modal fade" id="modal-detail-{{ $s->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <div class="block block-rounded block-transparent mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">Detail Anggota &amp; Pratinjau Kartu</h3>
                <div class="block-options">
                  <button type="button" class="btn-block-option" data-bs-dismiss="modal"><i class="fa fa-fw fa-times"></i></button>
                </div>
              </div>
              <div class="block-content fs-sm">
                @if($s->nis)<div class="mb-2"><strong>NIS:</strong> {{ $s->nis }}</div>@endif
                <div class="mb-2"><strong>NISN:</strong> {{ $s->nisn }}</div>
                <div class="mb-2"><strong>Kode Kartu:</strong> <span class="font-monospace">{{ $s->kode_kartu }}</span></div>
                <div class="mb-2"><strong>Nama:</strong> {{ $s->nama }}</div>
                <div class="mb-2"><strong>Kelas:</strong> {{ $s->kelas }}</div>
                <div class="mb-2"><strong>Jenis Kelamin:</strong> {{ $s->jenis_kelamin }}</div>
                <div class="mb-2"><strong>Tanggal Lahir:</strong> {{ $s->tanggal_lahir ?: '-' }}</div>
                <div class="mb-2"><strong>Alamat:</strong> {{ $s->alamat ?: '-' }}</div>
                <div class="mb-2"><strong>No HP / WhatsApp:</strong> {{ $s->no_hp ?: '-' }}</div>
                <div class="mb-3"><strong>Status:</strong> {{ $s->status_label }}</div>

                <div class="lib-card mb-3">
                  <div class="lib-head">
                    <img class="lib-logo" src="{{ asset('assets/oneui/media/favicons/logo_sman1citeurep.png') }}" alt="Logo">
                    <div>
                      <div class="lib-sub">PERPUSTAKAAN</div>
                      <div class="lib-school">{{ $schoolName }}</div>
                    </div>
                  </div>
                  <div class="lib-name">{{ \Illuminate\Support\Str::limit($s->nama, 32) }}</div>
                  <div class="lib-kelas">Kelas {{ $s->kelas }}</div>
                  <div class="lib-bar">
                    <img src="data:image/png;base64,{{ (new \Milon\Barcode\DNS1D())->getBarcodePNG($s->kode_kartu, 'C128', 2, 42) }}" alt="barcode">
                    <div>{{ $s->kode_kartu }}</div>
                  </div>
                </div>
              </div>
              <div class="block-content block-content-full text-end bg-body">
                <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Tutup</button>
                @can('kartu.cetak')
                  <button type="button" class="btn btn-sm btn-primary download-barcode" data-id="{{ $s->id }}"><i class="fa fa-download me-1"></i> Download Kartu PNG</button>
                @endcan
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal fade" id="modal-edit-{{ $s->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <div class="block block-rounded block-transparent mb-0">
              <div class="block-header block-header-default">
                <h3 class="block-title">Edit Data Siswa</h3>
                <div class="block-options">
                  <button type="button" class="btn-block-option" data-bs-dismiss="modal"><i class="fa fa-fw fa-times"></i></button>
                </div>
              </div>
              <form action="{{ route($prefix . '.edit_siswa') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="id" value="{{ $s->id }}">
                <div class="block-content fs-sm">
                  <div class="row g-2 mb-3">
                    <div class="col-6">
                      <label class="form-label">NIS (Opsional)</label>
                      <input type="text" class="form-control" name="nis" value="{{ $s->nis }}" maxlength="25">
                    </div>
                    <div class="col-6">
                      <label class="form-label">NISN <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="nisn" value="{{ $s->nisn }}" maxlength="12" required>
                    </div>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="nama" value="{{ $s->nama }}" required>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Kelas / Rombel <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="kelas" value="{{ $s->kelas }}" required>
                  </div>
                  <div class="mb-3">
                    <label class="form-label d-block">Jenis Kelamin <span class="text-danger">*</span></label>
                    <div class="form-check form-check-inline">
                      <input class="form-check-input" type="radio" id="laki-{{ $s->id }}" name="jenis_kelamin" value="L" {{ $s->jenis_kelamin == 'L' ? 'checked' : '' }} required>
                      <label class="form-check-label" for="laki-{{ $s->id }}">Laki-laki</label>
                    </div>
                    <div class="form-check form-check-inline">
                      <input class="form-check-input" type="radio" id="perempuan-{{ $s->id }}" name="jenis_kelamin" value="P" {{ $s->jenis_kelamin == 'P' ? 'checked' : '' }} required>
                      <label class="form-check-label" for="perempuan-{{ $s->id }}">Perempuan</label>
                    </div>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Tanggal Lahir</label>
                    <input type="date" class="form-control" name="tanggal_lahir" value="{{ $s->tanggal_lahir }}">
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Foto Kartu Anggota (JPG/PNG maks 2 MB)</label>
                    <input type="file" class="form-control" name="foto" accept=".jpg,.jpeg,.png">
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Alamat</label>
                    <textarea class="form-control" name="alamat" rows="2">{{ $s->alamat }}</textarea>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Nomor Handphone</label>
                    <input type="text" class="form-control" name="no_hp" maxlength="30" value="{{ $s->no_hp }}">
                  </div>
                </div>
                <div class="block-content block-content-full text-end bg-body">
                  <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                  <button type="submit" class="btn btn-sm btn-primary">Simpan Perubahan</button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    @endforeach

    {{-- MODAL TAMBAH SISWA --}}
    <div class="modal fade" id="modal-tambah-siswa" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="block block-rounded block-transparent mb-0">
            <div class="block-header block-header-default">
              <h3 class="block-title">Tambah Data Siswa</h3>
              <div class="block-options">
                <button type="button" class="btn-block-option" data-bs-dismiss="modal"><i class="fa fa-fw fa-times"></i></button>
              </div>
            </div>
            <form action="{{ route($prefix . '.simpan_siswa') }}" method="POST" enctype="multipart/form-data">
              @csrf
              <div class="block-content fs-sm">
                <div class="row g-2 mb-3">
                  <div class="col-6">
                    <label class="form-label">NIS (Opsional)</label>
                    <input type="text" class="form-control" name="nis" placeholder="Contoh: 240012" maxlength="25">
                  </div>
                  <div class="col-6">
                    <label class="form-label">NISN <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="nisn" placeholder="10 digit NISN" maxlength="12" required>
                  </div>
                </div>
                <div class="mb-3">
                  <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="nama" placeholder="Nama lengkap siswa" required>
                </div>
                <div class="mb-3">
                  <label class="form-label">Kelas / Rombel <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="kelas" placeholder="Contoh: X IPA 1" required>
                </div>
                <div class="mb-3">
                  <label class="form-label d-block">Jenis Kelamin <span class="text-danger">*</span></label>
                  <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" id="laki-new" name="jenis_kelamin" value="L" required>
                    <label class="form-check-label" for="laki-new">Laki-laki</label>
                  </div>
                  <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" id="perempuan-new" name="jenis_kelamin" value="P" required>
                    <label class="form-check-label" for="perempuan-new">Perempuan</label>
                  </div>
                </div>
                <div class="mb-3">
                  <label class="form-label">Tanggal Lahir</label>
                  <input type="date" class="form-control" name="tanggal_lahir" max="{{ date('Y-m-d') }}">
                </div>
                <div class="mb-3">
                  <label class="form-label">Foto Kartu Anggota (Opsional, JPG/PNG maks 2 MB)</label>
                  <input type="file" class="form-control" name="foto" accept=".jpg,.jpeg,.png">
                </div>
                <div class="mb-3">
                  <label class="form-label">Alamat</label>
                  <textarea class="form-control" name="alamat" rows="2" placeholder="Alamat siswa"></textarea>
                </div>
                <div class="mb-3">
                  <label class="form-label">Nomor Handphone</label>
                  <input type="text" class="form-control" name="no_hp" placeholder="08xxxxxxxxxx" maxlength="30">
                </div>
              </div>
              <div class="block-content block-content-full text-end bg-body">
                <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-primary">Simpan Siswa</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    {{-- MODAL ARSIPKAN SISWA PER KELAS (KONFIRMASI 2 LANGKAH) --}}
    <div class="modal fade" id="modal-arsip-kelas" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="block block-rounded block-transparent mb-0">
            <div class="block-header block-header-default">
              <h3 class="block-title">Arsipkan / Luluskan Siswa per Kelas</h3>
              <div class="block-options">
                <button type="button" class="btn-block-option" data-bs-dismiss="modal"><i class="fa fa-fw fa-times"></i></button>
              </div>
            </div>
            <form action="{{ route($prefix . '.siswa.arsip_kelas') }}" method="POST" id="formArsipKelas">
              @csrf
              <div class="block-content fs-sm">
                <div class="alert alert-info py-2 fs-xs">
                  Data siswa <b>tidak dihapus permanen</b>, melainkan diubah ke status <b>Lulus/Alumni</b> dan diarsipkan agar riwayat pinjaman &amp; bebas pustaka tetap utuh.
                </div>

                {{-- Langkah 1 --}}
                <div class="mb-3">
                  <label class="form-label fw-semibold">Langkah 1: Pilih Kelas &amp; Tahun Lulus</label>
                  <div class="row g-2">
                    <div class="col-8">
                      <select name="kelas" id="arsipKelasSelect" class="form-select" required>
                        <option value="">-- Pilih Rombel / Kelas --</option>
                        @foreach ($activeByClass as $namaKelas => $jmlAktif)
                          <option value="{{ $namaKelas }}">{{ $namaKelas }} ({{ $jmlAktif }} siswa aktif)</option>
                        @endforeach
                      </select>
                    </div>
                    <div class="col-4">
                      <input type="number" name="tahun_lulus" class="form-control" value="{{ date('Y') }}" min="2000" max="2100" required>
                    </div>
                  </div>
                </div>

                <div class="d-grid mb-3">
                  <button type="button" class="btn btn-sm btn-alt-primary" id="btnCekDampakArsip">
                    <i class="fa fa-search me-1"></i> Periksa Jumlah Terdampak &amp; Tanggungan
                  </button>
                </div>

                {{-- Langkah 2 (muncul setelah pratinjau) --}}
                <div id="arsipStep2Box" class="d-none border rounded p-3 bg-body-light">
                  <div id="arsipPreviewInfo" class="mb-2"></div>
                  <div id="arsipUnsettledBox" class="alert alert-warning py-2 fs-xs d-none"></div>

                  <div class="form-check mb-2 d-none" id="arsipPaksaWrap">
                    <input class="form-check-input" type="checkbox" name="paksa" value="1" id="arsipPaksaCheck">
                    <label class="form-check-label fs-xs" for="arsipPaksaCheck">
                      Tetap arsipkan siswa yang masih memiliki tanggungan (catatan tanggungan tetap melekat).
                    </label>
                  </div>

                  <label class="form-label fw-semibold fs-xs mt-2">
                    Langkah 2: Ketik kata <code>ARSIPKAN</code> untuk mengonfirmasi
                  </label>
                  <input type="text" name="konfirmasi_arsip" id="konfirmasiArsipInput" class="form-control form-control-sm" placeholder="Ketik ARSIPKAN" autocomplete="off" required>
                </div>
              </div>
              <div class="block-content block-content-full text-end bg-body">
                <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-warning" id="btnSubmitArsipKelas" disabled>
                  <i class="fa fa-archive me-1"></i> Konfirmasi Arsipkan Kelas
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

  </main>
  @include('layouts.footer')
</div>

<script>
  document.getElementById('fileInput')?.addEventListener('change', function () {
    if (this.files.length > 0) {
      const btn = document.getElementById('btnImportTrigger');
      if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Mengimpor...'; }
      document.getElementById('importForm').submit();
    }
  });

  document.addEventListener('click', function (e) {
    const dlBtn = e.target.closest('.download-barcode');
    if (dlBtn) {
      const id = dlBtn.getAttribute('data-id');
      window.location.href = @json(route($prefix . '.kartu_siswa', '__ID__')).replace('__ID__', id);
    }
  });

  function submitSelectedCards(format) {
    const checked = document.querySelectorAll('.checkItem:checked');
    if (checked.length < 1) {
      return Swal.fire('Perhatian', 'Pilih minimal satu siswa terlebih dahulu.', 'warning');
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = @json(route($prefix . '.kartu_siswa_bulk'));

    const csrf = document.createElement('input');
    csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = @json(csrf_token());
    form.appendChild(csrf);

    const fmt = document.createElement('input');
    fmt.type = 'hidden'; fmt.name = 'format'; fmt.value = format;
    form.appendChild(fmt);

    checked.forEach(cb => {
      const inp = document.createElement('input');
      inp.type = 'hidden'; inp.name = 'selected[]'; inp.value = cb.value;
      form.appendChild(inp);
    });

    document.body.appendChild(form);
    form.submit();
  }

  document.getElementById('downloadSelectedBtn')?.addEventListener('click', () => submitSelectedCards('zip'));
  document.getElementById('printSelectedA4Btn')?.addEventListener('click', () => submitSelectedCards('a4'));

  document.getElementById('checkAll')?.addEventListener('change', function () {
    document.querySelectorAll('.checkItem').forEach(cb => cb.checked = this.checked);
  });

  // Konfirmasi 2 Langkah Arsipkan Kelas
  const arsipSelect  = document.getElementById('arsipKelasSelect');
  const step2Box     = document.getElementById('arsipStep2Box');
  const previewInfo  = document.getElementById('arsipPreviewInfo');
  const unsettledBox = document.getElementById('arsipUnsettledBox');
  const paksaWrap    = document.getElementById('arsipPaksaWrap');
  const confirmInp   = document.getElementById('konfirmasiArsipInput');
  const submitArsip  = document.getElementById('btnSubmitArsipKelas');

  arsipSelect?.addEventListener('change', () => {
    step2Box.classList.add('d-none');
    submitArsip.disabled = true;
    confirmInp.value = '';
  });

  document.getElementById('btnCekDampakArsip')?.addEventListener('click', async () => {
    const kelas = arsipSelect.value;
    if (!kelas) {
      return Swal.fire('Pilih Kelas', 'Pilih rombel/kelas terlebih dahulu.', 'info');
    }
    const res = await fetch(@json(route($prefix . '.siswa.arsip_preview')) + '?kelas=' + encodeURIComponent(kelas));
    const data = await res.json();
    step2Box.classList.remove('d-none');

    if (!data.ok) {
      previewInfo.textContent = data.message || 'Kelas kosong.';
      unsettledBox.classList.add('d-none');
      paksaWrap.classList.add('d-none');
      return;
    }

    previewInfo.innerHTML = '';
    const strong = document.createElement('strong');
    strong.textContent = `Dampak Kelas ${data.kelas}: ${data.total_siswa} siswa aktif (${data.clear_count} bersih, ${data.unsettled_count} masih bertanggungan).`;
    previewInfo.appendChild(strong);

    if (data.unsettled_count > 0) {
      unsettledBox.classList.remove('d-none');
      paksaWrap.classList.remove('d-none');
      unsettledBox.textContent = `${data.unsettled_count} siswa masih punya pinjaman/denda (otomatis ditahan kecuali kotak paksa dicentang).`;
    } else {
      unsettledBox.classList.add('d-none');
      paksaWrap.classList.add('d-none');
    }
  });

  confirmInp?.addEventListener('input', function () {
    submitArsip.disabled = (this.value.trim() !== 'ARSIPKAN');
  });
</script>
@endsection
