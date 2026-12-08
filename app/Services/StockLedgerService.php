<?php

namespace App\Services;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Enums\StockMutationType;
use App\Models\BookCopy;
use App\Models\Buku;
use App\Models\StockMutation;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Satu-satunya pintu sah untuk perubahan stok tercatat & status eksemplar (PRD Bagian 3.4 & 3.5).
 *
 * Invarian yang dijaga setiap saat:
 * 1) stok_tercatat = saldo_awal + penerimaan_sah - pengeluaran_permanen_sah ± koreksi_sah
 *                  = SUM(stock_mutations.qty_delta)
 * 2) stok_tercatat = COUNT(book_copies dengan status recordedStatuses:
 *                    tersedia + dipinjam + rusak_perbaikan + referensi)
 * 3) Pinjam & kembali hanya memindahkan status (tersedia <-> dipinjam), qty_delta = 0.
 */
class StockLedgerService
{
    public function __construct(protected ActivityLogger $activityLogger)
    {
    }

    /**
     * Catat saldo awal judul (idempoten bila idempotencyKey diberikan).
     */
    public function recordInitialStock(
        Buku $title,
        int $qty,
        ?int $userId = null,
        string $reason = 'Saldo awal stok',
        ?string $idempotencyKey = null,
        array $meta = []
    ): ?StockMutation {
        if ($qty < 0) {
            throw new InvalidArgumentException('Jumlah saldo awal tidak boleh negatif.');
        }

        return DB::transaction(function () use ($title, $qty, $userId, $reason, $idempotencyKey, $meta) {
            $lockedTitle = Buku::whereKey($title->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = StockMutation::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            if ($qty === 0) {
                return null;
            }

            $createdCopies = $this->createCopies($lockedTitle, $qty, CopyStatus::TERSEDIA, null, null, now()->toDateString());
            $before = (int) $lockedTitle->stok_tercatat;
            $after  = $before + $qty;

            $this->syncTitleStockColumns($lockedTitle, $after);

            return StockMutation::create([
                'title_id'        => $lockedTitle->id,
                'copy_id'         => count($createdCopies) === 1 ? $createdCopies[0]->id : null,
                'type'            => StockMutationType::SALDO_AWAL,
                'qty_delta'       => $qty,
                'stok_before'     => $before,
                'stok_after'      => $after,
                'reference_type'  => 'initial_stock',
                'reference_id'    => $lockedTitle->id,
                'idempotency_key' => $idempotencyKey,
                'occurred_at'     => now(),
                'user_id'         => $userId,
                'reason'          => $reason,
                'meta'            => array_merge($meta, [
                    'copy_barcodes' => array_map(fn ($c) => $c->barcode, $createdCopies),
                ]),
            ]);
        });
    }

    /**
     * Penerimaan pengadaan dari faktur terkonfirmasi (membuat eksemplar unik tepat satu kali).
     *
     * @return array{mutation: StockMutation, copies: array<int, BookCopy>}
     */
    public function receiveProcurementCopies(
        Buku $title,
        int $qty,
        int $invoiceId,
        int $invoiceLineId,
        ?int $userId = null,
        ?string $receivedDate = null,
        ?string $idempotencyKey = null,
        array $meta = []
    ): array {
        if ($qty < 1) {
            throw new InvalidArgumentException('Jumlah penerimaan pengadaan minimal 1 eksemplar.');
        }

        return DB::transaction(function () use ($title, $qty, $invoiceId, $invoiceLineId, $userId, $receivedDate, $idempotencyKey, $meta) {
            $lockedTitle = Buku::whereKey($title->id)->lockForUpdate()->firstOrFail();
            $idemKey     = $idempotencyKey ?: "procurement:invoice:{$invoiceId}:line:{$invoiceLineId}";

            $existing = StockMutation::where('idempotency_key', $idemKey)->first();
            if ($existing) {
                $existingCopies = BookCopy::where('source_invoice_line_id', $invoiceLineId)->orderBy('id')->get()->all();
                return ['mutation' => $existing, 'copies' => $existingCopies];
            }

            $createdCopies = $this->createCopies(
                $lockedTitle,
                $qty,
                CopyStatus::TERSEDIA,
                $invoiceId,
                $invoiceLineId,
                $receivedDate ?: now()->toDateString()
            );

            $before = (int) $lockedTitle->stok_tercatat;
            $after  = $before + $qty;

            $this->syncTitleStockColumns($lockedTitle, $after);

            $mutation = StockMutation::create([
                'title_id'        => $lockedTitle->id,
                'copy_id'         => null,
                'type'            => StockMutationType::PENGADAAN,
                'qty_delta'       => $qty,
                'stok_before'     => $before,
                'stok_after'      => $after,
                'reference_type'  => 'faktur_pembelian',
                'reference_id'    => $invoiceId,
                'idempotency_key' => $idemKey,
                'occurred_at'     => now(),
                'user_id'         => $userId,
                'reason'          => 'Penerimaan pengadaan faktur terkonfirmasi',
                'meta'            => array_merge($meta, [
                    'invoice_line_id' => $invoiceLineId,
                    'copy_barcodes'   => array_map(fn ($c) => $c->barcode, $createdCopies),
                ]),
            ]);

            return ['mutation' => $mutation, 'copies' => $createdCopies];
        });
    }

    /**
     * Transaksi pembalik untuk pembatalan faktur pengadaan.
     * Menolak pembatalan bila ada eksemplar dari faktur yang sedang dipinjam atau sudah keluar permanen,
     * atau bila pembatalan akan membuat stok tercatat negatif.
     */
    public function reverseProcurementLine(
        Buku $title,
        int $invoiceId,
        int $invoiceLineId,
        string $reason,
        ?int $userId = null
    ): StockMutation {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Pembatalan pengadaan wajib menyertakan alasan.');
        }

        return DB::transaction(function () use ($title, $invoiceId, $invoiceLineId, $reason, $userId) {
            $lockedTitle = Buku::whereKey($title->id)->lockForUpdate()->firstOrFail();
            $idemKey     = "procurement_cancel:invoice:{$invoiceId}:line:{$invoiceLineId}";

            $existing = StockMutation::where('idempotency_key', $idemKey)->first();
            if ($existing) {
                return $existing;
            }

            $copies = BookCopy::where('title_id', $lockedTitle->id)
                ->where('source_invoice_line_id', $invoiceLineId)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            if ($copies->isEmpty()) {
                throw new DomainException("Tidak ditemukan eksemplar sumber untuk baris faktur #{$invoiceLineId}.");
            }

            $borrowedBarcodes = $copies
                ->filter(fn (BookCopy $c) => $c->status === CopyStatus::DIPINJAM)
                ->pluck('barcode')
                ->all();

            if (!empty($borrowedBarcodes)) {
                throw new DomainException(
                    'Pembatalan ditolak karena eksemplar berikut sedang dipinjam: ' . implode(', ', $borrowedBarcodes)
                );
            }

            $alreadyRetiredBarcodes = $copies
                ->filter(fn (BookCopy $c) => CopyStatus::isRetired($c->status))
                ->pluck('barcode')
                ->all();

            if (!empty($alreadyRetiredBarcodes)) {
                throw new DomainException(
                    'Pembatalan ditolak karena sebagian eksemplar sudah dikeluarkan permanen: ' . implode(', ', $alreadyRetiredBarcodes)
                );
            }

            $qtyToReverse = $copies->count();
            $before       = (int) $lockedTitle->stok_tercatat;

            if ($before - $qtyToReverse < 0) {
                throw new DomainException("Pembatalan ditolak karena menyebabkan stok tercatat menjadi negatif untuk judul '{$lockedTitle->judul}'.");
            }

            $now = now();
            foreach ($copies as $copy) {
                $copy->update([
                    'status'         => CopyStatus::DISIANGI,
                    'retired_at'     => $now,
                    'retired_reason' => 'Pembatalan faktur: ' . $reason,
                ]);
            }

            $after = $before - $qtyToReverse;
            $this->syncTitleStockColumns($lockedTitle, $after);

            return StockMutation::create([
                'title_id'        => $lockedTitle->id,
                'copy_id'         => null,
                'type'            => StockMutationType::PEMBATALAN_PENGADAAN,
                'qty_delta'       => -$qtyToReverse,
                'stok_before'     => $before,
                'stok_after'      => $after,
                'reference_type'  => 'faktur_pembelian',
                'reference_id'    => $invoiceId,
                'idempotency_key' => $idemKey,
                'occurred_at'     => $now,
                'user_id'         => $userId,
                'reason'          => $reason,
                'meta'            => [
                    'invoice_line_id'   => $invoiceLineId,
                    'reversed_barcodes' => $copies->pluck('barcode')->all(),
                ],
            ]);
        });
    }

