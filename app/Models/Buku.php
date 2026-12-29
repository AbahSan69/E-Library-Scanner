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
        'sub_kategori',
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

    public function damageLogs()
    {
        return $this->hasMany(BookDamageLog::class, 'buku_id');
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

    /** Filter katalog (dipakai index & export): pencarian teks + kategori + kondisi */
    public function scopeFilterKatalog($query, $q = null, $kategori = null, $kondisi = null)
    {
        $q = trim((string) $q);

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('buku.judul', 'like', "%{$q}%")
                  ->orWhere('buku.isbn', 'like', "%{$q}%")
                  ->orWhere('buku.pengarang', 'like', "%{$q}%")
                  ->orWhere('buku.penerbit', 'like', "%{$q}%")
                  ->orWhere('buku.no_barcode', 'like', "%{$q}%")
                  ->orWhere('buku.kode_buku', 'like', "%{$q}%")
                  ->orWhere('buku.sub_kategori', 'like', "%{$q}%");
            });
        }

        if ($kategori !== null && $kategori !== '') {
            if ($kategori === 'none') {
                $query->whereNull('buku.kategori_id');
            } elseif (in_array($kategori, CollectionType::values(), true)) {
                $query->where('buku.collection_type', $kategori);
            } else {
                $query->where('buku.kategori_id', $kategori);
            }
        }

        if ($kondisi === 'rusak') {
            $query->whereHas('copies', fn ($c) => $c->whereIn('status', [
                CopyStatus::RUSAK_PERBAIKAN,
                CopyStatus::RUSAK_BERAT,
            ]));
        } elseif ($kondisi === 'baik') {
            $query->whereDoesntHave('copies', fn ($c) => $c->whereIn('status', [
                CopyStatus::RUSAK_PERBAIKAN,
                CopyStatus::RUSAK_BERAT,
            ]));
        }

        return $query;
    }

    /**
     * Sinkronkan kategori_id dan collection_type agar selalu konsisten.
     * Hanya ada 2 kategori resmi: "Buku Bacaan" (bacaan) dan "Buku Paket" (paket).
     */
    public static function resolveCategorySync(?int $kategoriId, ?string $collectionType): array
    {
        $paketId  = KategoriBuku::where('nama', 'Buku Paket')->value('id');
        $bacaanId = KategoriBuku::where('nama', 'Buku Bacaan')->value('id');

        if ($kategoriId && $paketId && (int) $kategoriId === (int) $paketId) {
            return ['kategori_id' => $paketId, 'collection_type' => CollectionType::PAKET];
        }
        if ($kategoriId && $bacaanId && (int) $kategoriId === (int) $bacaanId) {
            return ['kategori_id' => $bacaanId, 'collection_type' => CollectionType::BACAAN];
        }

        if ($collectionType === CollectionType::PAKET) {
            return ['kategori_id' => $paketId ?: $kategoriId, 'collection_type' => CollectionType::PAKET];
        }

        return ['kategori_id' => $bacaanId ?: $kategoriId, 'collection_type' => CollectionType::BACAAN];
    }

    protected static function booted()
    {
        static::creating(function (self $model) {
            $synced = self::resolveCategorySync(
                $model->kategori_id ? (int) $model->kategori_id : null,
                $model->collection_type
            );
            $model->kategori_id     = $synced['kategori_id'];
            $model->collection_type = $synced['collection_type'];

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
