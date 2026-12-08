<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Lembar Cetak A4 Kartu Perpustakaan {{ $judulKelas ?? '' }}</title>
  <style>
    @page {
      size: A4 portrait;
      margin: 8mm 10mm;
    }
    body {
      margin: 0;
      padding: 0;
      font-family: DejaVu Sans, Arial, sans-serif;
    }
    .sheet-table {
      width: 100%;
      border-collapse: separate;
      border-spacing: 4mm 3mm;
    }
    .card-cell {
      width: 85.6mm;
      height: 54mm;
      border: 0.3mm dashed #94a3b8;
      padding: 0;
      text-align: center;
      vertical-align: middle;
    }
    .card-cell img {
      width: 85.6mm;
      height: 54mm;
      display: block;
    }
    .page-break {
      page-break-after: always;
    }
    .toolbar {
      text-align: right;
      padding: 8px 12px;
      background: #f1f5f9;
      border-bottom: 1px solid #cbd5e1;
      margin-bottom: 8px;
      font-size: 12px;
    }
    @media print {
      .toolbar { display: none; }
    }
  </style>
</head>
<body>
  @if(!empty($htmlMode))
    <div class="toolbar">
      <strong>Pratinjau Lembar A4 ({{ count($cards) }} Kartu — Ukuran Standar CR80 85.6 × 54 mm)</strong>
      &nbsp;
      <button onclick="window.print()">Cetak Sekarang</button>
    </div>
  @endif

  @php
    $pages = array_chunk($cards, 10); // 2 kolom x 5 baris = 10 kartu per lembar A4
  @endphp

  @foreach ($pages as $pIdx => $pageCards)
    <table class="sheet-table">
      @foreach (array_chunk($pageCards, 2) as $pair)
        <tr>
          <td class="card-cell">
            <img src="data:image/png;base64,{{ $pair[0]['b64'] }}" alt="{{ $pair[0]['nama'] }}">
          </td>
          @if (isset($pair[1]))
            <td class="card-cell">
              <img src="data:image/png;base64,{{ $pair[1]['b64'] }}" alt="{{ $pair[1]['nama'] }}">
            </td>
          @else
            <td class="card-cell" style="border-color:transparent;"></td>
          @endif
        </tr>
      @endforeach
    </table>

    @if ($pIdx < count($pages) - 1)
      <div class="page-break"></div>
    @endif
  @endforeach
</body>
</html>
