<?php

namespace App\Services;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Enums\StockMutationType;
use App\Models\BookCopy;
use App\Models\BookDamageLog;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Peminjaman;
use App\Models\Siswa;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class SirkulasiService
{
    public function __construct(
        protected StockLedgerService $ledger,
        protected FineCalculator $fineCalculator,
        protected LibrarySettingService $settings,
        protected ActivityLogger $activityLogger
    ) {
    }

    /**
     * Catat transaksi peminjaman baru secara atomik melalui StockLedgerService.
     *
     * @param array<int, array{kode: string, qty: int}> $items
     */
    public function pinjam(int $siswaId, array $items, string $tanggalKembali, ?int $userId = null): Peminjaman
    {
        if (empty($items)) {
            throw new DomainException('Tidak ada buku yang dipilih untuk dipinjam.');
        }

        return DB::transaction(function () use ($siswaId, $items, $tanggalKembali, $userId) {
            $siswa = Siswa::lockForUpdate()->findOrFail($siswaId);

            if (!$siswa->bolehMeminjam()) {
                throw new DomainException('Anggota sudah tidak aktif atau telah lulus.');
            }

            if (Denda::punyaTunggakan($siswa->id)) {
                $total = Denda::totalTunggakan($siswa->id);
                throw new DomainException(
                    'Peminjaman ditolak: ada denda belum lunas sebesar Rp ' . number_format($total, 0, ',', '.')
                );
            }

            $maxBooks = $this->settings->getInt('reading_max_books', 3);
            $activeBorrowedQty = (int) DetailPeminjaman::where('status', 'Dipinjam')
                ->whereHas('peminjaman', fn ($q) => $q->where('siswa_id', $siswa->id)->where('status', 'Dipinjam'))
                ->sum('qty');

            $requestedQty = collect($items)->sum(fn ($i) => max(1, (int) ($i['qty'] ?? 1)));
            if ($maxBooks > 0 && ($activeBorrowedQty + $requestedQty) > $maxBooks) {
                throw new DomainException(
                    "Peminjaman melebihi batas maksimal ({$maxBooks} buku). Sedang dipinjam aktif: {$activeBorrowedQty} buku."
                );
            }

            $peminjaman = Peminjaman::create([
                'siswa_id'        => $siswa->id,
                'tanggal_pinjam'  => now()->toDateString(),
                'tanggal_kembali' => Carbon::parse($tanggalKembali)->toDateString(),
                'status'          => 'Dipinjam',
            ]);

            foreach ($items as $item) {
                $kode = trim((string) ($item['kode'] ?? ''));
                $qty  = max(1, (int) ($item['qty'] ?? 1));

                $specificCopy = BookCopy::where('barcode', $kode)->lockForUpdate()->first();
                if ($specificCopy) {
                    $buku = Buku::whereKey($specificCopy->title_id)->lockForUpdate()->firstOrFail();
                    $copiesToBorrow = collect([$specificCopy]);
                    $qty = 1;
                } else {
                    $buku = Buku::where('no_barcode', $kode)->orWhere('kode_buku', $kode)->lockForUpdate()->first();
                    if (!$buku) {
                        throw new DomainException("Buku dengan barcode {$kode} tidak ditemukan.");
                    }

                    $copiesToBorrow = BookCopy::where('title_id', $buku->id)
                        ->where('status', CopyStatus::TERSEDIA)
                        ->lockForUpdate()
                        ->orderBy('copy_number')
                        ->limit($qty)
                        ->get();
                }

                if ($buku->collection_type === CollectionType::PAKET) {
                    throw new DomainException(
                        "Buku '{$buku->judul}' adalah Buku Paket. Gunakan menu Sirkulasi Buku Paket."
                    );
                }

                if ($copiesToBorrow->count() < $qty) {
                    throw new DomainException(
                        "Stok tersedia buku '{$buku->judul}' tidak mencukupi (tersedia: {$copiesToBorrow->count()}, diminta: {$qty})."
                    );
                }

                $detail = DetailPeminjaman::create([
                    'id_peminjaman' => $peminjaman->id,
                    'buku_id'       => $buku->id,
                    'qty'           => $qty,
                    'status'        => 'Dipinjam',
                ]);

                foreach ($copiesToBorrow as $copy) {
                    $this->ledger->borrowCopy($copy, 'peminjaman', $peminjaman->id, $userId, [
                        'siswa_id'  => $siswa->id,
                        'detail_id' => $detail->id,
                    ]);

                    DB::table('detail_peminjaman_copies')->insert([
                        'detail_peminjaman_id' => $detail->id,
                        'book_copy_id'         => $copy->id,
                        'status'               => 'dipinjam',
                        'created_at'           => now(),
                        'updated_at'           => now(),
                    ]);
                }
            }

            $this->activityLogger->log(
                'sirkulasi.pinjam',
                $peminjaman,
                "Peminjaman #{$peminjaman->id} oleh {$siswa->nama} ({$requestedQty} eks)",
                null,
                ['siswa_id' => $siswa->id, 'qty' => $requestedQty],
                $userId
            );

            return $peminjaman->load(['siswa', 'detail.buku']);
        });
    }

    /**
     * Catat pengembalian buku (penuh atau parsial) secara atomik melalui StockLedgerService.
     *
     * @param array<int, array{kode: string, qty: int}> $items
     * @return array{gagal: array<int, string>, info_denda: array<int, string>, total_denda: float, berhasil_count: int}
     */
    public function kembali(int $siswaId, array $items, ?int $userId = null): array
    {
        $gagal = [];
        $infoDenda = [];
        $totalDenda = 0.0;
        $berhasilCount = 0;

        DB::transaction(function () use ($siswaId, $items, $userId, &$gagal, &$infoDenda, &$totalDenda, &$berhasilCount) {
            foreach ($items as $item) {
                $kode       = trim((string) ($item['kode'] ?? ''));
                $qty        = max(1, (int) ($item['qty'] ?? 1));
                $kondisi    = trim((string) ($item['kondisi'] ?? 'baik'));
                $keterangan = trim((string) ($item['keterangan'] ?? ''));
                $isDamaged  = in_array($kondisi, ['rusak', 'rusak_ringan', 'rusak_perbaikan', 'rusak_berat'], true);
                $targetStatus = $isDamaged ? CopyStatus::RUSAK_PERBAIKAN : CopyStatus::TERSEDIA;

                $specificCopy = BookCopy::where('barcode', $kode)->lockForUpdate()->first();
                $buku = $specificCopy
                    ? Buku::whereKey($specificCopy->title_id)->lockForUpdate()->first()
                    : Buku::where('no_barcode', $kode)->orWhere('kode_buku', $kode)->lockForUpdate()->first();

                if (!$buku) {
                    $gagal[] = "Barcode {$kode} tidak ditemukan di database buku.";
                    continue;
                }

                $detail = DetailPeminjaman::where('buku_id', $buku->id)
                    ->where('status', 'Dipinjam')
                    ->whereHas('peminjaman', fn ($q) => $q->where('siswa_id', $siswaId)->where('status', 'Dipinjam'))
                    ->lockForUpdate()
                    ->first();

                if (!$detail) {
                    $gagal[] = e($buku->judul) . ' tidak ditemukan pada peminjaman aktif siswa ini.';
                    continue;
                }

                if ($qty > (int) $detail->qty) {
                    $gagal[] = "Qty pengembalian untuk '" . e($buku->judul) . "' melebihi qty yang dipinjam ({$detail->qty}).";
                    continue;
                }

                $denda = $this->fineCalculator->catatPengembalian($detail, $qty, now());
                if ($denda) {
                    $totalDenda += (float) $denda->total_denda;
                    $infoDenda[] = e($buku->judul) . ": {$denda->hari_terlambat} hari x {$qty} eks x Rp "
                        . number_format($denda->tarif_per_hari, 0, ',', '.')
                        . ' = Rp ' . number_format($denda->total_denda, 0, ',', '.');
                }

                // Kembalikan eksemplar fisik via StockLedgerService
                $returnedCopiesCount = 0;
                $returnedCopies = [];
                if ($specificCopy && $specificCopy->status === CopyStatus::DIPINJAM) {
                    $qty = 1;
                    $this->ledger->returnCopy($specificCopy, 'pengembalian', $detail->id_peminjaman, $targetStatus, $userId, $keterangan ?: null);
                    $returnedCopies[] = $specificCopy;
                    DB::table('detail_peminjaman_copies')
                        ->where('detail_peminjaman_id', $detail->id)
                        ->where('book_copy_id', $specificCopy->id)
                        ->where('status', 'dipinjam')
                        ->update(['status' => 'kembali', 'returned_at' => now(), 'updated_at' => now()]);
                    $returnedCopiesCount = 1;
                } else {
                    $linkedLinks = DB::table('detail_peminjaman_copies')
                        ->where('detail_peminjaman_id', $detail->id)
                        ->where('status', 'dipinjam')
                        ->limit($qty)
                        ->get();

                    foreach ($linkedLinks as $link) {
                        $copy = BookCopy::whereKey($link->book_copy_id)->lockForUpdate()->first();
                        if ($copy && $copy->status === CopyStatus::DIPINJAM) {
                            $this->ledger->returnCopy($copy, 'pengembalian', $detail->id_peminjaman, $targetStatus, $userId, $keterangan ?: null);
                            $returnedCopies[] = $copy;
                        }
                        DB::table('detail_peminjaman_copies')
                            ->where('id', $link->id)
                            ->update(['status' => 'kembali', 'returned_at' => now(), 'updated_at' => now()]);
                        $returnedCopiesCount++;
                    }

                    // Fallback aman untuk transaksi lama yang dibuat sebelum detail_peminjaman_copies ada
                    $remaining = $qty - $returnedCopiesCount;
                    if ($remaining > 0) {
                        $fallbackCopies = BookCopy::where('title_id', $buku->id)
                            ->where('status', CopyStatus::DIPINJAM)
                            ->lockForUpdate()
                            ->limit($remaining)
                            ->get();

                        foreach ($fallbackCopies as $fbCopy) {
                            $this->ledger->returnCopy($fbCopy, 'pengembalian', $detail->id_peminjaman, $targetStatus, $userId, $keterangan ?: null);
                            $returnedCopies[] = $fbCopy;
                            $returnedCopiesCount++;
                        }
                    }

                    // Jika masih ada sisa (data sangat lama tanpa BookCopy dipinjam), sinkronkan kolom legacy secara aman
                    $stillRemaining = $qty - $returnedCopiesCount;
                    if ($stillRemaining > 0 && !$isDamaged) {
                        $buku->increment('stok', $stillRemaining);
                        $buku->refresh();
                        if ($buku->stok > 0) {
                            $buku->update(['status' => 'Tersedia']);
                        }
                    }
                }

                if ($isDamaged) {
                    $note = $keterangan !== '' ? $keterangan : 'Rusak saat pengembalian';
                    foreach ($returnedCopies as $retCopy) {
                        if ($kondisi === 'rusak_berat') {
                            $this->ledger->retireCopy(
                                $retCopy,
                                StockMutationType::RUSAK,
                                $note,
                                'pengembalian',
                                $detail->id_peminjaman,
                                $userId
                            );
                        }
                        BookDamageLog::create([
                            'buku_id'         => $buku->id,
                            'book_copy_id'    => $retCopy->id,
                            'siswa_id'        => $siswaId,
                            'qty'             => 1,
                            'tanggal'         => now()->toDateString(),
                            'jenis_kerusakan' => $kondisi === 'rusak_berat' ? BookDamageLog::BERAT_PERMANEN : BookDamageLog::RINGAN_PERBAIKAN,
                            'sumber'          => 'pengembalian_bacaan',
                            'keterangan'      => $note,
                            'user_id'         => $userId,
                        ]);
                    }
                }

                if ($qty === (int) $detail->qty) {
                    $detail->update([
                        'status'          => 'Kembali',
                        'tanggal_kembali' => now(),
                    ]);
                    $detail->dendaBerjalan()->delete();
                } else {
                    $detail->decrement('qty', $qty);
                    $this->fineCalculator->hitungBerjalan($detail->fresh());
                }

                $peminjaman = Peminjaman::lockForUpdate()->find($detail->id_peminjaman);
                if ($peminjaman && $peminjaman->detail()->where('status', 'Dipinjam')->count() === 0) {
                    $peminjaman->update(['status' => 'Kembali']);
                }

                $berhasilCount++;
            }
        });

        return [
            'gagal'          => $gagal,
            'info_denda'     => $infoDenda,
            'total_denda'    => $totalDenda,
            'berhasil_count' => $berhasilCount,
        ];
    }

    /**
     * Perpanjang masa pinjam sebanyak reading_loan_days (maksimal 1x per transaksi).
     */
    public function perpanjang(Peminjaman $peminjaman, ?int $userId = null): Peminjaman
    {
        return DB::transaction(function () use ($peminjaman, $userId) {
            $locked = Peminjaman::with('siswa')->lockForUpdate()->findOrFail($peminjaman->id);

            if ($locked->status !== 'Dipinjam') {
                throw new DomainException('Hanya peminjaman berstatus Dipinjam yang dapat diperpanjang.');
            }

            $maxRenewals = max(0, $this->settings->getInt('max_renewal_count', 1));
            if ($maxRenewals === 0) {
                throw new DomainException('Fitur perpanjangan peminjaman sedang dinonaktifkan pada Pengaturan Perpus.');
            }
            if ((int) $locked->renewal_count >= $maxRenewals) {
                throw new DomainException("Peminjaman ini sudah mencapai batas maksimal perpanjangan ({$maxRenewals}x).");
            }

            if ($locked->siswa && !$locked->siswa->bolehMeminjam()) {
                throw new DomainException('Anggota sudah tidak aktif atau telah lulus.');
            }

            if (Denda::punyaTunggakan((int) $locked->siswa_id)) {
                throw new DomainException('Perpanjangan ditolak: anggota masih memiliki tunggakan denda belum lunas.');
            }

            $jatuhTempo = Carbon::parse($locked->tanggal_kembali);
            if ($jatuhTempo->copy()->endOfDay()->lt(now())) {
                throw new DomainException('Perpanjangan ditolak: peminjaman sudah melewati tanggal jatuh tempo.');
            }

            $loanDays = max(1, $this->settings->getInt('reading_loan_days', 3));
            $jatuhTempoBaru = $jatuhTempo->copy()->addDays($loanDays)->toDateString();

            $locked->update([
                'tanggal_kembali' => $jatuhTempoBaru,
                'renewal_count'   => ((int) $locked->renewal_count) + 1,
                'renewed_at'      => now(),
            ]);

            $this->activityLogger->log(
                'sirkulasi.perpanjang',
                $locked,
                "Perpanjangan peminjaman #{$locked->id} hingga {$jatuhTempoBaru}",
                null,
                ['tanggal_kembali_baru' => $jatuhTempoBaru],
                $userId
            );

            return $locked->fresh(['siswa', 'detail.buku']);
        });
    }

    /**
     * Batalkan peminjaman yang belum memiliki pengembalian atau denda, lalu kembalikan eksemplar ke stok.
     */
    public function batalkan(Peminjaman $peminjaman, ?int $userId = null): void
    {
        DB::transaction(function () use ($peminjaman, $userId) {
            $locked = Peminjaman::with('detail')->lockForUpdate()->findOrFail($peminjaman->id);

            if ($locked->detail->contains(fn ($d) => $d->status === 'Kembali')) {
                throw new DomainException('Peminjaman tidak dapat dibatalkan karena sebagian/seluruh buku sudah dikembalikan.');
            }

            if ($locked->denda()->exists()) {
                throw new DomainException('Peminjaman tidak dapat dibatalkan karena sudah memiliki catatan denda.');
            }

            foreach ($locked->detail as $detail) {
                $links = DB::table('detail_peminjaman_copies')
                    ->where('detail_peminjaman_id', $detail->id)
                    ->where('status', 'dipinjam')
                    ->get();

                $returned = 0;
                foreach ($links as $link) {
                    $copy = BookCopy::whereKey($link->book_copy_id)->lockForUpdate()->first();
                    if ($copy && $copy->status === CopyStatus::DIPINJAM) {
                        $this->ledger->returnCopy($copy, 'pembatalan_peminjaman', $locked->id, CopyStatus::TERSEDIA, $userId, 'Pembatalan transaksi peminjaman');
                    }
                    $returned++;
                }

                $remaining = (int) $detail->qty - $returned;
                if ($remaining > 0) {
                    $fallbackCopies = BookCopy::where('title_id', $detail->buku_id)
                        ->where('status', CopyStatus::DIPINJAM)
                        ->lockForUpdate()
                        ->limit($remaining)
                        ->get();

                    foreach ($fallbackCopies as $fbCopy) {
                        $this->ledger->returnCopy($fbCopy, 'pembatalan_peminjaman', $locked->id, CopyStatus::TERSEDIA, $userId, 'Pembatalan transaksi peminjaman');
                        $returned++;
                    }
                }

                $stillRemaining = (int) $detail->qty - $returned;
                if ($stillRemaining > 0) {
                    $buku = Buku::whereKey($detail->buku_id)->lockForUpdate()->first();
                    if ($buku) {
                        $buku->increment('stok', $stillRemaining);
                        $buku->refresh();
                        if ($buku->stok > 0) {
                            $buku->update(['status' => 'Tersedia']);
                        }
                    }
                }

                DB::table('detail_peminjaman_copies')->where('detail_peminjaman_id', $detail->id)->delete();
            }

            $this->activityLogger->log(
                'sirkulasi.batal',
                $locked,
                "Pembatalan peminjaman #{$locked->id}",
                null,
                ['siswa_id' => $locked->siswa_id],
                $userId
            );

            $locked->delete();
        });
    }
}
