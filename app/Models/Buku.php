<?php

namespace App\Models;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Buku extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'buku';

    protected $fillable = [
        'no_barcode',
        'kode_buku',
        'isbn',
        'judul',
        'pengarang',
        'penerbit',
        'tahun_terbit',
        'lokasi_rak',
        'kategori_id',
        'type',
        'collection_type',
        'mapel',
        'kelas_sasaran',
        'stok',
        'stok_tercatat',
        'status',
    ];

    protected $casts = [
        'stok'          => 'integer',
        'stok_tercatat' => 'integer',
    ];

    public function peminjaman()
    {
        return $this->hasMany(DetailPeminjaman::class, 'buku_id');
    }

    public function kategori()
    {
        return $this->belongsTo(KategoriBuku::class, 'kategori_id');
    }

    public function fakturDetails()
    {
        return $this->hasMany(FakturPembelianDetail::class, 'buku_id');
    }

    public function copies()
    {
        return $this->hasMany(BookCopy::class, 'title_id');
    }

    public function recordedCopies()
    {
        return $this->hasMany(BookCopy::class, 'title_id')->whereIn('status', CopyStatus::recordedStatuses());
    }

    public function availableCopies()
    {
        return $this->hasMany(BookCopy::class, 'title_id')->where('status', CopyStatus::TERSEDIA);
    }

    public function stockMutations()
    {
        return $this->hasMany(StockMutation::class, 'title_id');
    }

    public function scopeBacaan($query)
    {
        return $query->where('buku.collection_type', CollectionType::BACAAN);
    }

    public function scopePaket($query)
    {
        return $query->where('buku.collection_type', CollectionType::PAKET);
    }

    /** Kode inventaris berikutnya, format BK-{tahun}-{urut 3 digit}, mis. BK-2026-001 */
    public static function kodeBerikutnya(?int $tahun = null): string
    {
        $tahun ??= now()->year;
        $prefix = "BK-{$tahun}-";

        $terakhir = static::withTrashed()
            ->where('kode_buku', 'like', $prefix . '%')
            ->orderByRaw('LENGTH(kode_buku) DESC')
            ->orderByDesc('kode_buku')
            ->value('kode_buku');

        $urut = $terakhir ? ((int) substr($terakhir, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $urut, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Tambahkan kolom harga_beli_terakhir & sumber_dana_terakhir (dari faktur terbaru buku ini).
     */
    public function scopeDenganPengadaanTerakhir($query)
    {
        $terakhir = fn (string $kolom) => FakturPembelianDetail::query()
            ->join('faktur_pembelian as f', 'f.id', '=', 'faktur_pembelian_detail.faktur_id')
            ->whereColumn('faktur_pembelian_detail.buku_id', 'buku.id')
            ->orderByDesc('f.tanggal')
            ->orderByDesc('f.id')
            ->limit(1)
            ->select($kolom);

        return $query->select('buku.*')->addSelect([
            'harga_beli_terakhir'  => $terakhir('faktur_pembelian_detail.harga'),
            'sumber_dana_terakhir' => $terakhir('f.sumber_dana'),
        ]);
    }

    /** Filter katalog (dipakai index & export): pencarian teks + kategori ("none" = belum dikategorikan) */
    public function scopeFilterKatalog($query, $q = null, $kategori = null)
    {
        $q = trim((string) $q);

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('buku.judul', 'like', "%{$q}%")
                  ->orWhere('buku.isbn', 'like', "%{$q}%")
                  ->orWhere('buku.pengarang', 'like', "%{$q}%")
                  ->orWhere('buku.penerbit', 'like', "%{$q}%")
                  ->orWhere('buku.no_barcode', 'like', "%{$q}%")
                  ->orWhere('buku.kode_buku', 'like', "%{$q}%");
            });
        }

        if ($kategori !== null && $kategori !== '') {
            $kategori === 'none'
                ? $query->whereNull('buku.kategori_id')
                : $query->where('buku.kategori_id', $kategori);
        }

        return $query;
    }

    protected static function booted()
    {
        static::creating(function (self $model) {
            if (empty($model->collection_type)) {
                $model->collection_type = CollectionType::BACAAN;
            }
            if ($model->stok_tercatat === null) {
                $model->stok_tercatat = max(0, (int) ($model->stok ?? 0));
            }
        });

        static::created(function (self $book) {
            if (empty($book->no_barcode) || $book->no_barcode === 'temp') {
                $barcode = generateEAN13($book->id);
                static::withoutEvents(function () use ($book, $barcode) {
                    $book->update(['no_barcode' => $barcode]);
                });
                $book->no_barcode = $barcode;
            }
        });

        static::saving(function (self $model) {
            $exists = self::where('judul', $model->judul)
                ->where('pengarang', $model->pengarang)
                ->where('collection_type', $model->collection_type ?: CollectionType::BACAAN)
                ->when($model->exists, fn ($q) => $q->where('id', '!=', $model->id))
                ->exists();

            if ($exists) {
                throw new \Exception("Buku dengan judul '{$model->judul}' dan pengarang '{$model->pengarang}' sudah ada pada koleksi ini.");
            }
        });
    }
}