    /**
     * Peminjaman eksemplar: memindahkan status tersedia -> dipinjam TANPA mengubah stok_tercatat.
     */
    public function borrowCopy(
        BookCopy $copy,
        string $referenceType,
        int $referenceId,
        ?int $userId = null,
        array $meta = []
    ): StockMutation {
        return DB::transaction(function () use ($copy, $referenceType, $referenceId, $userId, $meta) {
            $lockedTitle = Buku::whereKey($copy->title_id)->lockForUpdate()->firstOrFail();
            $lockedCopy  = BookCopy::whereKey($copy->id)->lockForUpdate()->firstOrFail();

            if (!CopyStatus::isBorrowable($lockedCopy->status)) {
                throw new DomainException(
                    "Eksemplar {$lockedCopy->barcode} tidak dapat dipinjam karena berstatus '" . CopyStatus::label($lockedCopy->status) . "'."
                );
            }

            $lockedCopy->update(['status' => CopyStatus::DIPINJAM]);

            $recorded = (int) $lockedTitle->stok_tercatat;
            $this->syncTitleStockColumns($lockedTitle, $recorded);

            return StockMutation::create([
                'title_id'       => $lockedTitle->id,
                'copy_id'        => $lockedCopy->id,
                'type'           => StockMutationType::PINJAM,
                'qty_delta'      => 0,
                'stok_before'    => $recorded,
                'stok_after'     => $recorded,
                'reference_type' => $referenceType,
                'reference_id'   => $referenceId,
                'occurred_at'    => now(),
                'user_id'        => $userId,
                'reason'         => null,
                'meta'           => array_merge($meta, ['barcode' => $lockedCopy->barcode]),
            ]);
        });
    }

