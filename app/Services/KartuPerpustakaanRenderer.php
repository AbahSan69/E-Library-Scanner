<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Siswa;

/**
 * Renderer kartu anggota perpustakaan (PNG, ukuran CR80 @ 300 dpi = 1012 x 638 px).
 *
 * Memuat: logo & nama sekolah (dari Pengaturan Perpus), foto siswa (opsional),
 * nama lengkap, NIS/NISN, kelas, tahun ajaran aktif, serta barcode Code128 + teks kode
 * dengan quiet zone putih lebar agar terbaca scanner USB maupun kamera.
 */
class KartuPerpustakaanRenderer
{
    public const W  = 1012;
    public const H  = 638;
    public const SS = 2;
    public const M  = 44;

    private string $fontReg;
    private string $fontSemi;
    private string $fontBold;
    private ?string $logoPath;
    private string $sekolah;
    private string $tahunAjaran;
    private $barcode;

    public function __construct(
        ?string $fontDir = null,
        ?string $logoPath = null,
        ?string $sekolah = null,
        ?callable $barcode = null,
        ?string $tahunAjaran = null
    ) {
        $this->resolveFonts($fontDir);

        /** @var LibrarySettingService|null $settings */
        $settings = app()->bound(LibrarySettingService::class) ? app(LibrarySettingService::class) : null;

        if ($logoPath !== null) {
            $this->logoPath = $logoPath;
        } else {
            $relLogo = $settings ? (string) $settings->get('school_logo_path', 'assets/oneui/media/favicons/logo_sman1citeurep.png') : 'assets/oneui/media/favicons/logo_sman1citeurep.png';
            $this->logoPath = $this->resolveAssetPath($relLogo);
        }

        $this->sekolah = $sekolah ?: ($settings ? (string) $settings->get('school_name', 'SMAN 1 CITEUREUP') : 'SMAN 1 CITEUREUP');

        if ($tahunAjaran !== null) {
            $this->tahunAjaran = $tahunAjaran;
        } else {
            $activeYear = null;
            try {
                $activeYear = AcademicYear::active();
            } catch (\Throwable $e) {
                $activeYear = null;
            }
            $this->tahunAjaran = $activeYear ? $activeYear->name : (now()->format('Y') . '/' . (now()->year + 1));
        }

        $this->barcode = $barcode ?: function (string $kode, int $w, int $h) {
            return (new \Milon\Barcode\DNS1D())->getBarcodePNG($kode, 'C128', $w, $h, [0, 0, 0], false);
        };
    }

    private function resolveAssetPath(string $path): ?string
    {
        if ($path === '') {
            return null;
        }
        if (is_file($path)) {
            return $path;
        }
        $candidates = array_filter([
            function_exists('storage_path') ? storage_path('app/private/' . ltrim($path, '/\\')) : null,
            function_exists('storage_path') ? storage_path('app/public/' . ltrim($path, '/\\')) : null,
            function_exists('public_path') ? public_path(ltrim($path, '/\\')) : null,
        ]);
        foreach ($candidates as $c) {
            if (is_file($c)) {
                return $c;
            }
        }
        return null;
    }

