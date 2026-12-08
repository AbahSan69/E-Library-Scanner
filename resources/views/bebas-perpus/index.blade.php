@extends('layouts.app')

@section('content')
@php
  $isPetugas = auth()->user()->role_id == 2;
  $sirkulasiUrl = $isPetugas ? route('petugas.peminjaman') : route('admin.sirkulasi');
  $dendaUrl     = $isPetugas ? route('petugas.denda.index') : route('admin.denda');
@endphp
<style>
  .bp-card { background:#fff; border:1px solid #e5e9f2; border-radius:16px; box-shadow:0 1px 3px rgba(16,24,40,.04); }
  .bp-btn { font-size:.78rem; font-weight:600; border-radius:8px; padding:7px 14px; border:1px solid transparent; text-decoration:none; display:inline-flex; align-items:center; gap:6px; }
  .bp-btn-green { background:#059669; color:#fff; }
  .bp-btn-green:hover { background:#047857; color:#fff; }
  .bp-btn-blue { background:#2563eb; color:#fff; }
  .bp-btn-blue:hover { background:#1d4ed8; color:#fff; }
  .bp-btn-light { background:#f8fafc; color:#334155; border-color:#cbd5e1; }
  .bp-btn-light:hover { background:#f1f5f9; color:#0f172a; }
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
      @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
      @if (session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif

      {{-- Header & Tab --}}
      <div class="bp-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
          <div>
            <div class="d-flex align-items-center gap-2">
              <i class="fa fa-certificate text-warning fs-4"></i>
              <h3 class="h4 fw-bold mb-0">Kartu &amp; Surat Bebas Perpus</h3>
              @if ($activeYear)
                <span class="badge bg-primary-light text-light">TA {{ $activeYear->name }}</span>
              @endif
            </div>
            <p class="text-muted fs-sm mb-0 mt-1">
              Pemeriksaan otomatis pinjaman buku bacaan, buku paket, dan denda sebelum menerbitkan Surat Keterangan Bebas Pustaka bernomor unik.
            </p>
          </div>

          <div class="d-flex flex-wrap gap-2">
            <a href="{{ route($routePrefix . '.bebas_perpus.index', array_merge(request()->except('tab'), ['tab' => 'periksa'])) }}"
               class="btn btn-sm {{ $tab === 'periksa' ? 'btn-primary' : 'btn-alt-secondary' }}">
              <i class="fa fa-check-double me-1"></i> Pemeriksaan Kewajiban
            </a>
            <a href="{{ route($routePrefix . '.bebas_perpus.index', array_merge(request()->except('tab'), ['tab' => 'riwayat'])) }}"
               class="btn btn-sm {{ $tab === 'riwayat' ? 'btn-primary' : 'btn-alt-secondary' }}">
              <i class="fa fa-history me-1"></i> Riwayat Penerbitan ({{ $history->total() }})
            </a>
          </div>
        </div>
      </div>

      {{-- Filter & Aksi Per Kelas --}}
      <div class="bp-card p-3 mb-3">
        <form method="GET" action="{{ route($routePrefix . '.bebas_perpus.index') }}" class="row g-2 align-items-end">
          <input type="hidden" name="tab" value="{{ $tab }}">
          <div class="col-12 col-md-4">
            <label class="form-label fs-xs fw-semibold mb-1">Cari Siswa / Nomor Surat</label>
            <input type="text" name="q" value="{{ $filter['q'] }}" class="form-control form-control-sm" placeholder="Nama, NIS, NISN, barcode, atau nomor surat...">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label fs-xs fw-semibold mb-1">Pilih Kelas / Rombel</label>
            <select name="kelas" class="form-select form-select-sm">
              <option value="">Semua Kelas ({{ count($kelasList) }})</option>
              @foreach ($kelasList as $k)
                <option value="{{ $k }}" {{ $filter['kelas'] === $k ? 'selected' : '' }}>{{ $k }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label fs-xs fw-semibold mb-1">Status Anggota</label>
            <select name="member_status" class="form-select form-select-sm">
              <option value="">Aktif</option>
              @foreach (\App\Models\Siswa::statusList() as $stKey => $stLabel)
                <option value="{{ $stKey }}" {{ $filter['member_status'] === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-12 col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="fa fa-search me-1"></i> Tampilkan</button>
            <a href="{{ route($routePrefix . '.bebas_perpus.index', ['tab' => $tab]) }}" class="btn btn-sm btn-alt-secondary">Reset</a>
          </div>
        </form>

        <hr class="my-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="fs-xs text-muted">
            @if ($blockUnsettled)
              <i class="fa fa-shield-alt text-success me-1"></i> Kebijakan aktif: Siswa yang <b>Belum Bebas</b> diblokir dari pencetakan.
            @else
              <i class="fa fa-exclamation-triangle text-warning me-1"></i> Kebijakan aktif: Siswa belum bebas dicetak dengan watermark draf.
            @endif
          </div>
          <div class="d-flex flex-wrap gap-2">
            @if ($filter['kelas'] !== '')
              <a href="{{ route($routePrefix . '.bebas_perpus.kelas_pdf', ['kelas' => $filter['kelas']]) }}" class="bp-btn bp-btn-blue">
                <i class="fa fa-file-pdf"></i> PDF Gabungan Kelas {{ $filter['kelas'] }}
              </a>
              <a href="{{ route($routePrefix . '.bebas_perpus.kelas_zip', ['kelas' => $filter['kelas']]) }}" class="bp-btn bp-btn-green">
                <i class="fa fa-file-archive"></i> Download ZIP Kelas {{ $filter['kelas'] }}
              </a>
            @else
              <a href="{{ route($routePrefix . '.bebas_perpus.kelas_zip') }}" class="bp-btn bp-btn-green">
                <i class="fa fa-file-archive"></i> Download ZIP Semua Kelas
              </a>
            @endif
          </div>
        </div>
      </div>

      @if ($tab === 'periksa')
        <div class="bp-card overflow-hidden">
          <div class="table-responsive">
            <table class="table table-hover table-vcenter fs-sm mb-0">
              <thead class="bg-body-light">
                <tr>
                  <th>NIS / NISN</th>
                  <th>Nama Siswa</th>
                  <th>Kelas</th>
                  <th>Status Bebas Perpus</th>
                  <th>Rincian Kewajiban &amp; Tautan</th>
                  <th>Nomor Surat Terakhir</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($siswa as $s)
                  @php
                    $ob = $obligations[$s->id];
                    $cert = $latestCerts->get($s->id);
                  @endphp
                  @if ($filter['clearance_status'] === 'bebas' && !$ob['is_clear']) @continue @endif
                  @if ($filter['clearance_status'] === 'belum_bebas' && $ob['is_clear']) @continue @endif
                  <tr>
                    <td>
                      @if($s->nis)<div class="fw-semibold">{{ $s->nis }}</div>@endif
                      <div class="text-muted fs-xs">{{ $s->nisn }}</div>
                    </td>
                    <td class="fw-semibold">{{ $s->nama }}</td>
                    <td>{{ $s->kelas }}</td>
                    <td>
                      @if ($ob['is_clear'])
                        <span class="badge bg-success"><i class="fa fa-check-circle me-1"></i> Bebas</span>
                      @else
                        <span class="badge bg-danger"><i class="fa fa-times-circle me-1"></i> Belum Bebas</span>
                      @endif
                    </td>
                    <td>
                      @if ($ob['is_clear'])
                        <span class="text-success fs-xs">Tidak ada pinjaman bacaan, paket, maupun denda.</span>
                      @else
                        <ul class="list-unstyled mb-0 fs-xs">
                          @if (!empty($ob['reading_loans']))
                            <li class="text-danger mb-1">
                              <i class="fa fa-book me-1"></i> Bacaan aktif ({{ count($ob['reading_loans']) }} item) —
                              <a href="{{ $sirkulasiUrl }}?q={{ urlencode($s->nisn) }}" class="fw-semibold">Lihat Sirkulasi</a>
                            </li>
                          @endif
                          @if (!empty($ob['textbook_loans']))
                            <li class="text-danger mb-1">
                              <i class="fa fa-book-reader me-1"></i> Paket belum kembali ({{ count($ob['textbook_loans']) }} item) —
                              <a href="{{ $sirkulasiUrl }}?q={{ urlencode($s->nisn) }}" class="fw-semibold">Lihat Pinjaman</a>
                            </li>
                          @endif
                          @if ($ob['unpaid_fines_count'] > 0)
                            <li class="text-danger">
                              <i class="fa fa-coins me-1"></i> Denda Rp {{ number_format($ob['unpaid_fines_total'], 0, ',', '.') }} —
                              <a href="{{ $dendaUrl }}?denda_status=unpaid" class="fw-semibold">Proses Denda</a>
                            </li>
                          @endif
                        </ul>
                      @endif
                    </td>
                    <td>
                      @if ($cert)
                        <span class="font-monospace fs-xs">{{ $cert->certificate_number }}</span>
                        <div class="text-muted fs-xs">{{ $cert->issued_at->format('d M Y') }}</div>
                      @else
                        <span class="text-muted fs-xs">Belum diterbitkan</span>
                      @endif
                    </td>
                    <td class="text-end">
                      @if (!$ob['is_clear'] && $blockUnsettled)
                        <button type="button" class="btn btn-sm btn-alt-secondary" disabled title="Selesaikan kewajiban terlebih dahulu">
                          <i class="fa fa-ban me-1"></i> Diblokir
                        </button>
                      @else
                        <a href="{{ route($routePrefix . '.bebas_perpus.cetak', $s->id) }}" class="btn btn-sm btn-success">
                          <i class="fa fa-print me-1"></i> Cetak Surat PDF
                        </a>
                      @endif
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="7" class="text-center text-muted py-5">Tidak ada data siswa sesuai filter.</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <div class="p-3 border-top">{{ $siswa->links() }}</div>
        </div>
      @else
        {{-- TAB RIWAYAT PENERBITAN --}}
        <div class="bp-card overflow-hidden">
          <div class="table-responsive">
            <table class="table table-hover table-vcenter fs-sm mb-0">
              <thead class="bg-body-light">
                <tr>
                  <th>Nomor Surat</th>
                  <th>Tanggal Terbit</th>
                  <th>Nama Siswa</th>
                  <th>Kelas</th>
                  <th>Tahun Ajaran</th>
                  <th>Status</th>
                  <th>Petugas Penerbit</th>
                  <th class="text-end">Cetak Ulang</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($history as $cert)
                  <tr>
                    <td class="font-monospace fw-semibold">{{ $cert->certificate_number }}</td>
                    <td>{{ $cert->issued_at->format('d M Y H:i') }}</td>
                    <td>{{ optional($cert->siswa)->nama ?? '-' }} <span class="text-muted fs-xs">({{ optional($cert->siswa)->nisn }})</span></td>
                    <td>{{ optional($cert->siswa)->kelas ?? '-' }}</td>
                    <td>{{ optional($cert->academicYear)->name ?? '-' }}</td>
                    <td>
                      @if ($cert->status === 'valid')
                        <span class="badge bg-success">Sah / Bebas</span>
                      @else
                        <span class="badge bg-warning">Draf Bersyarat</span>
                      @endif
                    </td>
                    <td>{{ optional($cert->issuer)->name ?? 'Sistem' }}</td>
                    <td class="text-end">
                      @if ($cert->siswa)
                        <a href="{{ route($routePrefix . '.bebas_perpus.cetak', $cert->siswa_id) }}" class="btn btn-sm btn-alt-primary">
                          <i class="fa fa-file-pdf me-1"></i> PDF
                        </a>
                      @endif
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="8" class="text-center text-muted py-5">Belum ada riwayat penerbitan Surat Bebas Pustaka.</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <div class="p-3 border-top">{{ $history->links() }}</div>
        </div>
      @endif

    </div>
  </main>
  @include('layouts.footer')
</div>
@endsection