    /**
     * Pengembalian eksemplar: memindahkan status dipinjam -> tersedia (atau rusak_perbaikan) TANPA mengubah stok_tercatat.
     */
    public function returnCopy(
        BookCopy $copy,
        string $referenceType,
        int $referenceId,
        string $targetStatus = CopyStatus::TERSEDIA,
        ?int $userId = null,
        ?string $reason = null,
        array $meta = []
    ): StockMutation {
        if (!in_array($targetStatus, [CopyStatus::TERSEDIA, CopyStatus::RUSAK_PERBAIKAN], true)) {
            throw new InvalidArgumentException("Status pengembalian tidak valid: {$targetStatus}. Untuk hilang/rusak berat gunakan retireCopy().");
        }

        return DB::transaction(function () use ($copy, $referenceType, $referenceId, $targetStatus, $userId, $reason, $meta) {
            $lockedTitle = Buku::whereKey($copy->title_id)->lockForUpdate()->firstOrFail();
            $lockedCopy  = BookCopy::whereKey($copy->id)->lockForUpdate()->firstOrFail();

            if ($lockedCopy->status !== CopyStatus::DIPINJAM) {
                throw new DomainException(
                    "Eksemplar {$lockedCopy->barcode} tidak sedang dipinjam (status saat ini: " . CopyStatus::label($lockedCopy->status) . ")."
                );
            }

            $lockedCopy->update([
                'status'    => $targetStatus,
                'condition' => $targetStatus === CopyStatus::RUSAK_PERBAIKAN ? 'rusak_ringan' : $lockedCopy->condition,
            ]);

            $recorded = (int) $lockedTitle->stok_tercatat;
            $this->syncTitleStockColumns($lockedTitle, $recorded);

            return StockMutation::create([
                'title_id'       => $lockedTitle->id,
                'copy_id'        => $lockedCopy->id,
                'type'           => StockMutationType::KEMBALI,
                'qty_delta'      => 0,
                'stok_before'    => $recorded,
                'stok_after'     => $recorded,
                'reference_type' => $referenceType,
                'reference_id'   => $referenceId,
                'occurred_at'    => now(),
                'user_id'        => $userId,
                'reason'         => $reason,
                'meta'           => array_merge($meta, [
                    'barcode'       => $lockedCopy->barcode,
                    'target_status' => $targetStatus,
                ]),
            ]);
        });
    }