    private function resolveFonts(?string $fontDir): void
    {
        $dirs = $fontDir ? [$fontDir] : array_filter([
            function_exists('resource_path') ? resource_path('fonts') : null,
            function_exists('storage_path') ? storage_path('fonts') : null,
            function_exists('public_path') ? public_path('fonts') : null,
            __DIR__ . '/fonts',
        ]);

        $files = [];
        foreach ($dirs as $d) {
            foreach ((array) glob(rtrim($d, '/\\') . '/*') as $f) {
                if (is_file($f) && preg_match('/\.ttf$/i', $f) && realpath($f)) {
                    $files[] = realpath($f);
                }
            }
        }

        if (!$files) {
            throw new \RuntimeException(
                'Font kartu (.ttf) tidak ditemukan di: ' . implode(' | ', $dirs)
            );
        }

        $pick = function (callable $cocok) use ($files) {
            foreach ($files as $f) {
                if ($cocok(strtolower(basename($f)))) {
                    return $f;
                }
            }
            return null;
        };

        $reg  = $pick(fn ($n) => strpos($n, 'regular') !== false);
        $semi = $pick(fn ($n) => strpos($n, 'semibold') !== false || strpos($n, 'semi-bold') !== false || strpos($n, 'medium') !== false);
        $bold = $pick(fn ($n) => strpos($n, 'bold') !== false && strpos($n, 'semi') === false && strpos($n, 'extra') === false);

        $any = $files[0];
        $this->fontReg  = $reg ?: $any;
        $this->fontBold = $bold ?: ($semi ?: $any);
        $this->fontSemi = $semi ?: $this->fontBold;
    }

