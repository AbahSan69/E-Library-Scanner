@extends('layouts.app')

@section('content')
@push('styles')
<style>
  .set-card { background:#fff; border:1px solid #e5e9f2; border-radius:16px; box-shadow:0 1px 3px rgba(16,24,40,.04); }
  .set-logo-preview { width:72px; height:72px; object-fit:contain; border-radius:12px; border:1px solid #e2e8f0; background:#f8fafc; padding:6px; }
</style>
@endpush

<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    <div class="content">

      <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-sm-center gap-2 mb-3">
        <div>
          <h3 class="h4 fw-bold mb-1">Pengaturan Perpustakaan</h3>
          <p class="text-muted fs-sm mb-0">Kelola profil instansi, aturan sirkulasi &amp; denda, tahun ajaran aktif, template cetak, dan cadangan database.</p>
        </div>
      </div>

      @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
          <strong>Periksa kembali input Anda:</strong>
          <ul class="mb-0 mt-1 fs-sm">
            @foreach ($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      @endif

      {{-- Navigasi Tab Responsif --}}
      @php
  $menu = [
    'profil'       => ['fa-building', 'Profil'],
    'aturan'       => ['fa-sliders-h', 'Aturan & Denda'],
    'tahun-ajaran' => ['fa-calendar-alt', 'Tahun Ajaran'],
    'template'     => ['fa-print', 'Template Cetak'],
  ];

  if ((int) auth()->user()->role_id === 1) {
    $menu['cadangan'] = ['fa-database', 'Cadangan (Backup)'];
  }
@endphp

<div class="set-card p-2 mb-3">
  <nav class="d-flex flex-nowrap overflow-auto gap-2">
    @foreach ($menu as $key => [$icon, $label])
      <a href="{{ route('admin.pengaturan.index', ['tab' => $key]) }}"
         class="btn flex-shrink-0 {{ $tab === $key ? 'btn-primary' : 'btn-alt-secondary' }}"
         @if ($tab === $key) aria-current="page" @endif>
        <i class="fa fa-fw {{ $icon }} me-1"></i>{{ $label }}
      </a>
    @endforeach
  </nav>
</div>

      {{-- TAB 1: PROFIL --}}
      @if ($tab === 'profil')
      <div class="set-card p-3 p-md-4">
        <h4 class="h5 fw-bold mb-3">Profil &amp; Identitas Perpustakaan</h4>
        <form action="{{ route('admin.pengaturan.profil.update') }}" method="POST" enctype="multipart/form-data">
          @csrf
          @method('PUT')
          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label" for="school_name">Nama Sekolah / Perpustakaan <span class="text-danger">*</span></label>
              <input type="text" id="school_name" name="school_name" class="form-control @error('school_name') is-invalid @enderror" value="{{ old('school_name', $cfg['school_name']) }}" required>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="school_city">Kota / Kabupaten <span class="text-danger">*</span></label>
              <input type="text" id="school_city" name="school_city" class="form-control @error('school_city') is-invalid @enderror" value="{{ old('school_city', $cfg['school_city']) }}" required>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="school_government">Instansi / Pemerintah</label>
              <input type="text" id="school_government" name="school_government" class="form-control" value="{{ old('school_government', $cfg['school_government']) }}">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="school_department">Dinas / Yayasan</label>
              <input type="text" id="school_department" name="school_department" class="form-control" value="{{ old('school_department', $cfg['school_department']) }}">
            </div>
            <div class="col-12">
              <label class="form-label" for="school_address">Alamat Lengkap <span class="text-danger">*</span></label>
              <input type="text" id="school_address" name="school_address" class="form-control @error('school_address') is-invalid @enderror" value="{{ old('school_address', $cfg['school_address']) }}" required>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="school_contact">Kontak / Website</label>
              <input type="text" id="school_contact" name="school_contact" class="form-control" value="{{ old('school_contact', $cfg['school_contact']) }}">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="library_email">Email Perpustakaan</label>
              <input type="email" id="library_email" name="library_email" class="form-control" value="{{ old('library_email', $cfg['library_email'] ?? '') }}" placeholder="perpus@sekolah.sch.id">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="library_hours">Jam Operasional</label>
              <input type="text" id="library_hours" name="library_hours" class="form-control" value="{{ old('library_hours', $cfg['library_hours'] ?? '') }}">
            </div>

            <div class="col-12"><hr class="my-1"></div>

            <div class="col-12 col-md-6">
              <label class="form-label" for="head_librarian_name">Nama Kepala Perpustakaan</label>
              <input type="text" id="head_librarian_name" name="head_librarian_name" class="form-control" value="{{ old('head_librarian_name', $cfg['head_librarian_name']) }}">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="head_librarian_nip">NIP Kepala Perpustakaan</label>
              <input type="text" id="head_librarian_nip" name="head_librarian_nip" class="form-control" value="{{ old('head_librarian_nip', $cfg['head_librarian_nip']) }}">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="principal_name">Nama Kepala Sekolah</label>
              <input type="text" id="principal_name" name="principal_name" class="form-control" value="{{ old('principal_name', $cfg['principal_name']) }}">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="principal_nip">NIP Kepala Sekolah</label>
              <input type="text" id="principal_nip" name="principal_nip" class="form-control" value="{{ old('principal_nip', $cfg['principal_nip']) }}">
            </div>

            <div class="col-12">
              <label class="form-label" for="logo">Logo Instansi / Perpustakaan (PNG/JPG/WEBP, maks 1 MB)</label>
              <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                <img src="{{ asset($cfg['school_logo_path']) }}" alt="Logo" class="set-logo-preview" id="logoPreview">
                <input type="file" id="logo" name="logo" class="form-control" accept=".png,.jpg,.jpeg,.webp">
              </div>
            </div>

            <div class="col-12 pt-2">
              <button type="submit" class="btn btn-primary w-100 w-sm-auto btn-touch-sm">
                <i class="fa fa-save me-1"></i> Simpan Profil
              </button>
            </div>
          </div>
        </form>
      </div>
      @endif

      {{-- TAB 2: ATURAN & DENDA --}}
      @if ($tab === 'aturan')
      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <div class="set-card p-3 p-md-4 h-100">
            <h4 class="h5 fw-bold mb-3">Aturan Sirkulasi &amp; Denda</h4>
            <form action="{{ route('admin.pengaturan.aturan.update') }}" method="POST">
              @csrf
              @method('PUT')
              <div class="row g-3">
                <div class="col-12 col-sm-4">
                  <label class="form-label" for="reading_loan_days">Lama Pinjam (hari)</label>
                  <input type="number" min="1" max="365" id="reading_loan_days" name="reading_loan_days" class="form-control" value="{{ old('reading_loan_days', $cfg['reading_loan_days']) }}" required>
                </div>
                <div class="col-12 col-sm-4">
                  <label class="form-label" for="reading_max_books">Maks. Buku Aktif</label>
                  <input type="number" min="1" max="50" id="reading_max_books" name="reading_max_books" class="form-control" value="{{ old('reading_max_books', $cfg['reading_max_books']) }}" required>
                </div>
                <div class="col-12 col-sm-4">
                  <label class="form-label" for="max_renewal_count">Maks. Perpanjang</label>
                  <input type="number" min="0" max="10" id="max_renewal_count" name="max_renewal_count" class="form-control" value="{{ old('max_renewal_count', $cfg['max_renewal_count'] ?? 1) }}" required>
                </div>
                <div class="col-12 col-sm-4">
                  <label class="form-label" for="fine_rate_per_day">Tarif Denda/Hari (Rp)</label>
                  <input type="number" min="0" id="fine_rate_per_day" name="fine_rate_per_day" class="form-control" value="{{ old('fine_rate_per_day', $cfg['fine_rate_per_day']) }}" required>
                </div>
                <div class="col-12 col-sm-4">
                  <label class="form-label" for="grace_period_days">Toleransi (hari)</label>
                  <input type="number" min="0" id="grace_period_days" name="grace_period_days" class="form-control" value="{{ old('grace_period_days', $cfg['grace_period_days']) }}" required>
                </div>
                <div class="col-12 col-sm-4">
                  <label class="form-label" for="max_fine_per_book">Plafon Denda (Rp, 0=tanpa batas)</label>
                  <input type="number" min="0" id="max_fine_per_book" name="max_fine_per_book" class="form-control" value="{{ old('max_fine_per_book', $cfg['max_fine_per_book']) }}" required>
                </div>

                <div class="col-12">
                  <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="exclude_saturday" value="1" id="exSab" {{ old('exclude_saturday', $cfg['exclude_saturday']) ? 'checked' : '' }}>
                    <label class="form-check-label" for="exSab">Kecualikan hari Sabtu dalam perhitungan denda</label>
                  </div>
                  <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="exclude_sunday" value="1" id="exMin" {{ old('exclude_sunday', $cfg['exclude_sunday']) ? 'checked' : '' }}>
                    <label class="form-check-label" for="exMin">Kecualikan hari Minggu dalam perhitungan denda</label>
                  </div>
                  <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="exclude_holidays" value="1" id="exLib" {{ old('exclude_holidays', $cfg['exclude_holidays']) ? 'checked' : '' }}>
                    <label class="form-check-label" for="exLib">Kecualikan hari libur nasional</label>
                  </div>
                  <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="prevent_duplicate_textbook_title" value="1" id="dupTxt" {{ old('prevent_duplicate_textbook_title', $cfg['prevent_duplicate_textbook_title']) ? 'checked' : '' }}>
                    <label class="form-check-label" for="dupTxt">Cegah pinjam judul buku paket ganda per siswa</label>
                  </div>
                  <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="clearance_block_if_unsettled" value="1" id="clrBlk" {{ old('clearance_block_if_unsettled', $cfg['clearance_block_if_unsettled']) ? 'checked' : '' }}>
                    <label class="form-check-label" for="clrBlk">Blokir cetak Surat Bebas Perpus bila ada tanggungan</label>
                  </div>
                </div>

                <div class="col-12 pt-2">
                  <button type="submit" class="btn btn-primary w-100 w-sm-auto btn-touch-sm">
                    <i class="fa fa-save me-1"></i> Simpan Aturan
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>

        <div class="col-12 col-lg-6">
          <div class="set-card p-3 p-md-4 h-100">
            <h4 class="h5 fw-bold mb-3">Daftar Hari Libur Nasional</h4>
            <form action="{{ route('admin.denda.libur.store') }}" method="POST" class="row g-2 mb-3">
              @csrf
              <div class="col-12 col-sm-4">
                <input type="date" name="tanggal" class="form-control" required>
              </div>
              <div class="col-12 col-sm-5">
                <input type="text" name="keterangan" class="form-control" placeholder="Keterangan libur">
              </div>
              <div class="col-12 col-sm-3 d-grid">
                <button type="submit" class="btn btn-alt-primary btn-touch-sm"><i class="fa fa-plus me-1"></i> Tambah</button>
              </div>
            </form>

            <div class="table-responsive">
              <table class="table table-bordered table-striped table-vcenter fs-sm mb-0">
                <thead>
                  <tr>
                    <th>Tanggal</th>
                    <th>Keterangan</th>
                    <th class="text-center" style="width:70px;">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($hariLibur as $h)
                    <tr>
                      <td class="text-nowrap">{{ $h->tanggal->format('d/m/Y') }}</td>
                      <td>{{ $h->keterangan ?: '-' }}</td>
                      <td class="text-center">
                        <form action="{{ route('admin.denda.libur.destroy', $h->id) }}" method="POST" onsubmit="return confirm('Hapus hari libur ini?')">
                          @csrf
                          @method('DELETE')
                          <button type="submit" class="btn btn-sm btn-alt-danger"><i class="fa fa-trash-alt"></i></button>
                        </form>
                      </td>
                    </tr>
                  @empty
                    <tr>
                      <td colspan="3" class="text-center text-muted py-4">Belum ada data hari libur.</td>
                    </tr>
                  @endforelse
                </tbody>
              </table>
            </div>
            <div class="mt-3">{{ $hariLibur->links() }}</div>
          </div>
        </div>
      </div>
      @endif

      {{-- TAB 3: TAHUN AJARAN --}}
      @if ($tab === 'tahun-ajaran')
      <div class="row g-3">
        <div class="col-12 col-lg-5">
          <div class="set-card p-3 p-md-4">
            <h4 class="h5 fw-bold mb-3">Tambah Tahun Ajaran</h4>
            <form action="{{ route('admin.pengaturan.tahun_ajaran.store') }}" method="POST" class="row g-3">
              @csrf
              <div class="col-12">
                <label class="form-label" for="ta_name">Nama Periode (mis. 2026/2027) <span class="text-danger">*</span></label>
                <input type="text" id="ta_name" name="name" class="form-control" placeholder="2026/2027" required>
              </div>
              <div class="col-12 col-sm-6">
                <label class="form-label" for="ta_start">Tanggal Mulai <span class="text-danger">*</span></label>
                <input type="date" id="ta_start" name="start_date" class="form-control" required>
              </div>
              <div class="col-12 col-sm-6">
                <label class="form-label" for="ta_end">Tanggal Selesai <span class="text-danger">*</span></label>
                <input type="date" id="ta_end" name="end_date" class="form-control" required>
              </div>
              <div class="col-12">
                <label class="form-label" for="ta_notes">Catatan</label>
                <input type="text" id="ta_notes" name="notes" class="form-control" placeholder="Opsional">
              </div>
              <div class="col-12">
                <button type="submit" class="btn btn-primary w-100 w-sm-auto btn-touch-sm">
                  <i class="fa fa-plus me-1"></i> Tambah Periode
                </button>
              </div>
            </form>
          </div>
        </div>

        <div class="col-12 col-lg-7">
          <div class="set-card p-3 p-md-4">
            <h4 class="h5 fw-bold mb-3">Daftar Tahun Ajaran</h4>
            <div class="table-responsive">
              <table class="table table-bordered table-striped table-vcenter fs-sm mb-0">
                <thead>
                  <tr>
                    <th>Periode</th>
                    <th>Rentang Tanggal</th>
                    <th>Status</th>
                    <th class="text-center">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($academicYears as $ay)
                    <tr>
                      <td class="fw-semibold">{{ $ay->name }}</td>
                      <td class="text-nowrap">{{ $ay->start_date->format('d/m/Y') }} - {{ $ay->end_date->format('d/m/Y') }}</td>
                      <td>
                        @if ($ay->is_active)
                          <span class="badge bg-success">Aktif</span>
                        @else
                          <span class="badge bg-secondary">Arsip</span>
                        @endif
                      </td>
                      <td class="text-center text-nowrap">
                        @if (!$ay->is_active)
                          <form action="{{ route('admin.pengaturan.tahun_ajaran.activate', $ay->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Aktifkan tahun ajaran {{ $ay->name }}?')">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-alt-success" title="Aktifkan">
                              <i class="fa fa-check me-1"></i> Aktifkan
                            </button>
                          </form>
                          <form action="{{ route('admin.pengaturan.tahun_ajaran.destroy', $ay->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus tahun ajaran {{ $ay->name }}?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-alt-danger" title="Hapus">
                              <i class="fa fa-trash-alt"></i>
                            </button>
                          </form>
                        @else
                          <span class="text-muted fs-xs">Sedang Berjalan</span>
                        @endif
                      </td>
                    </tr>
                  @empty
                    <tr>
                      <td colspan="4" class="text-center text-muted py-4">Belum ada data tahun ajaran.</td>
                    </tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
      @endif

      {{-- TAB 4: TEMPLATE CETAK --}}
      @if ($tab === 'template')
      <div class="set-card p-3 p-md-4">
        <h4 class="h5 fw-bold mb-3">Pengaturan Template Cetak &amp; Dokumen</h4>
        <form action="{{ route('admin.pengaturan.template.update') }}" method="POST">
          @csrf
          @method('PUT')
          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label" for="clearance_number_pattern">Pola Nomor Surat Bebas Perpus</label>
              <input type="text" id="clearance_number_pattern" name="clearance_number_pattern" class="form-control" value="{{ old('clearance_number_pattern', $cfg['clearance_number_pattern']) }}" required>
              <div class="form-text">Placeholder tersedia: <code>{NNN}</code>, <code>{ROMAWI}</code>, <code>{YYYY}</code>.</div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="card_title_text">Judul Kartu Anggota</label>
              <input type="text" id="card_title_text" name="card_title_text" class="form-control" value="{{ old('card_title_text', $cfg['card_title_text'] ?? 'KARTU ANGGOTA PERPUSTAKAAN') }}" required>
            </div>
            <div class="col-12">
              <label class="form-label" for="print_footer_note">Catatan Kaki Dokumen Cetak</label>
              <input type="text" id="print_footer_note" name="print_footer_note" class="form-control" value="{{ old('print_footer_note', $cfg['print_footer_note'] ?? '') }}">
            </div>
            <div class="col-12">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="print_header_enabled" value="1" id="prHead" {{ old('print_header_enabled', $cfg['print_header_enabled'] ?? true) ? 'checked' : '' }}>
                <label class="form-check-label" for="prHead">Tampilkan Kop Surat Resmi (dari tab Profil) pada PDF Laporan Bulanan</label>
              </div>
            </div>
            <div class="col-12 pt-2">
              <button type="submit" class="btn btn-primary w-100 w-sm-auto btn-touch-sm">
                <i class="fa fa-save me-1"></i> Simpan Template Cetak
              </button>
            </div>
          </div>
        </form>
      </div>
      @endif

      {{-- TAB 5: CADANGAN (BACKUP) --}}
      @if ($tab === 'cadangan' && (int) auth()->user()->role_id === 1)
      <div class="set-card p-3 p-md-4">
        <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-sm-center gap-2 mb-3">
          <div>
            <h4 class="h5 fw-bold mb-1">Cadangan Database (Backup)</h4>
            <p class="text-muted fs-sm mb-0">File disimpan aman di <code>storage/app/backups/</code> dan hanya dapat diunduh oleh Admin.</p>
          </div>
          <form action="{{ route('admin.pengaturan.cadangan.create') }}" method="POST" onsubmit="return confirm('Buat cadangan database sekarang?')">
            @csrf
            <button type="submit" class="btn btn-primary w-100 w-sm-auto btn-touch-sm">
              <i class="fa fa-plus-circle me-1"></i> Buat Cadangan Sekarang
            </button>
          </form>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered table-striped table-vcenter fs-sm mb-0">
            <thead>
              <tr>
                <th>Nama File</th>
                <th>Ukuran</th>
                <th>Dibuat Pada</th>
                <th class="text-center" style="width:160px;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($backups as $b)
                <tr>
                  <td class="font-monospace">{{ $b['name'] }}</td>
                  <td class="text-nowrap">{{ $b['size_human'] }}</td>
                  <td class="text-nowrap">{{ $b['created_at'] }}</td>
                  <td class="text-center text-nowrap">
                    <a href="{{ route('admin.pengaturan.cadangan.download', $b['name']) }}" class="btn btn-sm btn-alt-primary">
                      <i class="fa fa-download me-1"></i> Unduh
                    </a>
                    <form action="{{ route('admin.pengaturan.cadangan.destroy', $b['name']) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus file cadangan {{ $b['name'] }}?')">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-sm btn-alt-danger" title="Hapus">
                        <i class="fa fa-trash-alt"></i>
                      </button>
                    </form>
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="4" class="text-center text-muted py-4">Belum ada file cadangan. Klik <strong>Buat Cadangan Sekarang</strong> untuk membuat arsip pertama.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
      @endif

    </div>
  </main>
</div>

@push('scripts')
<script>
  document.getElementById('logo')?.addEventListener('change', function (e) {
    const file = e.target.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function (ev) {
      const img = document.getElementById('logoPreview');
      if (img && ev.target?.result) img.src = ev.target.result;
    };
    reader.readAsDataURL(file);
  });
</script>
@endpush
@endsection
