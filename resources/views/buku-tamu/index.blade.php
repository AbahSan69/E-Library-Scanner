{{-- resources/views/admin/buku-tamu/kiosk.blade.php --}}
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
        @include('buku-tamu.header', ['active' => 'kiosk'])
      </div>

      <div class="row justify-content-center">
        <div class="col-lg-9 col-xl-7">
          @if ($stats['totalSiswa'] === 0)
            <div class="alert alert-warning fs-sm">
              Data siswa masih kosong. Impor dulu lewat menu <b>Data Siswa</b> untuk mulai mencatat kehadiran.
            </div>
          @endif

          {{-- ===== Check-in ===== --}}
          <div class="block block-rounded text-center">
            <div class="block-header block-header-default">
              <h3 class="block-title">Check-in Perpustakaan</h3>
            </div>
            <div class="block-content block-content-full">
              <h2 class="h3 fw-bold mb-3">Scan Kartu Pelajar Kamu</h2>

              <div class="fs-sm text-muted mb-2">1. Pilih keperluan</div>
              <div class="d-flex flex-wrap justify-content-center gap-2 mb-4">
                @foreach ($keperluan as $i => $k)
                  <button type="button" class="btn chip {{ $i === 0 ? 'btn-primary' : 'btn-alt-secondary' }}" data-v="{{ $k }}" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}">{{ $k }}</button>
                @endforeach
              </div>

              <label class="fs-sm text-muted mb-2" for="nis">2. Scan kartu atau ketik NIS / NISN / Barcode</label>
              <form id="form" class="mx-auto mb-3" style="max-width:440px" autocomplete="off">
                <div class="input-group input-group-lg">
                  <input id="nis" type="text" class="form-control" autofocus placeholder="Scan kartu atau ketik NISN...">
                  <button id="btn" type="submit" class="btn btn-primary px-4" disabled>Kirim</button>
                </div>
              </form>

              <div id="hasil" class="mx-auto" style="max-width:440px" aria-live="assertive"></div>

              <button id="cam" type="button" class="btn btn-alt-primary">
                <i class="fa fa-fw fa-camera me-1"></i><span id="cam-teks">Buka Kamera</span>
              </button>
              <div id="reader" hidden class="mx-auto mt-3" style="max-width:360px"></div>
            </div>
          </div>

          {{-- ===== Ringkasan ===== --}}
          <div class="row">
            <div class="col-4">
              <div class="block block-rounded text-center">
                <div class="block-content block-content-full">
                  <div class="fs-2 fw-semibold text-success" id="s-unik">{{ $stats['unik'] }}</div>
                </div>
                <div class="block-content py-2 bg-body-light">
                  <p class="fw-medium fs-sm text-muted mb-0">Pengunjung Hari Ini</p>
                </div>
              </div>
            </div>
            <div class="col-4">
              <div class="block block-rounded text-center">
                <div class="block-content block-content-full">
                  <div class="fs-2 fw-semibold text-success">{{ $stats['kapasitas'] }}</div>
                </div>
                <div class="block-content py-2 bg-body-light">
                  <p class="fw-medium fs-sm text-muted mb-0">Kursi Ruang Baca</p>
                </div>
              </div>
            </div>
            <div class="col-4">
              <div class="block block-rounded text-center">
                <div class="block-content block-content-full">
                  <div class="fs-2 fw-semibold text-success"><span id="s-persen">{{ $stats['partisipasi'] }}</span>%</div>
                </div>
                <div class="block-content py-2 bg-body-light">
                  <p class="fw-medium fs-sm text-muted mb-0">Partisipasi Siswa</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>
  @include('layouts.footer')
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
(() => {
  const $ = s => document.querySelector(s);
  const nis = $('#nis'), btn = $('#btn'), hasil = $('#hasil'), chips = document.querySelectorAll('.chip');
  let keperluan = chips[0]?.dataset.v;
  let busy = false, lock = 0, timer = null, scanner = null;

  chips.forEach(c => c.onclick = () => {
    chips.forEach(x => {
      x.classList.toggle('btn-primary', x === c);
      x.classList.toggle('btn-alt-secondary', x !== c);
      x.setAttribute('aria-pressed', x === c);
    });
    keperluan = c.dataset.v;
    nis.focus();
  });

  nis.addEventListener('input', () => btn.disabled = !nis.value.trim());

  function tampil(warna, judul, detail) {
    const box = document.createElement('div');
    box.className = `alert alert-${warna}`;
    const b = document.createElement('div');
    b.className = 'fs-5 fw-bold';
    b.textContent = judul;
    box.append(b);
    if (detail) box.append(detail);
    hasil.replaceChildren(box);
    clearTimeout(timer);
    timer = setTimeout(() => hasil.replaceChildren(), 5000);
  }

  async function kirim(v) {
    v = (v || '').trim();
    if (busy || !v) return;
    busy = true;
    try {
      const res = await fetch(@json(route($prefix . '.buku-tamu.scan')), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': @json(csrf_token()),
        },
        body: JSON.stringify({ nis: v, keperluan }),
      });
      if (res.status === 419) {
        tampil('warning', 'Sesi halaman kadaluarsa', 'Memuat ulang halaman untuk menyegarkan token keamanan...');
        setTimeout(() => window.location.reload(), 1200);
        return;
      }
      const d = await res.json();
      if (d.ok) {
        const masuk = d.tipe === 'masuk';
        tampil(masuk ? 'success' : 'info',
          (masuk ? 'Selamat datang, ' : 'Sampai jumpa, ') + d.nama,
          `${d.kelas ?? ''} • ${masuk ? 'Masuk' : 'Keluar'} pukul ${d.jam}`);
        $('#s-unik').textContent = d.stats.unik;
        $('#s-persen').textContent = d.stats.partisipasi;
        const badge = $('#badge-didalam');
        if (badge) badge.textContent = `Kapasitas ${d.stats.didalam} Siswa`;
      } else {
        tampil('danger', d.message || 'Terjadi kesalahan.');
      }
    } catch (e) {
      tampil('danger', 'Gagal terhubung ke server.');
    } finally {
      busy = false;
      nis.value = '';
      btn.disabled = true;
      nis.focus();
    }
  }

  $('#form').addEventListener('submit', e => { e.preventDefault(); kirim(nis.value); });

  $('#cam').onclick = async () => {
    const el = $('#reader'), teks = $('#cam-teks');
    if (scanner) {
      await scanner.stop().catch(() => {});
      scanner = null;
      el.hidden = true;
      teks.textContent = 'Buka Kamera';
      return;
    }
    el.hidden = false;
    scanner = new Html5Qrcode('reader');
    try {
      await scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 260, height: 120 } }, text => {
        if (Date.now() < lock) return; // cooldown agar kartu yang sama tidak terbaca berulang (= check-out)
        lock = Date.now() + 5000;
        kirim(text);
      });
      teks.textContent = 'Tutup Kamera';
    } catch (err) {
      scanner = null;
      el.hidden = true;
      tampil('danger', 'Kamera tidak bisa dibuka. Pastikan izin kamera aktif dan akses lewat HTTPS.');
    }
  };
})();
</script>
@endsection