    public function png($siswa): string
    {
        $W = self::W;
        $H = self::H;
        $S = self::SS;
        $M = self::M;

        $nama      = trim((string) $siswa->nama);
        $nis       = trim((string) ($siswa->nis ?? ''));
        $nisn      = trim((string) ($siswa->nisn ?? ''));
        $kelas     = trim((string) ($siswa->kelas ?? '-')) ?: '-';
        $kodeKartu = $siswa instanceof Siswa
            ? $siswa->kode_kartu
            : trim((string) ($siswa->barcode ?? ($nis ? 'SIS-' . $nis : 'SIS-' . $nisn)));

        $photoW = 148;
        $photoH = 172;
        $photoX = $W - $M - $photoW;
        $photoY = 178;

        $textAreaMaxW = $photoX - $M - 28;
        [$namaTxt, $namaSize] = $this->fitText($nama, $this->fontBold, 34, 20, $textAreaMaxW);

        $pillAtas  = 'TA ' . $this->tahunAjaran;
        $pillAtasW = $this->textWidth(13, $this->fontSemi, $pillAtas, 1) + 48;

        /* ---------- Tahap 1: Kanvas 2x untuk bentuk halus ---------- */
        $big = imagecreatetruecolor($W * $S, $H * $S);
        imagealphablending($big, true);

        $grad = $this->gradient();
        imagecopyresampled($big, $grad, 0, 0, 0, 0, $W * $S, $H * $S, imagesx($grad), imagesy($grad));
        imagedestroy($grad);

        $c1 = imagecolorallocatealpha($big, 255, 255, 255, 116);
        $c2 = imagecolorallocatealpha($big, 255, 255, 255, 120);
        $c3 = imagecolorallocatealpha($big, 34, 211, 238, 108);
        imagefilledellipse($big, ($W - 70) * $S, 40 * $S, 520 * $S, 520 * $S, $c1);
        imagefilledellipse($big, 20 * $S, ($H + 30) * $S, 460 * $S, 460 * $S, $c2);
        imagefilledellipse($big, ($W - 260) * $S, ($H - 40) * $S, 200 * $S, 200 * $S, $c3);

        $white = imagecolorallocate($big, 255, 255, 255);
        $logoCx = $M + 48;
        $logoCy = $M + 48;
        $logoR  = 48;
        imagefilledellipse($big, $logoCx * $S, $logoCy * $S, $logoR * 2 * $S, $logoR * 2 * $S, $white);

        // Pill Tahun Ajaran kanan atas
        $pillGlass = imagecolorallocate($big, 29, 98, 224);
        $px2 = $W - $M;
        $px1 = $px2 - $pillAtasW;
        $py1 = $M + 18;
        $py2 = $py1 + 44;
        $this->roundRect($big, $px1 * $S, $py1 * $S, $px2 * $S, $py2 * $S, 22 * $S, $pillGlass);

        // Garis aksen emas
        $amber = imagecolorallocate($big, 251, 191, 36);
        $this->roundRect($big, $M * $S, 168 * $S, ($M + 84) * $S, 175 * $S, 4 * $S, $amber);

        // Bingkai foto kanan tengah
        $frameBg = imagecolorallocate($big, 241, 245, 249);
        $this->roundRect($big, ($photoX - 4) * $S, ($photoY - 4) * $S, ($photoX + $photoW + 4) * $S, ($photoY + $photoH + 4) * $S, 20 * $S, $white);
        $this->roundRect($big, $photoX * $S, $photoY * $S, ($photoX + $photoW) * $S, ($photoY + $photoH) * $S, 16 * $S, $frameBg);

        // Panel barcode putih bersih dengan quiet zone luas
        $panelY1 = 374;
        $panelY2 = $H - 36;
        $this->roundRect($big, $M * $S, $panelY1 * $S, ($W - $M) * $S, $panelY2 * $S, 26 * $S, $white);

        /* ---------- Tahap 2: Downsample ke 1x ---------- */
        $img = imagecreatetruecolor($W, $H);
        imagealphablending($img, true);
        imagecopyresampled($img, $big, 0, 0, 0, 0, $W, $H, $W * $S, $H * $S);
        imagedestroy($big);

        /* ---------- Tahap 3: Logo, Foto, Teks, & Barcode Tajam ---------- */
        $this->pasteLogo($img, $logoCx, $logoCy, 74);

        $cLight = imagecolorallocate($img, 186, 230, 253);
        $cWhite = imagecolorallocate($img, 255, 255, 255);
        $cDark  = imagecolorallocate($img, 15, 23, 42);
        $cSlate = imagecolorallocate($img, 71, 85, 105);

        $tx = $M + $logoR * 2 + 20;
        $this->text($img, 13, $tx, $logoCy - 10, $cLight, $this->fontSemi, 'KARTU ANGGOTA PERPUSTAKAAN', 2);
        [$sekolahTxt, $sekolahSize] = $this->fitText(mb_strtoupper($this->sekolah), $this->fontBold, 22, 15, $px1 - $tx - 18);
        $this->text($img, $sekolahSize, $tx, $logoCy + 24, $cWhite, $this->fontBold, $sekolahTxt);

        // Pill Tahun Ajaran
        $this->textCentered($img, 13, ($px1 + $px2) / 2, ($py1 + $py2) / 2 + 6, $cWhite, $this->fontSemi, $pillAtas, 1);

        // Nama Siswa
        $this->text($img, $namaSize, $M, 228, $cWhite, $this->fontBold, $namaTxt);

        // Identitas NIS / NISN & Kelas
        $idParts = [];
        if ($nis !== '') {
            $idParts[] = 'NIS: ' . $nis;
        }
        if ($nisn !== '') {
            $idParts[] = 'NISN: ' . $nisn;
        }
        $idLine = implode('   •   ', $idParts) ?: ('KODE: ' . $kodeKartu);
        $this->text($img, 16, $M, 272, $cLight, $this->fontSemi, $idLine);

        // Badge Kelas
        $kelasTxt = 'KELAS: ' . mb_strtoupper($kelas);
        $this->text($img, 17, $M, 314, $cWhite, $this->fontBold, $kelasTxt);

        // Foto siswa (atau inisial rapi bila foto belum diunggah)
        $this->pasteStudentPhotoOrInitials($img, $siswa, $photoX, $photoY, $photoW, $photoH);

        // Barcode Code128 tajam dengan quiet zone minimal 48px di kiri & kanan panel putih
        $barcodeMaxW = ($W - 2 * $M) - 96;
        $this->pasteBarcode($img, $kodeKartu, $W / 2, $panelY1 + 22, 96, $barcodeMaxW);

        // Teks kode barcode & keterangan
        $this->textCentered($img, 20, $W / 2, $panelY2 - 48, $cDark, $this->fontBold, $kodeKartu, 5);
        $this->textCentered($img, 11, $W / 2, $panelY2 - 16, $cSlate, $this->fontReg, 'Gunakan kartu ini untuk presensi kunjungan dan sirkulasi buku perpustakaan');

        ob_start();
        imagepng($img, null, 6);
        $out = ob_get_clean();
        imagedestroy($img);

        return $out;
    }

