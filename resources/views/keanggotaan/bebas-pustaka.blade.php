@php
  // Mendukung render 1 siswa ($siswa + $surat) maupun banyak siswa ($items = [['siswa' => ..., 'surat' => ...], ...])
  $entries = $items ?? [['siswa' => $siswa, 'surat' => $surat]];
  $statusLabel = \App\Models\Siswa::statusList();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Surat Keterangan Bebas Pustaka</title>
  <style>
    @page { margin: 1.8cm 2.2cm; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #000; line-height: 1.6; position: relative; }
    table { width: 100%; border-collapse: collapse; }
    .kop td { vertical-align: middle; }
    .kop-garis { border-bottom: 3px double #000; margin: 6px 0 14px; }
    .judul { text-align: center; margin: 16px 0 14px; }
    .judul .t1 { font-size: 13px; font-weight: bold; text-decoration: underline; text-transform: uppercase; }
    .judul .t2 { font-size: 11px; }
    .biodata td { padding: 2px 6px; vertical-align: top; }
    .ttd { margin-top: 36px; page-break-inside: avoid; }
    .ttd td { text-align: center; vertical-align: top; width: 50%; }
    .ttd .ruang { height: 64px; position: relative; }
    .watermark {
      border: 2px solid #dc2626;
      color: #dc2626;
      padding: 6px 12px;
      text-align: center;
      font-weight: bold;
      margin-bottom: 12px;
      text-transform: uppercase;
    }
    .page-break { page-break-after: always; }
    .tombol { text-align: right; margin-bottom: 10px; }
    @media print { .tombol { display: none; } }
  </style>
</head>
<body>

@if (!empty($htmlMode))
  <div class="tombol"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
@endif

@foreach ($entries as $idx => $entry)
  @php
    $s   = $entry['siswa'];
    $srt = $entry['surat'];
    $tgl = $srt['tanggal'] instanceof \Carbon\Carbon ? $srt['tanggal'] : \Carbon\Carbon::parse($srt['tanggal']);
    $tanggalSurat = $tgl->day . ' ' . $bulan[(int) $tgl->month] . ' ' . $tgl->year;
    $st = $s->status ?: 'active';
    $isDraft = ($srt['status'] ?? 'valid') !== 'valid';
  @endphp

  <div>
    @if ($isDraft)
      <div class="watermark">DRAF SEMENTARA — MASIH MEMILIKI TANGGUNGAN PERPUSTAKAAN (BELUM BEBAS)</div>
    @endif

    <table class="kop">
      <tr>
        <td style="width:70px; text-align:center;">
          @if (!empty($logo))<img src="{{ $logo }}" alt="Logo" style="height:62px;">@endif
        </td>
        <td style="text-align:center;">
          <div style="font-size:11px;">{{ $cfg['pemerintah'] }}</div>
          <div style="font-size:11px;">{{ $cfg['dinas'] }}</div>
          <div style="font-size:15px; font-weight:bold;">{{ $cfg['sekolah'] }}</div>
          <div style="font-size:9px;">{{ $cfg['alamat'] }}</div>
          <div style="font-size:9px;">{{ $cfg['kontak'] }}</div>
        </td>
        <td style="width:70px;"></td>
      </tr>
    </table>
    <div class="kop-garis"></div>

    <div class="judul">
      <div class="t1">Surat Keterangan Bebas Pustaka</div>
      <div class="t2">Nomor: {{ $srt['nomor'] }}</div>
    </div>

    <p>Yang bertanda tangan di bawah ini, Kepala Perpustakaan {{ $cfg['sekolah'] }}, menerangkan bahwa:</p>

    <table class="biodata" style="margin-left:20px; width:auto;">
      <tr><td>Nama Lengkap</td><td>: <b>{{ $s->nama }}</b></td></tr>
      @if (!empty($s->nis))
        <tr><td>NIS / NISN</td><td>: {{ $s->nis }} / {{ $s->nisn }}</td></tr>
      @else
        <tr><td>NISN</td><td>: {{ $s->nisn }}</td></tr>
      @endif
      <tr><td>Kode Anggota</td><td>: {{ $s->kode_kartu }}</td></tr>
      <tr><td>Kelas / Rombel</td><td>: {{ $s->kelas ?: '-' }}</td></tr>
      <tr><td>Status Anggota</td><td>: {{ $statusLabel[$st] ?? $st }}@if ($s->tahun_lulus) (Lulus tahun {{ $s->tahun_lulus }})@endif</td></tr>
    </table>

    @if (!$isDraft)
      <p style="margin-top:12px;">
        Berdasarkan data sirkulasi Buku Bacaan, Buku Paket, dan administrasi denda perpustakaan per tanggal {{ $tanggalSurat }},
        yang bersangkutan <b>tidak memiliki pinjaman buku bacaan maupun buku paket yang belum dikembalikan</b> serta
        <b>tidak memiliki tanggungan denda keterlambatan yang belum lunas</b>.
        Dengan demikian yang bersangkutan dinyatakan <b>BEBAS PUSTAKA</b>.
      </p>
    @else
      <p style="margin-top:12px; color:#991b1b;">
        Catatan Pemeriksaan per {{ $tanggalSurat }}: Siswa tersebut masih tercatat memiliki kewajiban perpustakaan yang belum diselesaikan.
      </p>
    @endif

    <p>Demikian surat keterangan ini diterbitkan untuk dapat dipergunakan sebagaimana mestinya.</p>

    <table class="ttd">
      <tr>
        <td>
          <div>&nbsp;</div>
          <div>Mengetahui,</div>
          <div>{{ $cfg['kepala_sekolah']['jabatan'] }}</div>
          <div class="ruang"></div>
          <div><b><u>{{ $cfg['kepala_sekolah']['nama'] }}</u></b></div>
          <div>NIP. {{ $cfg['kepala_sekolah']['nip'] }}</div>
        </td>
        <td>
          <div>{{ $cfg['kota'] }}, {{ $tanggalSurat }}</div>
          <div>{{ $cfg['pustakawan']['jabatan'] ?? 'Kepala Perpustakaan' }},</div>
          <div>&nbsp;</div>
          <div class="ruang">
            @if (!empty($stamp))
              <img src="{{ $stamp }}" alt="Stempel/TTD" style="max-height:60px;">
            @endif
          </div>
          <div><b><u>{{ $cfg['pustakawan']['nama'] }}</u></b></div>
          <div>NIP. {{ $cfg['pustakawan']['nip'] }}</div>
        </td>
      </tr>
    </table>
  </div>

  @if ($idx < count($entries) - 1)
    <div class="page-break"></div>
  @endif
@endforeach

</body>
</html>
