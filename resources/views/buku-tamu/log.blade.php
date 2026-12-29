{{-- resources/views/buku-tamu/log.blade.php --}}
@extends('layouts.app')

@section('content')
@php
  $isPetugas = auth()->user()->role_id == 2;
  $sirkulasiUrl = $isPetugas ? route($prefix . '.peminjaman') : route($prefix . '.sirkulasi');
  $dendaUrl     = $isPetugas ? route($prefix . '.denda.index') : route($prefix . '.denda');
@endphp
<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
 @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    <div class="content">
      <div class="bt">
        @include('buku-tamu.header', ['active' => 'log'])
      </div>

      {{-- ===== Filter ===== --}}
      <div class="block block-rounded">
        <div class="block-content block-content-full">
          <form method="GET" action="{{ url()->current() }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
              <label class="form-label fs-sm" for="q">Cari</label>
              <input type="text" class="form-control" id="q" name="q" value="{{ $f['q'] }}" placeholder="Nama siswa, NIS, kelas...">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-sm" for="tanggal">Tanggal</label>
              <input type="date" class="form-control" id="tanggal" name="tanggal" value="{{ $f['tanggal'] }}">
            </div>
            <div class="col-6 col-md-3">
              <label class="form-label fs-sm" for="jenjang">Jenjang</label>
              <select class="form-select" id="jenjang" name="jenjang">
                <option value="">Semua Jenjang Kelas</option>
                @foreach ($jenjang as $kode => $label)
                  <option value="{{ $kode }}" @selected($f['jenjang'] === $kode)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
              <button type="submit" class="btn btn-primary w-100"><i class="fa fa-filter me-1"></i> Terapkan</button>
              <a href="{{ url()->current() }}" class="btn btn-alt-secondary" title="Reset" aria-label="Reset"><i class="fa fa-rotate-left"></i></a>
            </div>
          </form>
        </div>
      </div>

      <div class="block block-rounded">
        <div class="block-header block-header-default">
          <h3 class="block-title">Log Kunjungan</h3>
          <div class="d-flex flex-wrap gap-2">
            <form id="bulkHapusTamuForm" action="{{ route($prefix . '.buku-tamu.bulk_destroy') }}" method="POST" class="m-0">
              @csrf
              <button type="button" id="bulkHapusTamuBtn" class="btn btn-sm btn-alt-danger" disabled>
                <i class="fa fa-fw fa-trash me-1"></i>Hapus Terpilih
              </button>
            </form>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modal-kunjungan">
              <i class="fa fa-fw fa-plus me-1"></i>Tambah Manual
            </button>
          </div>
        </div>

        <div class="block-content">
          {{-- Tabel --}}
          <div class="table-responsive">
            <table class="table table-borderless table-striped table-vcenter fs-sm">
              <thead>
                <tr>
                  <th style="width:40px;"><input type="checkbox" id="selectAllTamu"></th>
                  <th>Waktu Hadir</th>
                  <th>Nama Siswa</th>
                  <th>Kelas</th>
                  <th>Keperluan</th>
                  <th>Check-in</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($rows as $r)
                  @php
                    $warna = match ($r->metode) {
                        \App\Models\BukuTamu::METODE_KAMERA => 'bg-info-light text-info',
                        \App\Models\BukuTamu::METODE_MANUAL => 'bg-warning-light text-warning',
                        default => 'bg-success-light text-success',
                    };
                    $data = [
                        'id' => $r->id,
                        'nisn' => $r->siswa->nisn ?? '',
                        'tanggal' => $r->tanggal->format('Y-m-d'),
                        'jam_masuk' => substr($r->jam_masuk, 0, 5),
                        'jam_keluar' => $r->jam_keluar ? substr($r->jam_keluar, 0, 5) : '',
                        'keperluan' => $r->keperluan,
                    ];
                  @endphp
                  <tr>
                    <td><input type="checkbox" class="chk-tamu" value="{{ $r->id }}"></td>
                    <td class="text-nowrap">
                      <div class="fw-semibold">
                        {{ $data['jam_masuk'] }}
                        @if ($r->jam_keluar)
                          – {{ $data['jam_keluar'] }}
                        @else
                          <span class="badge bg-warning ms-1">Di dalam</span>
                        @endif
                      </div>
                      <div class="fs-xs text-muted">
                        {{ $r->tanggal->format('d/m/Y') }}@if ($r->jam_keluar), {{ $r->durasi }}@endif
                      </div>
                    </td>
                    <td>
                      <div class="fw-semibold">{{ $r->siswa->nama ?? '(siswa dihapus)' }}</div>
                      <div class="fs-xs text-muted">{{ $r->siswa->nisn ?? '-' }}</div>
                    </td>
                    <td><span class="badge bg-info">{{ $r->siswa->kelas ?? '-' }}</span></td>
                    <td>{{ $r->keperluan }}</td>
                    <td><span class="badge {{ $warna }}">{{ $r->metode }}</span></td>
                    <td class="text-end text-nowrap">
                      @unless ($r->jam_keluar)
                        <form method="POST" action="{{ route($prefix . '.buku-tamu.keluar', $r) }}" class="d-inline">
                          @csrf @method('PATCH')
                          <button type="submit" class="btn btn-sm btn-alt-info" title="Catat keluar">
                            <i class="fa fa-fw fa-sign-out-alt me-1"></i>Keluar
                          </button>
                        </form>
                      @endunless
                      <button type="button" class="btn btn-sm btn-alt-warning" title="Edit" aria-label="Edit"
                              data-bs-toggle="modal" data-bs-target="#modal-kunjungan" data-row="{{ json_encode($data) }}">
                        <i class="fa fa-fw fa-pencil-alt"></i>
                      </button>
                      <form method="POST" action="{{ route($prefix . '.buku-tamu.destroy', $r) }}" class="d-inline" onsubmit="return confirm('Hapus data kunjungan ini?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-alt-danger" title="Hapus" aria-label="Hapus">
                          <i class="fa fa-fw fa-trash"></i>
                        </button>
                      </form>
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="7" class="text-center text-muted py-5">
                      <i class="fa fa-2x fa-users d-block mb-2"></i>
                      Belum ada kunjungan pada tanggal/kriteria ini
                    </td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>

          <div class="mb-3">{{ $rows->withQueryString()->links() }}</div>
        </div>
      </div>
    </div>
  </main>
  @include('layouts.footer')
