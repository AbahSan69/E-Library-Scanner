@extends('layouts.app')

@section('content')
<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    <div class="content">

      <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-sm-center gap-2 mb-3">
        <div>
          <h3 class="h4 fw-bold mb-1">Sirkulasi Buku Paket</h3>
          <p class="text-muted fs-sm mb-0">
            Peminjaman 1 Tahun Ajaran ({{ $activeYear ? $activeYear->name : 'Default' }}, tanpa denda keterlambatan) &amp; pengembalian massal per siswa.
          </p>
        </div>
      </div>

      <div class="bg-white border rounded-4 shadow-sm p-2 mb-3">
        <ul class="nav nav-pills nav-pills-scroll gap-1">
          <li class="nav-item">
            <a class="nav-link {{ $tab === 'pinjam' ? 'active' : '' }}" href="{{ route($prefix . '.sirkulasi_paket.index', ['tab' => 'pinjam']) }}">
              <i class="fa fa-plus-circle me-1"></i> Peminjaman Paket
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link {{ $tab === 'kembali' ? 'active' : '' }}" href="{{ route($prefix . '.sirkulasi_paket.index', ['tab' => 'kembali']) }}">
              <i class="fa fa-undo me-1"></i> Pengembalian Paket
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link {{ $tab === 'daftar' ? 'active' : '' }}" href="{{ route($prefix . '.sirkulasi_paket.index', ['tab' => 'daftar']) }}">
              <i class="fa fa-list me-1"></i> Riwayat &amp; Daftar Pinjaman
            </a>
          </li>
        </ul>
      </div>

      {{-- TAB 1: PEMINJAMAN PAKET --}}
      @if ($tab === 'pinjam')
      <div class="block block-rounded">
        <div class="block-header block-header-default">
          <h3 class="block-title">Form Peminjaman Buku Paket (Bebas Denda &amp; Terpisah dari Kuota Bacaan)</h3>
        </div>
        <div class="block-content block-content-full">
          <form action="{{ route($prefix . '.sirkulasi_paket.pinjam') }}" method="POST" id="formPaketPinjam">
            @csrf
            <div class="row g-3">
              <div class="col-12 col-md-6">
                <label class="form-label">Cari Siswa (Nama / NISN) <span class="text-danger">*</span></label>
                <input type="text" id="cariSiswaPinjam" class="form-control" placeholder="Ketik nama atau NISN siswa...">
                <ul id="hasilSiswaPinjam" class="list-group mt-1"></ul>
                <input type="hidden" name="siswa_id" id="pinjam_siswa_id" value="{{ old('siswa_id') }}" required>
                <div id="infoSiswaPinjam" class="alert alert-info mt-2 py-2 fs-sm d-none"></div>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label">Jatuh Tempo (Akhir Tahun Ajaran) <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_kembali" class="form-control" value="{{ old('tanggal_kembali', $defaultDueDate) }}" required>
                <div class="form-text">Otomatis terisi dari Tahun Ajaran aktif. Tidak dikenakan denda keterlambatan.</div>
              </div>

              <div class="col-12">
                <label class="form-label">Scan Barcode / Pilih Buku Paket <span class="text-danger">*</span></label>
                <div class="row g-2">
                  <div class="col-12 col-md-5">
                    <input type="text" id="inputBarcodePaket" class="form-control font-monospace" placeholder="Scan barcode buku paket lalu Enter...">
                  </div>
                  <div class="col-12 col-md-5">
                    <select id="selectBukuPaket" class="form-select">
                      <option value="">-- Atau pilih judul buku paket --</option>
                      @foreach ($paketBooks as $pb)
                        <option value="{{ $pb->no_barcode }}" data-judul="{{ $pb->judul }}" data-stok="{{ $pb->stok }}">
                          {{ $pb->judul }} {{ $pb->kelas_sasaran ? '(' . $pb->kelas_sasaran . ')' : '' }} — Stok: {{ $pb->stok }}
                        </option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-12 col-md-2 d-grid">
                    <button type="button" id="btnTambahPaket" class="btn btn-alt-primary">
                      <i class="fa fa-plus me-1"></i> Tambah
                    </button>
                  </div>
                </div>
              </div>

              <div class="col-12">
                <div class="table-responsive">
                  <table class="table table-bordered table-vcenter fs-sm mb-0">
                    <thead>
                      <tr>
                        <th>Kode / Barcode</th>
                        <th>Judul Buku Paket</th>
                        <th style="width: 90px;" class="text-center">Qty</th>
                        <th style="width: 70px;" class="text-center">Hapus</th>
                      </tr>
                    </thead>
                    <tbody id="tbodyPaketPinjam">
                      <tr id="emptyPaketRow">
                        <td colspan="4" class="text-center text-muted py-3">Belum ada buku paket yang ditambahkan.</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <input type="hidden" name="barcodes" id="barcodesPaketJson" value="[]">
              </div>

              <div class="col-12">
                <button type="submit" class="btn btn-primary btn-touch-sm">
                  <i class="fa fa-save me-1"></i> Simpan Peminjaman Paket
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>
      @endif

      {{-- TAB 2: PENGEMBALIAN PAKET --}}
      @if ($tab === 'kembali')
      <div class="block block-rounded">
        <div class="block-header block-header-default">
          <h3 class="block-title">Pengembalian Buku Paket (Ceklis Massal)</h3>
        </div>
        <div class="block-content block-content-full">
          <div class="mb-3">
            <label class="form-label">Cari Nama / NISN Siswa</label>
            <input type="text" id="cariSiswaKembali" class="form-control" placeholder="Ketik nama atau NISN siswa untuk melihat buku paket yang dipinjam...">
            <ul id="hasilSiswaKembali" class="list-group mt-1"></ul>
          </div>

          <form action="{{ route($prefix . '.sirkulasi_paket.kembali') }}" method="POST" id="formPaketKembali" class="d-none">
            @csrf
            <input type="hidden" name="siswa_id" id="kembali_siswa_id">
            <div id="infoSiswaKembali" class="alert alert-primary py-2 fs-sm mb-3"></div>

            <div class="table-responsive mb-3">
              <table class="table table-bordered table-striped table-vcenter fs-sm mb-0">
                <thead>
                  <tr>
                    <th class="text-center" style="width: 50px;">
                      <input type="checkbox" id="checkAllPaket">
                    </th>
                    <th>Barcode Eksemplar</th>
                    <th>Judul Buku Paket</th>
                    <th>Tgl Pinjam</th>
                    <th>Jatuh Tempo</th>
                    <th>Kondisi Kembali</th>
                  </tr>
                </thead>
                <tbody id="tbodyPaketKembali"></tbody>
              </table>
            </div>

            <button type="submit" class="btn btn-success btn-touch-sm">
              <i class="fa fa-check me-1"></i> Dikembalikan
            </button>
          </form>
        </div>
      </div>
      @endif

      {{-- TAB 3: DAFTAR PINJAMAN PAKET --}}
      @if ($tab === 'daftar')
      <div class="block block-rounded">
        <div class="block-header block-header-default">
          <h3 class="block-title">Daftar Sirkulasi Buku Paket</h3>
        </div>
        <div class="block-content block-content-full">
          @php
            $hariIni = now()->toDateString();
            $isHariIni = request('dari') === $hariIni && request('sampai') === $hariIni;
          @endphp
          <form method="GET" action="{{ route($prefix . '.sirkulasi_paket.index') }}" class="row g-2 mb-3 align-items-end">
            <input type="hidden" name="tab" value="daftar">
            <div class="col-12 col-md-3">
              <label class="form-label fs-xs mb-1">Cari</label>
              <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Nama/NISN siswa atau judul buku...">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-xs mb-1">Status</label>
              <select name="status" class="form-select form-select-sm">
                <option value="">Semua Status</option>
                <option value="dipinjam" {{ request('status') === 'dipinjam' ? 'selected' : '' }}>Dipinjam</option>
                <option value="kembali" {{ request('status') === 'kembali' ? 'selected' : '' }}>Kembali</option>
              </select>
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-xs mb-1">Dari Tanggal</label>
              <input type="date" name="dari" value="{{ request('dari') }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-xs mb-1">Sampai Tanggal</label>
              <input type="date" name="sampai" value="{{ request('sampai') }}" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-3 d-flex flex-wrap gap-1">
              <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-search me-1"></i> Filter</button>
              <a href="{{ route($prefix . '.sirkulasi_paket.index', array_merge(request()->only('q', 'status'), ['tab' => 'daftar', 'dari' => $hariIni, 'sampai' => $hariIni])) }}"
                 class="btn btn-sm {{ $isHariIni ? 'btn-info' : 'btn-alt-info' }}">
                <i class="fa fa-calendar-day me-1"></i> Hari Ini
              </a>
              @if(request()->filled('q') || request()->filled('status') || request()->filled('dari') || request()->filled('sampai'))
                <a href="{{ route($prefix . '.sirkulasi_paket.index', ['tab' => 'daftar']) }}" class="btn btn-sm btn-alt-secondary" title="Reset Filter">
                  <i class="fa fa-times"></i>
                </a>
              @endif
              <a href="{{ route($prefix . '.sirkulasi_paket.export', request()->only('q', 'status', 'dari', 'sampai')) }}" class="btn btn-sm btn-success">
                <i class="fa fa-file-excel me-1"></i> Export Excel
              </a>
            </div>
          </form>

          <div class="table-responsive">
            <table class="table table-bordered table-striped table-vcenter fs-sm mb-0">
              <thead>
                <tr>
                  <th>Siswa</th>
                  <th>Buku Paket</th>
                  <th>Barcode Eksemplar</th>
                  <th>Tgl Pinjam</th>
                  <th>Jatuh Tempo</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($loans as $l)
                  <tr>
                    <td>
                      <div class="fw-semibold">{{ optional($l->siswa)->nama ?: '-' }}</div>
                      <div class="fs-xs text-muted">{{ optional($l->siswa)->kelas }} &middot; {{ optional($l->siswa)->nisn }}</div>
                    </td>
                    <td>{{ optional($l->buku)->judul ?: '-' }}</td>
                    <td class="font-monospace">{{ optional($l->bookCopy)->barcode ?: '-' }}</td>
                    <td class="text-nowrap">{{ optional($l->borrowed_at)->format('d/m/Y') }}</td>
                    <td class="text-nowrap">{{ optional($l->due_date)->format('d/m/Y') }}</td>
                    <td>
                      @if ($l->status === 'kembali')
                        <span class="badge bg-success">Kembali ({{ optional($l->returned_at)->format('d/m/Y') }})</span>
                      @else
                        <span class="badge bg-warning text-dark">{{ ucfirst($l->status) }}</span>
                      @endif
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="6" class="text-center text-muted py-4">Belum ada data sirkulasi buku paket.</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <div class="mt-3">{{ $loans->links() }}</div>
        </div>
      </div>
      @endif

    </div>
  </main>
  @include('layouts.footer')
