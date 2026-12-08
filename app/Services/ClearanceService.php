<?php

namespace App\Services;

use App\Enums\CollectionType;
use App\Models\AcademicYear;
use App\Models\ClearanceCertificate;
use App\Models\Denda;
use App\Models\Siswa;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClearanceService
{
    public const BULAN_INDO = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public const BULAN_ROMAWI = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
        7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];

    public function __construct(
        protected LibrarySettingService $settings,
        protected ActivityLogger $activityLogger
    ) {
    }

    /**
     * Periksa kewajiban untuk banyak siswa sekaligus tanpa N+1:
     * 1) Pinjaman buku bacaan aktif
     * 2) Pinjaman buku paket belum kembali
     * 3) Denda belum lunas
     *
     * @param array<int, int> $siswaIds
     * @return array<int, array{
     *   is_clear: bool,
     *   reading_loans: array,
     *   textbook_loans: array,
     *   unpaid_fines_count: int,
     *   unpaid_fines_total: float,
     *   reasons: array<int, string>
     * }>
     */
    public function checkObligationsForMany(array $siswaIds): array
    {
        $result = [];
        foreach ($siswaIds as $id) {
            $result[(int) $id] = [
                'is_clear'           => true,
                'reading_loans'      => [],
                'textbook_loans'     => [],
                'unpaid_fines_count' => 0,
                'unpaid_fines_total' => 0.0,
                'reasons'            => [],
            ];
        }

        if (empty($siswaIds)) {
            return $result;
        }

        $hasCollectionType = Schema::hasColumn('buku', 'collection_type');
        $hasTextbookTable  = Schema::hasTable('textbook_loans');

        foreach (array_chunk(array_values(array_unique(array_map('intval', $siswaIds))), 400) as $chunk) {
            // 1. Pinjaman di detail_peminjaman (bacaan & fallback paket lama)
            $legacyLoans = DB::table('detail_peminjaman as d')
                ->join('peminjaman as p', 'p.id', '=', 'd.id_peminjaman')
                ->join('buku as b', 'b.id', '=', 'd.buku_id')
                ->whereIn('p.siswa_id', $chunk)
                ->where('d.status', 'Dipinjam')
                ->select([
                    'p.id as peminjaman_id',
                    'p.siswa_id',
                    'b.judul',
                    'd.qty',
                    'p.tanggal_pinjam',
                    'p.tanggal_kembali as due_date',
                    $hasCollectionType ? 'b.collection_type' : DB::raw("'bacaan' as collection_type"),
                ])
                ->orderBy('p.tanggal_kembali')
                ->get();

            foreach ($legacyLoans as $loan) {
                $sid = (int) $loan->siswa_id;
                $entry = [
                    'loan_id'  => (int) $loan->peminjaman_id,
                    'judul'    => $loan->judul,
                    'qty'      => (int) $loan->qty,
                    'due_date' => $loan->due_date,
                ];
                if ($loan->collection_type === CollectionType::PAKET) {
                    $result[$sid]['textbook_loans'][] = $entry;
                } else {
                    $result[$sid]['reading_loans'][] = $entry;
                }
            }

            // 2. Pinjaman di tabel textbook_loans (Fase 4+)
            if ($hasTextbookTable) {
                $tbLoans = DB::table('textbook_loans as tl')
                    ->join('buku as b', 'b.id', '=', 'tl.buku_id')
                    ->join('book_copies as bc', 'bc.id', '=', 'tl.book_copy_id')
                    ->whereIn('tl.siswa_id', $chunk)
                    ->whereIn('tl.status', ['dipinjam', 'diperpanjang'])
                    ->select([
                        'tl.id as loan_id',
                        'tl.siswa_id',
                        'b.judul',
                        'bc.barcode',
                        'tl.due_date',
                    ])
                    ->get();

                foreach ($tbLoans as $tl) {
                    $sid = (int) $tl->siswa_id;
                    $result[$sid]['textbook_loans'][] = [
                        'loan_id'  => (int) $tl->loan_id,
                        'judul'    => $tl->judul . ' [' . $tl->barcode . ']',
                        'qty'      => 1,
                        'due_date' => $tl->due_date,
                    ];
                }
            }

            // 3. Denda belum lunas (unpaid)
            $fines = DB::table('denda')
                ->whereIn('siswa_id', $chunk)
                ->where('status', Denda::UNPAID)
                ->where('total_denda', '>', 0)
                ->groupBy('siswa_id')
                ->selectRaw('siswa_id, COUNT(*) as n, COALESCE(SUM(total_denda), 0) as total')
                ->get();

            foreach ($fines as $f) {
                $sid = (int) $f->siswa_id;
                $result[$sid]['unpaid_fines_count'] = (int) $f->n;
                $result[$sid]['unpaid_fines_total'] = (float) $f->total;
            }
        }

        // Susun status akhir & daftar alasan ringkas Bahasa Indonesia
        foreach ($result as $sid => &$row) {
            $reasons = [];
            if (!empty($row['reading_loans'])) {
                $qtySum = array_sum(array_column($row['reading_loans'], 'qty'));
                $reasons[] = "{$qtySum} buku bacaan belum dikembalikan";
            }
            if (!empty($row['textbook_loans'])) {
                $qtySum = array_sum(array_column($row['textbook_loans'], 'qty'));
                $reasons[] = "{$qtySum} buku paket belum dikembalikan";
            }
            if ($row['unpaid_fines_count'] > 0) {
                $reasons[] = 'Denda belum lunas Rp ' . number_format($row['unpaid_fines_total'], 0, ',', '.');
            }

            $row['reasons']  = $reasons;
            $row['is_clear'] = empty($reasons);
        }

        return $result;
    }

    public function checkObligations(Siswa $siswa): array
    {
        return $this->checkObligationsForMany([$siswa->id])[$siswa->id];
    }

    /**
     * Terbitkan (atau ambil surat aktif hari/tahun ajaran ini secara idempoten) untuk 1 siswa.
     * Menolak penerbitan bila masih ada tanggungan dan pengaturan clearance_block_if_unsettled = true.
     */
    public function issueCertificate(Siswa $siswa, int $userId, ?string $notes = null): ClearanceCertificate
    {
        $obligations = $this->checkObligations($siswa);
        $blockUnsettled = $this->settings->getBool('clearance_block_if_unsettled', true);

        if (!$obligations['is_clear'] && $blockUnsettled) {
            throw new DomainException(
                "Siswa {$siswa->nama} belum bebas pustaka: " . implode(', ', $obligations['reasons']) . '.'
            );
        }

        $targetStatus = $obligations['is_clear'] ? 'valid' : 'draft_unsettled';
        $activeYear   = AcademicYear::active();

        return DB::transaction(function () use ($siswa, $userId, $notes, $obligations, $targetStatus, $activeYear) {
            // Jika sudah ada surat valid pada tahun ajaran yang sama & status tetap sama, gunakan ulang (idempoten)
            $existingQuery = ClearanceCertificate::where('siswa_id', $siswa->id)
                ->where('status', $targetStatus)
                ->lockForUpdate();

            if ($activeYear) {
                $existingQuery->where('academic_year_id', $activeYear->id);
            } else {
                $existingQuery->whereDate('issued_at', today());
            }

            $existing = $existingQuery->latest('id')->first();
            if ($existing) {
                return $existing;
            }

            $now    = Carbon::now();
            $number = $this->generateNextCertificateNumber($now);

            $cert = ClearanceCertificate::create([
                'siswa_id'            => $siswa->id,
                'academic_year_id'    => $activeYear ? $activeYear->id : null,
                'certificate_number'  => $number,
                'status'              => $targetStatus,
                'obligation_snapshot' => $obligations,
                'issued_at'           => $now,
                'issued_by'           => $userId,
                'notes'               => $notes ?: ($targetStatus === 'valid'
                    ? 'Surat Keterangan Bebas Pustaka diterbitkan'
                    : 'Draf Bersyarat (Masih Memiliki Tanggungan)'),
            ]);

            // Jaga sinkronisasi ke siswa_status_log lama agar histori lama tetap konsisten
            if (Schema::hasTable('siswa_status_log')) {
                DB::table('siswa_status_log')->insert([
                    'siswa_id'    => $siswa->id,
                    'batch_id'    => null,
                    'tipe'        => 'bebas_pustaka',
                    'dari_kelas'  => $siswa->kelas,
                    'ke_kelas'    => $siswa->kelas,
                    'dari_status' => $siswa->status ?: 'active',
                    'ke_status'   => $siswa->status ?: 'active',
                    'alasan'      => $cert->notes,
                    'nomor_surat' => $cert->certificate_number,
                    'user_id'     => $userId,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            $this->activityLogger->log(
                'bebas_perpus.terbitkan',
                $cert,
                "Menerbitkan surat bebas pustaka {$cert->certificate_number} untuk {$siswa->nama}",
                null,
                [
                    'siswa_id'           => $siswa->id,
                    'nisn'               => $siswa->nisn,
                    'certificate_number' => $cert->certificate_number,
                    'status'             => $cert->status,
                ],
                $userId
            );

            return $cert;
        });
    }

    /**
     * Data konfigurasi kop & penanda tangan surat dari LibrarySettingService (fallback ke config/laporan.php).
     */
    public function letterConfig(): array
    {
        $fallback = config('laporan', []);
        $logoRel  = (string) $this->settings->get('school_logo_path', $fallback['logo'] ?? 'assets/oneui/media/favicons/logo_sman1citeurep.png');
        $stampRel = (string) $this->settings->get('head_librarian_stamp_path', '');

        $resolveFile = function (string $rel): ?string {
            if ($rel === '') {
                return null;
            }
            foreach ([
                storage_path('app/private/' . ltrim($rel, '/\\')),
                storage_path('app/public/' . ltrim($rel, '/\\')),
                public_path(ltrim($rel, '/\\')),
            ] as $p) {
                if (is_file($p)) {
                    return $p;
                }
            }
            return null;
        };

        $librarianName = trim((string) $this->settings->get('head_librarian_name', ''));
        $librarianNip  = trim((string) $this->settings->get('head_librarian_nip', ''));
        $principalName = trim((string) $this->settings->get('principal_name', ''));
        $principalNip  = trim((string) $this->settings->get('principal_nip', ''));

        return [
            'pemerintah' => (string) $this->settings->get('school_government', $fallback['pemerintah'] ?? 'PEMERINTAH PROVINSI JAWA BARAT'),
            'dinas'      => (string) $this->settings->get('school_department', $fallback['dinas'] ?? 'DINAS PENDIDIKAN'),
            'sekolah'    => (string) $this->settings->get('school_name', $fallback['sekolah'] ?? 'SMA NEGERI 1 CITEUREUP'),
            'alamat'     => (string) $this->settings->get('school_address', $fallback['alamat'] ?? ''),
            'kontak'     => (string) $this->settings->get('school_contact', $fallback['kontak'] ?? ''),
            'kota'       => (string) $this->settings->get('school_city', $fallback['kota'] ?? 'Citeureup'),
            'logo_file'  => $resolveFile($logoRel),
            'logo_url'   => is_file(public_path($logoRel)) ? asset($logoRel) : null,
            'stamp_file' => $resolveFile($stampRel),
            'kepala_sekolah' => [
                'jabatan' => 'Kepala Sekolah',
                'nama'    => $principalName !== '' ? $principalName : ($fallback['kepala_sekolah']['nama'] ?? '................................'),
                'nip'     => $principalNip !== '' ? $principalNip : ($fallback['kepala_sekolah']['nip'] ?? '................................'),
            ],
            'pustakawan' => [
                'jabatan' => 'Kepala Perpustakaan',
                'nama'    => $librarianName !== '' ? $librarianName : ($fallback['pustakawan']['nama'] ?? '................................'),
                'nip'     => $librarianNip !== '' ? $librarianNip : ($fallback['pustakawan']['nip'] ?? '................................'),
            ],
        ];
    }

    protected function generateNextCertificateNumber(Carbon $date): string
    {
        $year    = (int) $date->year;
        $pattern = (string) $this->settings->get('clearance_number_pattern', '{NNN}/BP/PERPUS/{ROMAWI}/{YYYY}');

        // Hitung nomor urut tahun berjalan secara atomik
        $countThisYear = ClearanceCertificate::whereYear('issued_at', $year)
            ->lockForUpdate()
            ->count();

        $seq = $countThisYear + 1;

        do {
            $nnn = str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $candidate = strtr($pattern, [
                '{NNN}'    => $nnn,
                '{ROMAWI}' => self::BULAN_ROMAWI[(int) $date->month],
                '{MM}'     => $date->format('m'),
                '{YYYY}'   => (string) $year,
            ]);
            $exists = ClearanceCertificate::where('certificate_number', $candidate)->exists();
            if ($exists) {
                $seq++;
            }
        } while ($exists);

        return $candidate;
    }
}