</div>

{{-- Modal tambah / edit --}}
<div class="modal fade" id="modal-kunjungan" tabindex="-1" aria-labelledby="m-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form id="mform" method="POST" class="modal-content">
      @csrf
      <input type="hidden" name="_method" id="m-method" value="POST">
      <div class="modal-header">
        <h5 class="modal-title" id="m-title">Tambah Kunjungan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="m-nisn">NIS</label>
            <input type="text" class="form-control" name="nisn" id="m-nisn" required>
          </div>
          <div class="col-12">
            <label class="form-label" for="m-tanggal">Tanggal</label>
            <input type="date" class="form-control" name="tanggal" id="m-tanggal" required>
          </div>
          <div class="col-6">
            <label class="form-label" for="m-masuk">Jam Masuk</label>
            <input type="time" class="form-control" name="jam_masuk" id="m-masuk" required>
          </div>
          <div class="col-6">
            <label class="form-label" for="m-keluar">Jam Keluar</label>
            <input type="time" class="form-control" name="jam_keluar" id="m-keluar">
          </div>
          <div class="col-12">
            <label class="form-label" for="m-keperluan">Keperluan</label>
            <select class="form-select" name="keperluan" id="m-keperluan" required>
              @foreach ($keperluan as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('modal-kunjungan').addEventListener('show.bs.modal', function (e) {
  const row = e.relatedTarget?.dataset.row ? JSON.parse(e.relatedTarget.dataset.row) : null;
  const el = id => document.getElementById(id);
  const now = new Date();
  const pad = n => String(n).padStart(2, '0');
  // pakai waktu lokal, bukan UTC
  const today = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

  el('m-title').textContent = row ? 'Edit Kunjungan' : 'Tambah Kunjungan';
  el('mform').action = row ? @json(url($prefix . '/buku-tamu')) + '/' + row.id : @json(route($prefix . '.buku-tamu.store'));
  el('m-method').value = row ? 'PUT' : 'POST';
  el('m-nisn').value = row ? row.nisn : '';
  el('m-tanggal').value = row ? row.tanggal : today;
  el('m-masuk').value = row ? row.jam_masuk : `${pad(now.getHours())}:${pad(now.getMinutes())}`;
  el('m-keluar').value = row ? row.jam_keluar : '';
  el('m-keperluan').value = row ? row.keperluan : @json($keperluan[0]);
});

(function () {
  const selectAll = document.getElementById('selectAllTamu');
  const btn = document.getElementById('bulkHapusTamuBtn');
  const form = document.getElementById('bulkHapusTamuForm');
  if (!btn || !form) return;

  const getChecked = () => Array.from(document.querySelectorAll('.chk-tamu:checked')).map(c => c.value);
  const syncBtn = () => { btn.disabled = getChecked().length === 0; };

  selectAll?.addEventListener('change', () => {
    document.querySelectorAll('.chk-tamu').forEach(c => c.checked = selectAll.checked);
    syncBtn();
  });
  document.querySelectorAll('.chk-tamu').forEach(c => c.addEventListener('change', syncBtn));

  btn.addEventListener('click', () => {
    const ids = getChecked();
    if (ids.length === 0) return;
    const doSubmit = () => {
      form.querySelectorAll('input[name="selected[]"]').forEach(el => el.remove());
      ids.forEach(id => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = 'selected[]'; i.value = id;
        form.appendChild(i);
      });
      form.submit();
    };
    if (window.Swal) {
      Swal.fire({
        title: 'Hapus Massal Kunjungan?',
        text: `Anda akan menghapus ${ids.length} data kunjungan terpilih. Lanjutkan?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#B22222',
        cancelButtonColor: '#A9A9A9',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal'
      }).then((r) => { if (r.isConfirmed) doSubmit(); });
    } else if (confirm(`Hapus ${ids.length} data kunjungan terpilih?`)) {
      doSubmit();
    }
  });
})();
</script>
@endsection