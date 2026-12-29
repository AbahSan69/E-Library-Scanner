<?php

namespace App\Services;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Enums\StockMutationType;
use App\Models\AcademicYear;
use App\Models\BookCopy;
use App\Models\BookDamageLog;
use App\Models\Buku;
use App\Models\Siswa;
use App\Models\TextbookLoan;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class SirkulasiPaketService
{
    public function __construct(
        protected StockLedgerService $ledger,
        protected LibrarySettingService $settings,
        protected ActivityLogger $activityLogger
    ) {
    }

    /**
     * Pinjam buku paket (masa pinjam 1 tahun ajaran aktif, tanpa denda, terpisah dari kuota bacaan).
     *
     * @param array<int, array{kode: string, qty: int}> $items
     * @return array<int, TextbookLoan>
     */
    public function pinjam(int $siswaId, array $items, ?string $dueDate = null, ?int $userId = null): array
    {
        if (empty($items)) {
            throw new DomainException('Tidak ada buku paket yang dipilih untuk dipinjam.');
        }

        return DB::transaction(function () use ($siswaId, $items, $dueDate, $userId) {
            $siswa = Siswa::lockForUpdate()->findOrFail($siswaId);

            if (!$siswa->bolehMeminjam()) {
                throw new DomainException('Anggota sudah tidak aktif atau telah lulus.');
            }

            $activeYear = AcademicYear::active();
            $resolvedDue = $dueDate
                ? Carbon::parse($dueDate)->toDateString()
                : ($activeYear && $activeYear->end_date ? $activeYear->end_date->toDateString() : now()->addYear()->toDateString());

            $preventDuplicate = $this->settings->getBool('prevent_duplicate_textbook_title', true);
            $created = [];

            foreach ($items as $item) {
                $kode = trim((string) ($item['kode'] ?? ''));
                $qty  = max(1, (int) ($item['qty'] ?? 1));

                $specificCopy = BookCopy::where('barcode', $kode)->lockForUpdate()->first();
                if ($specificCopy) {
                    $buku = Buku::whereKey($specificCopy->title_id)->lockForUpdate()->firstOrFail();
                    $copiesToBorrow = collect([$specificCopy]);
                    $qty = 1;
                } else {
                    $buku = Buku::where('no_barcode', $kode)
                        ->orWhere('kode_buku', $kode)
                        ->lockForUpdate()
                        ->first();
                    if (!$buku) {
                        throw new DomainException("Buku dengan kode/barcode {$kode} tidak ditemukan.");
                    }

                    $copiesToBorrow = BookCopy::where('title_id', $buku->id)
                        ->where('status', CopyStatus::TERSEDIA)
                        ->lockForUpdate()
                        ->orderBy('copy_number')
                        ->limit($qty)
                        ->get();
                }

                if ($buku->collection_type !== CollectionType::PAKET) {
                    throw new DomainException("Buku '{$buku->judul}' berjenis Buku Bacaan. Gunakan menu Sirkulasi Bacaan.");
                }

                if ($preventDuplicate) {
                    if ($qty > 1) {
                        throw new DomainException("Buku paket '{$buku->judul}' hanya dapat dipinjam 1 eksemplar per siswa.");
                    }
                    $alreadyBorrowed = TextbookLoan::where('siswa_id', $siswa->id)
                        ->where('buku_id', $buku->id)
                        ->aktif()
                        ->exists();
                    if ($alreadyBorrowed) {
                        throw new DomainException("Siswa {$siswa->nama} sudah meminjam buku paket '{$buku->judul}' dan belum mengembalikannya.");
                    }
                }

                if ($copiesToBorrow->count() < $qty) {
                    throw new DomainException("Stok tersedia buku paket '{$buku->judul}' tidak mencukupi (tersedia: {$copiesToBorrow->count()}, diminta: {$qty}).");
                }

                foreach ($copiesToBorrow as $copy) {
                    $loan = TextbookLoan::create([
                        'siswa_id'         => $siswa->id,
                        'buku_id'          => $buku->id,
                        'book_copy_id'     => $copy->id,
                        'academic_year_id' => $activeYear ? $activeYear->id : null,
                        'borrowed_at'      => now()->toDateString(),
                        'due_date'         => $resolvedDue,
                        'status'           => 'dipinjam',
                        'created_by'       => $userId,
                    ]);

                    $this->ledger->borrowCopy($copy, 'textbook_loan', $loan->id, $userId, [
                        'siswa_id' => $siswa->id,
                    ]);

                    $created[] = $loan;
                }
            }

            $this->activityLogger->log(
                'sirkulasi_paket.pinjam',
                $siswa,
                "Peminjaman " . count($created) . " buku paket oleh {$siswa->nama}",
                null,
                ['loan_ids' => array_map(fn ($l) => $l->id, $created), 'due_date' => $resolvedDue],
                $userId
            );

            return $created;
        });
    }

    /**
     * Pengembalian massal buku paket berdasarkan daftar ID TextbookLoan yang diceklis.
     */
    public function kembalikanBanyak(
        int $siswaId,
        array $loanIds,
        ?int $userId = null,
        array $conditions = [],
        array $notes = []
    ): int {
        if (empty($loanIds)) {
            throw new DomainException('Pilih minimal 1 buku paket untuk dikembalikan.');
        }

        return DB::transaction(function () use ($siswaId, $loanIds, $userId, $conditions, $notes) {
            $loans = TextbookLoan::with(['buku', 'bookCopy'])
                ->where('siswa_id', $siswaId)
                ->whereIn('id', $loanIds)
                ->aktif()
                ->lockForUpdate()
                ->get();

            if ($loans->isEmpty()) {
                throw new DomainException('Tidak ditemukan pinjaman buku paket aktif yang dipilih.');
            }

            foreach ($loans as $loan) {
                $kondisi = $conditions[$loan->id] ?? 'baik';
                $note    = trim((string) ($notes[$loan->id] ?? ''));
                $isDamaged = in_array($kondisi, ['rusak_ringan', 'rusak_berat'], true);
                $targetStatus = $isDamaged ? CopyStatus::RUSAK_PERBAIKAN : CopyStatus::TERSEDIA;

                if ($loan->bookCopy && $loan->bookCopy->status === CopyStatus::DIPINJAM) {
                    $this->ledger->returnCopy($loan->bookCopy, 'textbook_return', $loan->id, $targetStatus, $userId, $note ?: null);

                    if ($isDamaged) {
                        $reason = $note !== '' ? $note : 'Rusak saat pengembalian buku paket';
                        if ($kondisi === 'rusak_berat') {
                            $this->ledger->retireCopy(
                                $loan->bookCopy,
                                StockMutationType::RUSAK,
                                $reason,
                                'textbook_return',
                                $loan->id,
                                $userId
                            );
                        }
                        BookDamageLog::create([
                            'buku_id'         => $loan->buku_id,
                            'book_copy_id'    => $loan->book_copy_id,
                            'siswa_id'        => $siswaId,
                            'qty'             => 1,
                            'tanggal'         => now()->toDateString(),
                            'jenis_kerusakan' => $kondisi === 'rusak_berat' ? BookDamageLog::BERAT_PERMANEN : BookDamageLog::RINGAN_PERBAIKAN,
                            'sumber'          => 'pengembalian_paket',
                            'keterangan'      => $reason,
                            'user_id'         => $userId,
                        ]);
                    }
                }

                $loan->update([
                    'status'      => 'kembali',
                    'returned_at' => now(),
                    'returned_by' => $userId,
                ]);
            }

            $this->activityLogger->log(
                'sirkulasi_paket.kembali',
                null,
                "Pengembalian " . $loans->count() . " buku paket siswa #{$siswaId}",
                null,
                ['siswa_id' => $siswaId, 'loan_ids' => $loans->pluck('id')->all()],
                $userId
            );

            return $loans->count();
        });
    }
}