    private function pasteStudentPhotoOrInitials($img, $siswa, int $x, int $y, int $w, int $h): void
    {
        $fotoRel  = trim((string) ($siswa->foto_path ?? ''));
        $fotoPath = $fotoRel !== '' ? $this->resolveAssetPath($fotoRel) : null;

        if ($fotoPath && is_file($fotoPath)) {
            $raw = @file_get_contents($fotoPath);
            $src = $raw ? @imagecreatefromstring($raw) : false;
            if ($src) {
                $sw = imagesx($src);
                $sh = imagesy($src);
                // Center-crop ke rasio bingkai
                $targetRatio = $w / $h;
                $srcRatio    = $sw / max(1, $sh);
                if ($srcRatio > $targetRatio) {
                    $cropH = $sh;
                    $cropW = (int) round($sh * $targetRatio);
                    $cropX = (int) (($sw - $cropW) / 2);
                    $cropY = 0;
                } else {
                    $cropW = $sw;
                    $cropH = (int) round($sw / $targetRatio);
                    $cropX = 0;
                    $cropY = (int) (($sh - $cropH) / 2);
                }
                imagecopyresampled($img, $src, $x + 4, $y + 4, $cropX, $cropY, $w - 8, $h - 8, $cropW, $cropH);
                imagedestroy($src);
                return;
            }
        }

        // Placeholder inisial yang bersih & kontras
        $words = preg_split('/\s+/', trim((string) ($siswa->nama ?? 'S'))) ?: ['S'];
        $initials = mb_strtoupper(mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));

        $cCircle = imagecolorallocate($img, 219, 234, 254);
        $cBlue   = imagecolorallocate($img, 29, 78, 216);
        $cMuted  = imagecolorallocate($img, 100, 116, 139);

