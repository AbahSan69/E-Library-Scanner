<?php

namespace App\Services;

use App\Models\LibrarySetting;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class LibrarySettingService
{
    public const CACHE_KEY = 'library_settings.all.v1';

    protected array $defaults = [
        'school_name'                      => 'SMA NEGERI 1 CITEUREUP',
        'school_government'                => 'PEMERINTAH PROVINSI JAWA BARAT',
        'school_department'                => 'DINAS PENDIDIKAN',
        'school_address'                   => 'Citeureup, Kabupaten Bogor',
        'school_city'                      => 'Citeureup',
        'school_contact'                   => 'https://www.sman01citeureup.sch.id/',
        'school_logo_path'                 => 'assets/oneui/media/favicons/logo_sman1citeurep.png',
        'library_email'                    => '',
        'library_hours'                    => 'Senin - Jumat, 07.00 - 15.30 WIB',
        'head_librarian_name'              => '',
        'head_librarian_nip'               => '',
        'principal_name'                   => '',
        'principal_nip'                    => '',
        'reading_loan_days'                => 3,
        'reading_max_books'                => 3,
        'max_renewal_count'                => 1,
        'prevent_duplicate_textbook_title' => true,
        'fine_rate_per_day'                => 1000,
        'grace_period_days'                => 0,
        'max_fine_per_book'                => 0,
        'exclude_saturday'                 => false,
        'exclude_sunday'                   => false,
        'exclude_holidays'                 => false,
        'kiosk_identity_label'             => 'NISN / Barcode Kartu',
        'kiosk_duplicate_interval_minutes' => 30,
        'kiosk_duplicate_scope'            => 'any_purpose',
        'kiosk_pin'                        => '123456',
        'visit_purposes'                   => [
            'Membaca',
            'Meminjam / Mengembalikan Buku',
            'Mengerjakan Tugas',
            'Akses Komputer',
            'Diskusi Kelompok',
        ],
        'clearance_block_if_unsettled'     => true,
        'clearance_number_pattern'         => '{NNN}/BP/PERPUS/{ROMAWI}/{YYYY}',
        'print_header_enabled'             => true,
        'print_footer_note'                => 'Dokumen ini dicetak secara resmi dari Sistem E-Library.',
        'card_title_text'                  => 'KARTU ANGGOTA PERPUSTAKAAN',
    ];

    public function all(): array
    {
        if (!Schema::hasTable('library_settings')) {
            return $this->defaults;
        }

        $cached = Cache::rememberForever(self::CACHE_KEY, function () {
            $rows = LibrarySetting::query()->get(['key', 'value', 'type']);
            $out  = [];

            foreach ($rows as $row) {
                $out[$row->key] = $this->castValue($row->value, $row->type);
            }

            return $out;
        });

        return array_replace($this->defaults, $cached);
    }

    public function get(string $key, $default = null)
    {
        $all = $this->all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function getInt(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $val = $this->get($key, $default);
        if (is_bool($val)) {
            return $val;
        }
        return in_array(strtolower((string) $val), ['1', 'true', 'yes', 'on'], true);
    }

    public function getArray(string $key, array $default = []): array
    {
        $val = $this->get($key, $default);
        if (is_array($val)) {
            return $val;
        }
        if (is_string($val)) {
            $decoded = json_decode($val, true);
            return is_array($decoded) ? $decoded : $default;
        }
        return $default;
    }

    public function set(string $key, $value, ?string $type = null, string $group = 'general', ?int $userId = null): void
    {
        $resolvedType = $type ?: $this->inferType($value);
        $storedValue  = $this->serializeValue($value, $resolvedType);

        LibrarySetting::updateOrCreate(
            ['key' => $key],
            [
                'value'      => $storedValue,
                'type'       => $resolvedType,
                'group'      => $group,
                'updated_by' => $userId,
            ]
        );

        $this->syncLegacyFineSettingsIfNeeded([$key => $value]);
        $this->clearCache();
    }

    public function setMany(array $items, string $group = 'general', ?int $userId = null): void
    {
        foreach ($items as $key => $value) {
            $resolvedType = $this->inferType($value);
            LibrarySetting::updateOrCreate(
                ['key' => $key],
                [
                    'value'      => $this->serializeValue($value, $resolvedType),
                    'type'       => $resolvedType,
                    'group'      => $group,
                    'updated_by' => $userId,
                ]
            );
        }

        $this->syncLegacyFineSettingsIfNeeded($items);
        $this->clearCache();
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected function castValue(?string $raw, string $type)
    {
        if ($raw === null) {
            return null;
        }

        switch ($type) {
            case 'int':
            case 'integer':
                return (int) $raw;
            case 'bool':
            case 'boolean':
                return in_array(strtolower($raw), ['1', 'true', 'yes', 'on'], true);
            case 'json':
            case 'array':
                $decoded = json_decode($raw, true);
                return is_array($decoded) ? $decoded : [];
            default:
                return $raw;
        }
    }

    protected function inferType($value): string
    {
        if (is_bool($value)) {
            return 'bool';
        }
        if (is_int($value)) {
            return 'int';
        }
        if (is_array($value)) {
            return 'json';
        }
        return 'string';
    }

    protected function serializeValue($value, string $type): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($type === 'bool') {
            return $value ? '1' : '0';
        }
        if ($type === 'json') {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return (string) $value;
    }

    protected function syncLegacyFineSettingsIfNeeded(array $changed): void
    {
        $fineKeys = ['fine_rate_per_day', 'grace_period_days', 'exclude_saturday', 'exclude_sunday', 'exclude_holidays'];
        $intersect = array_intersect_key($changed, array_flip($fineKeys));

        if (empty($intersect) || !Schema::hasTable('system_settings')) {
            return;
        }

        $row = SystemSetting::query()->first() ?: new SystemSetting();
        foreach ($intersect as $k => $v) {
            $row->{$k} = in_array($k, ['fine_rate_per_day', 'grace_period_days'], true) ? (int) $v : (bool) $v;
        }
        $row->save();
    }
}
