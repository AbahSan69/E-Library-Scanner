@extends('layouts.app')
@section('content')
<style>
  .block-link-shadow { transition: transform .2s ease, box-shadow .2s ease; }
  .block-link-shadow:hover { transform: translateY(-3px); }
</style>

<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    <div class="content">

      {{-- ===== Filter ===== --}}
      <div class="block block-rounded">
        <div class="block-content block-content-full">
          <form method="GET" action="{{ url()->current() }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
              <label class="form-label fs-sm" for="dari">Dari</label>
              <input type="date" class="form-control" id="dari" name="dari" value="{{ $dari }}">
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label fs-sm" for="sampai">Sampai</label>
              <input type="date" class="form-control" id="sampai" name="sampai" value="{{ $sampai }}">
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label fs-sm" for="kelas">Kelas</label>
              <select class="form-select" id="kelas" name="kelas">
                <option value="">Semua Kelas</option>
                @foreach($daftar_kelas as $k)
                  <option value="{{ $k }}" @selected($kelas === $k)>{{ $k }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
              <button type="submit" class="btn btn-primary w-100"><i class="fa fa-filter me-1"></i> Terapkan</button>
              <a href="{{ url()->current() }}" class="btn btn-alt-secondary" title="Reset"><i class="fa fa-rotate-left"></i></a>
            </div>
          </form>
        </div>
      </div>

      {{-- ===== Pintasan ===== --}}
      <div class="row items-push">
        <div class="col-6 col-lg-3">
          <a class="btn btn-alt-primary w-100 py-3" href="{{ route($prefix . '.peminjaman') }}">
            <i class="fa fa-book-reader d-block fs-3 mb-1"></i> Peminjaman
          </a>
        </div>
        <div class="col-6 col-lg-3">
          <a class="btn btn-alt-success w-100 py-3" href="{{ route($prefix . '.buku') }}">
            <i class="fa fa-book d-block fs-3 mb-1"></i> Data Buku
          </a>
        </div>
        <div class="col-6 col-lg-3">
          <a class="btn btn-alt-info w-100 py-3" href="{{ route($prefix . '.siswa') }}">
            <i class="fa fa-users d-block fs-3 mb-1"></i> Data Siswa
          </a>
        </div>
        <div class="col-6 col-lg-3">
          <a class="btn btn-alt-warning w-100 py-3" href="{{ url()->current() }}">
            <i class="fa fa-sync d-block fs-3 mb-1"></i> Muat Ulang
          </a>
        </div>
      </div>

      {{-- ===== Ringkasan ===== --}}
      @php
        $cards = [
          ['Peminjaman Hari Ini', $total_hari_ini,   route($prefix . '.peminjaman')],
          ['Peminjaman Periode',  $total_periode,    route($prefix . '.peminjaman')],
          ['Rata-rata / Hari',    $rata_per_hari,    null],
          ['Total Peminjaman',    $total_peminjaman, route($prefix . '.peminjaman')],
          ['Total Buku',          $total_buku,       route($prefix . '.buku')],
          ['Total Siswa',         $total_siswa,      route($prefix . '.siswa')],
        ];
      @endphp
      <div class="row">
        @foreach($cards as [$label, $nilai, $link])
          <div class="col-6 col-lg-4 col-xl-2">
            <a class="block block-rounded block-link-shadow text-center" href="{{ $link ?? 'javascript:void(0)' }}">
              <div class="block-content block-content-full">
                <div class="fs-2 fw-semibold {{ $nilai == 0 ? 'text-secondary' : 'text-success' }}">{{ $nilai }}</div>
              </div>
              <div class="block-content py-2 bg-body-light">
                <p class="fw-medium fs-sm text-muted mb-0">{{ $label }}</p>
              </div>
            </a>
          </div>
        @endforeach
      </div>

      {{-- ===== Grafik ===== --}}
      <div class="row items-push">
        <div class="col-xl-8">
          <div class="block block-rounded h-100 mb-0">
            <div class="block-header block-header-default">
              <h3 class="block-title">Tren Peminjaman</h3>
            </div>
            <div class="block-content block-content-full">
              <div id="chartPeminjaman"></div>
            </div>
          </div>
        </div>
        <div class="col-xl-4">
          <div class="block block-rounded h-100 mb-0">
            <div class="block-header block-header-default">
              <h3 class="block-title">Peminjaman per Kelas</h3>
            </div>
            <div class="block-content block-content-full">
              @if(count($kelas_data) && array_sum($kelas_data->toArray()) > 0)
                <div id="chartKelas"></div>
              @else
                <p class="text-muted text-center my-5">Belum ada data pada periode ini.</p>
              @endif
            </div>
          </div>
        </div>
      </div>

      {{-- ===== Top 10 ===== --}}
      <div class="row items-push">
        <div class="col-xl-6">
          <div class="block block-rounded h-100 mb-0">
            <div class="block-header block-header-default">
              <h3 class="block-title">Top Buku</h3>
            </div>
            <div class="block-content">
              <table class="table table-borderless table-striped table-vcenter fs-sm">
                <tbody>
                  @forelse($top_buku as $i => $b)
                    <tr>
                      <td class="text-center" style="width: 60px;"><span class="fw-semibold">#{{ $i + 1 }}</span></td>
                      <td>{{ $b->judul }}</td>
                      <td class="text-end text-nowrap"><span class="fw-bold">{{ $b->peminjaman_count }}</span> kali</td>
                    </tr>
                  @empty
                    <tr><td class="text-center text-muted py-4">Tidak ada data.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="col-xl-6">
          <div class="block block-rounded h-100 mb-0">
            <div class="block-header block-header-default">
              <h3 class="block-title">Top Siswa</h3>
            </div>
            <div class="block-content">
              <table class="table table-borderless table-striped table-vcenter fs-sm">
                <tbody>
                  @forelse($top_siswa as $i => $s)
                    <tr>
                      <td class="text-center" style="width: 60px;"><span class="fw-semibold">#{{ $i + 1 }}</span></td>
                      <td>{{ $s->nisn }} - {{ $s->nama }}</td>
                      <td><span class="badge bg-info">{{ $s->kelas }}</span></td>
                      <td class="text-end text-nowrap fw-medium">{{ $s->peminjaman_count }} kali</td>
                    </tr>
                  @empty
                    <tr><td class="text-center text-muted py-4">Tidak ada data.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

    </div>
  </main>
  @include('layouts.footer')
</div>

<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.54.1/dist/apexcharts.min.js"></script>
<script>
  const fontFamily = "'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif";
  const palette = ['#6366f1', '#06b6d4', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];

  // ===== Peminjaman per Hari (bar) =====
new ApexCharts(document.querySelector('#chartPeminjaman'), {
  chart: {
    type: 'bar',
    height: 320,
    fontFamily,
    toolbar: { show: true, tools: { download: true, zoom: true, zoomin: true, zoomout: true, pan: true, reset: true } },
    animations: { enabled: true, easing: 'easeinout', speed: 700 }
  },
  series: [{ name: 'Peminjaman', data: @json($chart_data) }],
  xaxis: {
    categories: @json($chart_labels),
    tickAmount: 8,
    axisBorder: { show: false },
    axisTicks: { show: false }
  },
  yaxis: { min: 0, forceNiceScale: true, labels: { formatter: v => Math.round(v) } },
  plotOptions: { bar: { borderRadius: 6, borderRadiusApplication: 'end', columnWidth: '55%' } },
  colors: ['#6366f1'],
  fill: {
    type: 'gradient',
    gradient: { shade: 'light', type: 'vertical', shadeIntensity: 0.4, opacityFrom: 1, opacityTo: 0.65 }
  },
  dataLabels: { enabled: false },
  grid: { borderColor: 'rgba(148,163,184,.2)', strokeDashArray: 4 },
  tooltip: { theme: 'dark', y: { formatter: v => v + ' peminjaman' } }
}).render();

  // ===== Per Kelas (donut + total di tengah) =====
  const elKelas = document.querySelector('#chartKelas');
  if (elKelas) {
    new ApexCharts(elKelas, {
      chart: { type: 'donut', height: 320, fontFamily, animations: { speed: 700 } },
      series: @json($kelas_data),
      labels: @json($kelas_labels),
      colors: palette,
      stroke: { width: 3, colors: ['#fff'] },
      dataLabels: { enabled: false },
      legend: { position: 'bottom', markers: { width: 10, height: 10, radius: 10 }, itemMargin: { horizontal: 8 } },
      plotOptions: {
        pie: {
          donut: {
            size: '72%',
            labels: {
              show: true,
              name: { fontSize: '13px', color: '#94a3b8' },
              value: { fontSize: '28px', fontWeight: 700, color: '#334155' },
              total: { show: true, label: 'Total', color: '#94a3b8' }
            }
          }
        }
      },
      tooltip: { theme: 'dark', y: { formatter: v => v + ' peminjaman' } }
    }).render();
  }
</script>
@endsection