        $cx = (int) ($x + $w / 2);
        $cy = (int) ($y + $h / 2 - 12);
        imagefilledellipse($img, $cx, $cy, 88, 88, $cCircle);
        $this->textCentered($img, 26, $cx, $cy + 10, $cBlue, $this->fontBold, $initials);
        $this->textCentered($img, 10, $cx, $y + $h - 20, $cMuted, $this->fontSemi, 'ANGGOTA');
    }

    private function gradient()
    {
        $gw = 120;
        $gh = 76;
        $g  = imagecreatetruecolor($gw, $gh);

        $stops = [
            [0.0, [8, 24, 84]],
            [0.55, [29, 78, 216]],
            [1.0, [14, 165, 233]],
        ];

        for ($y = 0; $y < $gh; $y++) {
            for ($x = 0; $x < $gw; $x++) {
                $t = ($x / ($gw - 1)) * 0.65 + ($y / ($gh - 1)) * 0.35;
                for ($i = 1; $i < count($stops); $i++) {
                    if ($t <= $stops[$i][0]) {
                        $a = $stops[$i - 1];
                        $b = $stops[$i];
                        $f = ($t - $a[0]) / ($b[0] - $a[0]);
                        $r = (int) round($a[1][0] + ($b[1][0] - $a[1][0]) * $f);
                        $gc = (int) round($a[1][1] + ($b[1][1] - $a[1][1]) * $f);
                        $bl = (int) round($a[1][2] + ($b[1][2] - $a[1][2]) * $f);
                        imagesetpixel($g, $x, $y, ($r << 16) | ($gc << 8) | $bl);
                        break;
                    }
                }
            }
        }

        return $g;
    }

    private function roundRect($im, $x1, $y1, $x2, $y2, $r, $color): void
    {
        $x1 = (int) $x1;
        $y1 = (int) $y1;
        $x2 = (int) $x2;
        $y2 = (int) $y2;
        $r  = (int) $r;
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        imagefilledellipse($im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
    }

    private function textWidth(float $size, string $font, string $text, int $spacing = 0): int
    {
        $len = mb_strlen($text);
        if ($spacing === 0 || $len < 2) {
            $b = imagettfbbox($size, 0, $font, $text);
            return (int) abs($b[2] - $b[0]);
        }

        $w = 0;
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($text, $i, 1);
            $b  = imagettfbbox($size, 0, $font, $ch);
            $w += (int) abs($b[2] - $b[0]) + ($ch === ' ' ? $size * 0.35 : 0) + $spacing;
        }

        return (int) ($w - $spacing);
    }

    private function text($im, float $size, $x, $y, $color, string $font, string $text, int $spacing = 0): void
    {
        if ($spacing === 0) {
            imagettftext($im, $size, 0, (int) $x, (int) $y, $color, $font, $text);
            return;
        }

        $len = mb_strlen($text);
        $cx  = $x;
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($text, $i, 1);
            imagettftext($im, $size, 0, (int) $cx, (int) $y, $color, $font, $ch);
            $b   = imagettfbbox($size, 0, $font, $ch);
            $cx += abs($b[2] - $b[0]) + ($ch === ' ' ? $size * 0.35 : 0) + $spacing;
        }
    }

    private function textCentered($im, float $size, $cx, $y, $color, string $font, string $text, int $spacing = 0): void
    {
        $w = $this->textWidth($size, $font, $text, $spacing);
        $this->text($im, $size, $cx - $w / 2, $y, $color, $font, $text, $spacing);
    }

    private function fitText(string $text, string $font, float $max, float $min, int $maxW): array
    {
        for ($s = $max; $s >= $min; $s -= 2) {
            if ($this->textWidth($s, $font, $text) <= $maxW) {
                return [$text, $s];
            }
        }

        $t = $text;
        while (mb_strlen($t) > 3 && $this->textWidth($min, $font, $t . '...') > $maxW) {
            $t = mb_substr($t, 0, -1);
        }

        return [rtrim($t) . '...', $min];
    }

    private function pasteLogo($img, $cx, $cy, int $box): void
    {
        if (!$this->logoPath || !is_file($this->logoPath)) {
            return;
        }

        $data = @file_get_contents($this->logoPath);
        $logo = $data ? @imagecreatefromstring($data) : false;
        if (!$logo) {
            return;
        }

        $lw = imagesx($logo);
        $lh = imagesy($logo);
        $ratio = min($box / max(1, $lw), $box / max(1, $lh));
        $nw = max(1, (int) round($lw * $ratio));
        $nh = max(1, (int) round($lh * $ratio));

        imagealphablending($img, true);
        imagecopyresampled($img, $logo, (int) ($cx - $nw / 2), (int) ($cy - $nh / 2), 0, 0, $nw, $nh, $lw, $lh);
        imagedestroy($logo);
    }

    private function pasteBarcode($img, string $kode, $cx, int $y, int $tinggi, int $maxW): void
    {
        // Gunakan lebar modul bulat (4, 3, atau 2 px) tanpa resampled agar tepi batang tajam sempurna
        foreach ([4, 3, 2] as $mod) {
            $b64 = call_user_func($this->barcode, $kode, $mod, $tinggi);
            $bc  = @imagecreatefromstring(base64_decode($b64));
            if ($bc && (imagesx($bc) <= $maxW || $mod === 2)) {
                imagealphablending($img, true);
                imagecopy($img, $bc, (int) ($cx - imagesx($bc) / 2), $y, 0, 0, imagesx($bc), imagesy($bc));
                imagedestroy($bc);
                return;
            }
            if ($bc) {
                imagedestroy($bc);
            }
        }
    }
}