    /**
     * Perpindahan antar status non-pinjam yang tetap berada di dalam stok_tercatat
     * (mis. tersedia <-> rusak_perbaikan atau tersedia <-> referensi).
     */
    public function changeNonLoanStatus(
        BookCopy $copy,
        string $targetStatus,
        ?int $userId = null,
        ?string $reason = null
    ): BookCopy {
        if (!in_array($targetStatus, [CopyStatus::TERSEDIA, CopyStatus::RUSAK_PERBAIKAN, CopyStatus::REFERENSI], true)) {
            throw new InvalidArgumentException("Status tujuan tidak valid untuk perubahan internal: {$targetStatus}");
        }

        return DB::transaction(function () use ($copy, $targetStatus, $userId, $reason) {
            $lockedTitle = Buku::whereKey($copy->title_id)->lockForUpdate()->firstOrFail();
            $lockedCopy  = BookCopy::whereKey($copy->id)->lockForUpdate()->firstOrFail();

            if (!CopyStatus::isRecorded($lockedCopy->status) || $lockedCopy->status === CopyStatus::DIPINJAM) {
                throw new DomainException("Eksemplar {$lockedCopy->barcode} sedang dipinjam atau sudah dikeluarkan permanen.");
            }

            $beforeStatus = $lockedCopy->status;
            $lockedCopy->update(['status' => $targetStatus]);
            $this->syncTitleStockColumns($lockedTitle, (int) $lockedTitle->stok_tercatat);

            $this->activityLogger->log(
                'stok.ubah_status_eksemplar',
                $lockedCopy,
                $reason ?: "Ubah status eksemplar {$lockedCopy->barcode}",
                ['status' => $beforeStatus],
                ['status' => $targetStatus],
                $userId
            );

            return $lockedCopy->fresh();
        });
    }

