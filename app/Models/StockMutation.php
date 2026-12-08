<?php

namespace App\Models;

use App\Enums\StockMutationType;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

class StockMutation extends Model
{
    protected $table = 'stock_mutations';

    public $timestamps = false;

    protected $fillable = [
        'title_id',
        'copy_id',
        'type',
        'qty_delta',
        'stok_before',
        'stok_after',
        'reference_type',
        'reference_id',
        'idempotency_key',
        'occurred_at',
        'user_id',
        'reason',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'qty_delta'   => 'integer',
        'stok_before' => 'integer',
        'stok_after'  => 'integer',
        'occurred_at' => 'datetime',
        'created_at'  => 'datetime',
        'meta'        => 'array',
    ];

    protected static function booted()
    {
        static::creating(function (self $mutation) {
            if (!in_array($mutation->type, StockMutationType::values(), true)) {
                throw new InvalidArgumentException("Tipe mutasi stok tidak valid: {$mutation->type}");
            }

            if (trim((string) $mutation->reference_type) === '' || $mutation->reference_id === null) {
                throw new InvalidArgumentException('Setiap mutasi stok wajib memiliki reference_type dan reference_id.');
            }

            if (StockMutationType::requiresReason($mutation->type) && trim((string) $mutation->reason) === '') {
                throw new InvalidArgumentException("Mutasi tipe '{$mutation->type}' wajib menyertakan alasan.");
            }

            if (StockMutationType::isCirculationMove($mutation->type) && (int) $mutation->qty_delta !== 0) {
                throw new InvalidArgumentException('Mutasi sirkulasi (pinjam/kembali) tidak boleh mengubah stok tercatat (qty_delta harus 0).');
            }

            $mutation->occurred_at = $mutation->occurred_at ?: now();
            $mutation->created_at  = $mutation->created_at ?: now();
        });

        static::updating(function () {
            throw new LogicException('Ledger mutasi stok bersifat append-only dan tidak boleh diubah. Gunakan transaksi pembalik.');
        });

        static::deleting(function () {
            throw new LogicException('Ledger mutasi stok bersifat append-only dan tidak boleh dihapus. Gunakan transaksi pembalik.');
        });
    }

    public function title()
    {
        return $this->belongsTo(Buku::class, 'title_id');
    }

    public function copy()
    {
        return $this->belongsTo(BookCopy::class, 'copy_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
