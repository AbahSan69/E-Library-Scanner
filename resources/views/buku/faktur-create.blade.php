@extends('layouts.app')
@section('content')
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
          @include('admin.layouts.navbar')
        </div>
      </div> --}}

      <div class="content">

        {{-- Variabel dari controller nanti: $buku_list (id, judul, isbn) --}}
        {{-- Ganti action="#" dengan route($prefix . '.faktur.simpan') kalau sudah ada --}}
        <form action="#" method="POST" id="formFaktur">
          @csrf

          {{-- ========== HEADER ========== --}}
          <div class="block block-rounded">
            <div class="block-content py-3">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-3">
                  <i class="fa fa-fw fa-file-invoice text-primary fs-2"></i>
                  <div>
                    <h3 class="h4 fw-bold mb-0">Input Faktur Pembelian</h3>
                    <p class="text-muted fs-sm mb-0">Catat pengadaan buku. Stok buku bertambah sesuai jumlah yang diinput.</p>
                  </div>
                </div>
                <a href="{{ route($prefix . '.buku') }}#faktur" class="btn btn-sm btn-alt-secondary text-nowrap">
                  <i class="fa fa-fw fa-arrow-left me-1"></i>Kembali
                </a>
              </div>
            </div>
          </div>

          {{-- ========== INFO FAKTUR ========== --}}
          <div class="block block-rounded">
            <div class="block-header block-header-default">
              <h3 class="block-title">Informasi Faktur</h3>
            </div>
            <div class="block-content">
              <div class="row g-3 mb-3">
                <div class="col-md-3">
                  <label class="form-label">No Faktur <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="no_faktur" placeholder="cth: INV/2026/001" required>
                </div>
                <div class="col-md-3">
                  <label class="form-label">Tanggal <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="tanggal" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="col-md-3">
                  <label class="form-label">Supplier / Toko <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="supplier" placeholder="Nama supplier" required>
                </div>
                <div class="col-md-3">
                  <label class="form-label">Sumber Dana <span class="text-danger">*</span></label>
                  <select name="sumber_dana" class="form-select" required>
                    <option value="" disabled selected>Pilih sumber dana</option>
                    @foreach (['BOS', 'Hibah', 'Donasi', 'Dana Sekolah', 'Lainnya'] as $sd)
                      <option value="{{ $sd }}">{{ $sd }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-12">
                  <label class="form-label">Keterangan</label>
                  <textarea class="form-control" name="keterangan" rows="2" placeholder="Opsional"></textarea>
                </div>
              </div>
            </div>
          </div>

          {{-- ========== ITEM BUKU ========== --}}
          <div class="block block-rounded">
            <div class="block-header block-header-default">
              <h3 class="block-title">Item Buku</h3>
              <div class="block-options">
                <button type="button" class="btn btn-sm btn-alt-primary" id="btnTambahItem">
                  <i class="fa fa-fw fa-plus me-1"></i>Tambah Baris
                </button>
              </div>
            </div>
            <div class="block-content p-0">
              <div class="table-responsive">
                <table class="table table-vcenter mb-0" id="tabelItem">
                  <thead class="bg-body-light">
                    <tr>
                      <th style="width: 50px;" class="text-center">#</th>
                      <th>Buku</th>
                      <th style="width: 120px;" class="text-center">Qty</th>
                      <th style="width: 190px;">Harga Satuan (Rp)</th>
                      <th style="width: 190px;" class="text-end">Subtotal</th>
                      <th style="width: 60px;"></th>
                    </tr>
                  </thead>
                  <tbody id="itemBody"></tbody>
                  <tfoot>
                    <tr class="bg-body-light">
                      <td colspan="4" class="text-end fw-bold">Total</td>
                      <td class="text-end fw-bold" id="grandTotal">Rp 0</td>
                      <td></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
            <div class="block-content block-content-full text-end bg-body">
              <a href="{{ route($prefix . '.buku') }}#faktur" class="btn btn-sm btn-alt-secondary me-1">Batal</a>
              <button type="submit" class="btn btn-sm btn-primary">
                <i class="fa fa-fw fa-save me-1"></i>Simpan Faktur
              </button>
            </div>
          </div>

        </form>
      </div>

    </main>
    @include('layouts.footer')
</div>

{{-- Template baris item --}}
<template id="rowTemplate">
  <tr>
    <td class="text-center fs-sm row-no"></td>
    <td>
      <select name="items[__i__][buku_id]" class="form-select form-select-sm" required>
        <option value="" disabled selected>Pilih buku...</option>
        @foreach (($buku_list ?? []) as $b)
          <option value="{{ $b->id }}">{{ $b->judul }}{{ $b->isbn ? ' — '.$b->isbn : '' }}</option>
        @endforeach
      </select>
    </td>
    <td>
      <input type="number" name="items[__i__][qty]" class="form-control form-control-sm text-center item-qty" min="1" value="1" required>
    </td>
    <td>
      <input type="number" name="items[__i__][harga]" class="form-control form-control-sm item-harga" min="0" value="0" required>
    </td>
    <td class="text-end fw-semibold fs-sm item-subtotal">Rp 0</td>
    <td class="text-center">
      <button type="button" class="btn btn-sm btn-alt-danger btn-hapus-item" title="Hapus baris">
        <i class="fa fa-fw fa-times"></i>
      </button>
    </td>
  </tr>
</template>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    const body = document.getElementById('itemBody');
    const tpl = document.getElementById('rowTemplate');
    const grand = document.getElementById('grandTotal');
    let counter = 0;

    const rupiah = n => 'Rp ' + (n || 0).toLocaleString('id-ID');

    function renumber() {
      body.querySelectorAll('tr').forEach((tr, i) => {
        tr.querySelector('.row-no').textContent = i + 1;
      });
    }

    function recalc() {
      let total = 0;
      body.querySelectorAll('tr').forEach(tr => {
        const qty = parseInt(tr.querySelector('.item-qty').value) || 0;
        const harga = parseInt(tr.querySelector('.item-harga').value) || 0;
        const sub = qty * harga;
        tr.querySelector('.item-subtotal').textContent = rupiah(sub);
        total += sub;
      });
      grand.textContent = rupiah(total);
    }

    function addRow() {
      const html = tpl.innerHTML.replace(/__i__/g, counter++);
      body.insertAdjacentHTML('beforeend', html);
      renumber();
      recalc();
    }

    document.getElementById('btnTambahItem').addEventListener('click', addRow);

    body.addEventListener('input', function (e) {
      if (e.target.matches('.item-qty, .item-harga')) recalc();
    });

    body.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-hapus-item');
      if (!btn) return;
      if (body.querySelectorAll('tr').length === 1) return; // minimal 1 baris
      btn.closest('tr').remove();
      renumber();
      recalc();
    });

    addRow(); // baris pertama
  });
</script>
@endsection