    /**
     * Pengeluaran permanen eksemplar (hilang / rusak berat / penyiangan): mengurangi stok_tercatat (-1) dengan alasan wajib.
     */
    public function retireCopy(
        BookCopy $copy,
        string $mutationType,
        string $reason,
        string $referenceType,
        int $referenceId,
        ?int $userId = null,
        ?string $idempotencyKey = null,
        array $meta = []
    ): StockMutation {
        $statusMap = [
            StockMutationType::HILANG     => CopyStatus::HILANG,
            StockMutationType::RUSAK      => CopyStatus::RUSAK_BERAT,
            StockMutationType::PENYIANGAN => CopyStatus::DISIANGI,
        ];

        if (!isset($statusMap[$mutationType])) {
            throw new InvalidArgumentException("Tipe pengeluaran permanen tidak valid: {$mutationType}");
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Pengeluaran permanen wajib menyertakan alasan.');
        }

        return DB::transaction(function () use ($copy, $mutationType, $statusMap, $reason, $referenceType, $referenceId, $userId, $idempotencyKey, $meta) {
            $lockedTitle = Buku::whereKey($copy->title_id)->lockForUpdate()->firstOrFail();
            $lockedCopy  = BookCopy::whereKey($copy->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = StockMutation::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            if (CopyStatus::isRetired($lockedCopy->status)) {
                throw new DomainException("Eksemplar {$lockedCopy->barcode} sudah berstatus keluar permanen ({$lockedCopy->status}).");
            }

            if ($mutationType === StockMutationType::PENYIANGAN && $lockedCopy->status === CopyStatus::DIPINJAM) {
                throw new DomainException("Eksemplar {$lockedCopy->barcode} sedang dipinjam sehingga tidak dapat disiangi.");
            }

            $before = (int) $lockedTitle->stok_tercatat;
            if ($before < 1) {
                throw new DomainException("Stok tercatat judul '{$lockedTitle->judul}' sudah 0.");
            }

            $previousStatus = $lockedCopy->status;
            $now = now();

            $lockedCopy->update([
                'status'         => $statusMap[$mutationType],
                'retired_at'     => $now,
                'retired_reason' => $reason,
            ]);

            $after = $before - 1;
            $this->syncTitleStockColumns($lockedTitle, $after);

            return StockMutation::create([
                'title_id'        => $lockedTitle->id,
                'copy_id'         => $lockedCopy->id,
                'type'            => $mutationType,
                'qty_delta'       => -1,
                'stok_before'     => $before,
                'stok_after'      => $after,
                'reference_type'  => $referenceType,
                'reference_id'    => $referenceId,
                'idempotency_key' => $idempotencyKey,
                'occurred_at'     => $now,
                'user_id'         => $userId,
                'reason'          => $reason,
                'meta'            => array_merge($meta, [
                    'barcode'         => $lockedCopy->barcode,
                    'previous_status' => $previousStatus,
                ]),
            ]);
        });
    }

    /**
     * Koreksi stok sah hasil audit/rekonsiliasi (hanya pengguna berizin stok.koreksi, wajib alasan).
     */
    public function reconcileStock(
        Buku $title,
        int $targetRecordedStock,
        string $reason,
        int $auditReferenceId,
        int $userId,
        ?string $idempotencyKey = null
    ): StockMutation {
        if ($targetRecordedStock < 0) {
            throw new InvalidArgumentException('Target stok tercatat tidak boleh negatif.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Koreksi stok wajib menyertakan alasan.');
        }

        return DB::transaction(function () use ($title, $targetRecordedStock, $reason, $auditReferenceId, $userId, $idempotencyKey) {
            $lockedTitle = Buku::whereKey($title->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = StockMutation::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $recordedCopies = BookCopy::where('title_id', $lockedTitle->id)
                ->whereIn('status', CopyStatus::recordedStatuses())
                ->lockForUpdate()
                ->orderByDesc('copy_number')
                ->get();

            $currentCopiesCount = $recordedCopies->count();
            $beforeRecorded     = (int) $lockedTitle->stok_tercatat;
            $deltaLedger        = $targetRecordedStock - $beforeRecorded;
            $deltaCopies        = $targetRecordedStock - $currentCopiesCount;

            if ($deltaLedger === 0 && $deltaCopies === 0) {
                throw new DomainException('Tidak ada selisih stok untuk dikoreksi.');
            }

            $affectedBarcodes = [];

            if ($deltaCopies > 0) {
                $created = $this->createCopies($lockedTitle, $deltaCopies, CopyStatus::TERSEDIA, null, null, now()->toDateString());
                $affectedBarcodes = array_map(fn ($c) => $c->barcode, $created);
            } elseif ($deltaCopies < 0) {
                $needToRetire = abs($deltaCopies);
                $retirable = $recordedCopies->filter(fn (BookCopy $c) => $c->status === CopyStatus::TERSEDIA)->take($needToRetire);

                if ($retirable->count() < $needToRetire) {
                    throw new DomainException(
                        "Koreksi stok ke {$targetRecordedStock} ditolak karena jumlah eksemplar yang sedang dipinjam/perbaikan melebihi target stok."
                    );
                }

                $now = now();
                foreach ($retirable as $copy) {
                    $copy->update([
                        'status'         => CopyStatus::DISIANGI,
                        'retired_at'     => $now,
                        'retired_reason' => 'Koreksi audit: ' . $reason,
                    ]);
                    $affectedBarcodes[] = $copy->barcode;
                }
            }

            $this->syncTitleStockColumns($lockedTitle, $targetRecordedStock);

            $mutation = StockMutation::create([
                'title_id'        => $lockedTitle->id,
                'copy_id'         => null,
                'type'            => StockMutationType::KOREKSI,
                'qty_delta'       => $deltaLedger,
                'stok_before'     => $beforeRecorded,
                'stok_after'      => $targetRecordedStock,
                'reference_type'  => 'stock_audit',
                'reference_id'    => $auditReferenceId,
                'idempotency_key' => $idempotencyKey,
                'occurred_at'     => now(),
                'user_id'         => $userId,
                'reason'          => $reason,
                'meta'            => [
                    'previous_copies_count' => $currentCopiesCount,
                    'affected_barcodes'     => $affectedBarcodes,
                ],
            ]);

            $this->activityLogger->log(
                'stok.koreksi',
                $lockedTitle,
                "Koreksi stok judul '{$lockedTitle->judul}': {$beforeRecorded} -> {$targetRecordedStock} ({$reason})",
                ['stok_tercatat' => $beforeRecorded, 'copies_recorded' => $currentCopiesCount],
                ['stok_tercatat' => $targetRecordedStock, 'mutation_id' => $mutation->id],
                $userId
            );

            return $mutation;
        });
    }

    /**
     * Verifikasi rumus kontrol stok (PRD Bagian 3.4) untuk 1 judul buku.
     */
    public function checkControlFormula(Buku $title): array
    {
        $fresh = $title->fresh();

        $mutationsByType = StockMutation::where('title_id', $fresh->id)
            ->groupBy('type')
            ->selectRaw('type, COALESCE(SUM(qty_delta), 0) as total_delta')
            ->pluck('total_delta', 'type')
            ->map(fn ($v) => (int) $v)
            ->all();

        $saldoAwal   = $mutationsByType[StockMutationType::SALDO_AWAL] ?? 0;
        $penerimaan  = $mutationsByType[StockMutationType::PENGADAAN] ?? 0;
        $pembatalan  = $mutationsByType[StockMutationType::PEMBATALAN_PENGADAAN] ?? 0; // bernilai negatif
        $hilang      = $mutationsByType[StockMutationType::HILANG] ?? 0;               // bernilai negatif
        $rusak       = $mutationsByType[StockMutationType::RUSAK] ?? 0;                // bernilai negatif
        $penyiangan  = $mutationsByType[StockMutationType::PENYIANGAN] ?? 0;           // bernilai negatif
        $koreksi     = $mutationsByType[StockMutationType::KOREKSI] ?? 0;              // +/-

        $pengeluaranPermanenAbs = abs($pembatalan) + abs($hilang) + abs($rusak) + abs($penyiangan);
        $ledgerBalance = $saldoAwal + $penerimaan - $pengeluaranPermanenAbs + $koreksi;

        $copiesByStatus = BookCopy::where('title_id', $fresh->id)
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as total')
            ->pluck('total', 'status')
            ->map(fn ($v) => (int) $v)
            ->all();

        $recordedBreakdown = [];
        $copiesRecordedSum = 0;
        foreach (CopyStatus::recordedStatuses() as $st) {
            $cnt = $copiesByStatus[$st] ?? 0;
            $recordedBreakdown[$st] = $cnt;
            $copiesRecordedSum += $cnt;
        }

        $stokTercatat = (int) $fresh->stok_tercatat;

        return [
            'is_balanced'           => ($stokTercatat === $ledgerBalance) && ($stokTercatat === $copiesRecordedSum),
            'stok_tercatat'         => $stokTercatat,
            'ledger_balance'        => $ledgerBalance,
            'copies_recorded_total' => $copiesRecordedSum,
            'formula_components'    => [
                'saldo_awal'           => $saldoAwal,
                'penerimaan_sah'       => $penerimaan,
                'pengeluaran_permanen' => $pengeluaranPermanenAbs,
                'koreksi_sah'          => $koreksi,
            ],
            'copies_by_status'      => $copiesByStatus,
            'recorded_breakdown'    => $recordedBreakdown,
            'discrepancy_ledger'    => $stokTercatat - $ledgerBalance,
            'discrepancy_copies'    => $stokTercatat - $copiesRecordedSum,
        ];
    }

    /**
     * Buat sejumlah eksemplar baru dengan nomor urut & barcode unik terjamin.
     *
     * @return array<int, BookCopy>
     */
    protected function createCopies(
        Buku $lockedTitle,
        int $qty,
        string $status,
        ?int $invoiceId,
        ?int $invoiceLineId,
        string $receivedDate
    ): array {
        $maxCopyNumber = (int) BookCopy::where('title_id', $lockedTitle->id)->max('copy_number');
        $prefixType    = $lockedTitle->collection_type === CollectionType::PAKET ? 'PKT' : 'BCN';
        $year          = substr($receivedDate, 0, 4) ?: now()->format('Y');

        $created = [];
        for ($i = 1; $i <= $qty; $i++) {
            $copyNo  = $maxCopyNumber + $i;
            $barcode = sprintf('%s-%s-%05d-%03d', $prefixType, $year, $lockedTitle->id, $copyNo);

            while (BookCopy::where('barcode', $barcode)->exists()) {
                $copyNo++;
                $barcode = sprintf('%s-%s-%05d-%03d', $prefixType, $year, $lockedTitle->id, $copyNo);
            }

            $created[] = BookCopy::create([
                'title_id'               => $lockedTitle->id,
                'barcode'                => $barcode,
                'copy_number'            => $copyNo,
                'status'                 => $status,
                'condition'              => 'baik',
                'source_invoice_id'      => $invoiceId,
                'source_invoice_line_id' => $invoiceLineId,
                'received_at'            => $receivedDate,
            ]);
        }

        return $created;
    }

    /**
     * Sinkronkan stok_tercatat serta kolom legacy (stok = tersedia, status = Tersedia/Dipinjam)
     * tanpa memicu hook duplikasi saving() di model Buku.
     */
    protected function syncTitleStockColumns(Buku $lockedTitle, int $stokTercatat): void
    {
        $availableCount = BookCopy::where('title_id', $lockedTitle->id)
            ->where('status', CopyStatus::TERSEDIA)
            ->count();

        $legacyStatus = ($availableCount > 0 || $stokTercatat === 0) ? 'Tersedia' : 'Dipinjam';

        Buku::whereKey($lockedTitle->id)->update([
            'stok_tercatat' => $stokTercatat,
            'stok'          => $availableCount,
            'status'        => $legacyStatus,
            'updated_at'    => now(),
        ]);

        $lockedTitle->stok_tercatat = $stokTercatat;
        $lockedTitle->stok          = $availableCount;
        $lockedTitle->status        = $legacyStatus;
    }
}