</div>

@push('scripts')
<script>
(() => {
  const searchSiswaUrl = @json(route($prefix . '.siswa.search'));
  const pinjamanSiswaBase = @json(url($prefix . '/sirkulasi-paket/siswa'));
  const getBukuBase = @json(url($prefix . '/get-buku'));

  function bindSiswaAutocomplete(inputId, listId, onSelect) {
    const input = document.getElementById(inputId);
    const list = document.getElementById(listId);
    if (!input || !list) return;

    let t = null;
    input.addEventListener('input', () => {
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 2) { list.innerHTML = ''; return; }
      t = setTimeout(async () => {
        const res = await fetch(`${searchSiswaUrl}?q=${encodeURIComponent(q)}`);
        const data = await res.json();
        list.innerHTML = '';
        data.forEach(s => {
          const li = document.createElement('li');
          li.className = 'list-group-item list-group-item-action cursor-pointer';
          li.textContent = `${s.nama} (${s.nisn} - ${s.kelas})`;
          li.onclick = () => { list.innerHTML = ''; input.value = s.nama; onSelect(s); };
          list.appendChild(li);
        });
      }, 250);
    });
  }

  // Tab Pinjam
  const items = [];
  function renderPinjamTable() {
    const tbody = document.getElementById('tbodyPaketPinjam');
    const jsonEl = document.getElementById('barcodesPaketJson');
    if (!tbody || !jsonEl) return;
    jsonEl.value = JSON.stringify(items);
    if (items.length === 0) {
      tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Belum ada buku paket yang ditambahkan.</td></tr>';
      return;
    }
    tbody.innerHTML = items.map((it, idx) => `
      <tr>
        <td class="font-monospace">${it.kode}</td>
        <td>${it.judul}</td>
        <td class="text-center">${it.qty}</td>
        <td class="text-center">
          <button type="button" class="btn btn-sm btn-alt-danger" onclick="window._hapusItemPaket(${idx})"><i class="fa fa-times"></i></button>
        </td>
      </tr>
    `).join('');
  }
  window._hapusItemPaket = (idx) => { items.splice(idx, 1); renderPinjamTable(); };

  function addItem(kode, judul) {
    if (!kode) return;
    if (items.some(i => i.kode === kode)) {
      Swal.fire('Info', 'Buku paket ini sudah ada di daftar.', 'info');
      return;
    }
    items.push({ kode, judul, qty: 1 });
    renderPinjamTable();
  }

  bindSiswaAutocomplete('cariSiswaPinjam', 'hasilSiswaPinjam', (s) => {
    document.getElementById('pinjam_siswa_id').value = s.id;
    const info = document.getElementById('infoSiswaPinjam');
    info.classList.remove('d-none');
    info.textContent = `Siswa terpilih: ${s.nama} (${s.kelas} • NISN: ${s.nisn})`;
  });

  document.getElementById('btnTambahPaket')?.addEventListener('click', () => {
    const sel = document.getElementById('selectBukuPaket');
    const opt = sel?.selectedOptions?.[0];
    if (opt && opt.value) {
      addItem(opt.value, opt.dataset.judul || opt.textContent);
      sel.value = '';
    }
  });

  document.getElementById('inputBarcodePaket')?.addEventListener('keydown', async (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const kode = e.target.value.trim();
    if (!kode) return;
    const res = await fetch(`${getBukuBase}/${encodeURIComponent(kode)}`);
    if (!res.ok) {
      Swal.fire('Tidak ditemukan', `Barcode ${kode} tidak ditemukan.`, 'error');
      return;
    }
    const b = await res.json();
    addItem(kode, b.judul || kode);
    e.target.value = '';
  });

  // Tab Kembali
  bindSiswaAutocomplete('cariSiswaKembali', 'hasilSiswaKembali', async (s) => {
    const res = await fetch(`${pinjamanSiswaBase}/${s.id}`);
    const data = await res.json();
    const form = document.getElementById('formPaketKembali');
    const tbody = document.getElementById('tbodyPaketKembali');
    const info = document.getElementById('infoSiswaKembali');
    document.getElementById('kembali_siswa_id').value = s.id;
    form.classList.remove('d-none');
    info.textContent = `Siswa: ${data.siswa.nama} (${data.siswa.kelas} • NISN: ${data.siswa.nisn}) — ${data.loans.length} buku paket aktif`;

    if (data.loans.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Tidak ada buku paket yang sedang dipinjam siswa ini.</td></tr>';
      return;
    }

    tbody.innerHTML = data.loans.map(l => `
      <tr>
        <td class="text-center"><input type="checkbox" name="loan_ids[]" value="${l.id}" class="chk-paket"></td>
        <td class="font-monospace">${l.copy_barcode || '-'}</td>
        <td>${l.judul}</td>
        <td>${l.borrowed_at || '-'}</td>
        <td>${l.due_date || '-'}</td>
        <td>
          <select name="conditions[${l.id}]" class="form-select form-select-sm mb-1">
            <option value="baik">Baik</option>
            <option value="rusak_ringan">Rusak Ringan (Perbaikan)</option>
            <option value="rusak_berat">Rusak Berat (Keluar Permanen)</option>
          </select>
          <input type="text" name="notes[${l.id}]" class="form-control form-control-sm" placeholder="Keterangan jika rusak...">
        </td>
      </tr>
    `).join('');
  });

  document.getElementById('checkAllPaket')?.addEventListener('change', (e) => {
    document.querySelectorAll('.chk-paket').forEach(c => c.checked = e.target.checked);
  });
})();
</script>
@endpush
@endsection
