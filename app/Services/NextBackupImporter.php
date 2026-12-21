<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Impor Backup Utuh PBB Next.js (format v1/v2) ke skema Laravel.
 *
 * ZIP Next berisi manifest.json (format "pbb-full-backup", sha256 tiap
 * file), dev.db (SQLite Prisma: tabel User/TaxData/VillageConfig/
 * PaymentLedger, kolom camelCase, id User cuid), dan folder uploads/,
 * arsip-pbb/, maps/, storage-maps/. Data inti dipetakan ke tabel Laravel;
 * folder file disimpan utuh di storage/app/pbb-next/ untuk modul GIS/
 * arsip berikutnya. Restore mengganti data sekarang (backup keselamatan
 * dibuat dulu) dan pengguna harus login ulang dengan akun dari backup —
 * hash bcrypt Next ($2a/$2b) kompatibel dan dinormalkan ke $2y.
 */
class NextBackupImporter
{
    private const SECTIONS = ['uploads', 'arsip-pbb', 'maps', 'storage-maps'];
    private const MAX_ENTRIES = 20000;
    private const MAX_UNCOMPRESSED = 2_147_483_648; // 2 GB

    /** @return array{users:int,tax:int,tax_skipped:int,ledger:int,files:int,app_version:?string} */
    public function import(string $zipPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('ZIP tidak valid.');
        }
        try {
            [$manifest, $entries] = $this->validateZip($zip);
            $dbContent = $zip->getFromName('dev.db');
            if ($dbContent === false || !str_starts_with($dbContent, "SQLite format 3\0")) {
                throw new \RuntimeException('dev.db di dalam ZIP bukan database SQLite yang valid.');
            }
            $this->verifyChecksums($zip, $manifest);

            $tmpDb = tempnam(sys_get_temp_dir(), 'pbb-next-');
            file_put_contents($tmpDb, $dbContent);
            try {
                $src = new \PDO('sqlite:'.$tmpDb, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
                if ($src->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                    throw new \RuntimeException('Integritas database backup gagal.');
                }
                $data = $this->readSource($src);
                $src = null;
            } finally {
                @unlink($tmpDb);
            }

            $staging = $this->extractSections($zip, $entries);
            try {
                $this->safetyBackup();
                $counts = $this->writeData($data);
                $counts['files'] = $this->swapSections($staging);
            } catch (\Throwable $e) {
                File::deleteDirectory($staging);
                throw $e;
            }
            $counts['app_version'] = $manifest['appVersion'] ?? null;

            return $counts;
        } finally {
            $zip->close();
        }
    }

    public static function isNextBackup(string $zipPath): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return false;
        }
        $is = $zip->locateName('dev.db') !== false;
        $zip->close();

        return $is;
    }

    private function validateZip(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new \RuntimeException('ZIP berisi terlalu banyak file.');
        }
        $entries = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', $stat['name']);
            if (str_contains($name, '../') || str_starts_with($name, '/') || preg_match('/^[a-zA-Z]:/', $name)) {
                throw new \RuntimeException("Path tidak aman di ZIP: {$name}");
            }
            $total += $stat['size'];
            if ($total > self::MAX_UNCOMPRESSED) {
                throw new \RuntimeException('Isi ZIP terlalu besar.');
            }
            $entries[$name] = $stat;
        }
        if (!isset($entries['dev.db'])) {
            throw new \RuntimeException('Backup harus berisi dev.db di root ZIP.');
        }
        $manifest = null;
        if (isset($entries['manifest.json'])) {
            $manifest = json_decode($zip->getFromName('manifest.json'), true);
            if (!is_array($manifest) || ($manifest['format'] ?? null) !== 'pbb-full-backup'
                || (int) ($manifest['version'] ?? 99) > 2) {
                throw new \RuntimeException('Manifest backup tidak dikenal / versi terlalu baru.');
            }
        }

        return [$manifest, $entries];
    }

    private function verifyChecksums(ZipArchive $zip, ?array $manifest): void
    {
        foreach ($manifest['files'] ?? [] as $file) {
            $content = $zip->getFromName($file['path']);
            if ($content === false || !hash_equals($file['sha256'] ?? '', hash('sha256', $content))) {
                throw new \RuntimeException("Checksum tidak cocok: {$file['path']}");
            }
        }
    }

    private function readSource(\PDO $src): array
    {
        $tables = $src->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['User', 'TaxData', 'VillageConfig'] as $required) {
            if (!in_array($required, $tables, true)) {
                throw new \RuntimeException("Database di ZIP bukan database PBB (tabel {$required} hilang).");
            }
        }
        $rows = fn (string $table) => $src->query("SELECT * FROM \"{$table}\"")->fetchAll(\PDO::FETCH_ASSOC);

        return [
            'users' => $rows('User'),
            'tax' => $rows('TaxData'),
            'config' => $rows('VillageConfig')[0] ?? null,
            'ledger' => in_array('PaymentLedger', $tables, true) ? $rows('PaymentLedger') : [],
        ];
    }

    private function extractSections(ZipArchive $zip, array $entries): string
    {
        $staging = storage_path('app/pbb-next-staging-'.uniqid());
        foreach ($entries as $name => $stat) {
            $section = explode('/', $name)[0];
            if (!in_array($section, self::SECTIONS, true) || str_ends_with($name, '/')) {
                continue;
            }
            $target = $staging.'/'.$name;
            File::ensureDirectoryExists(dirname($target));
            file_put_contents($target, $zip->getFromName($name));
        }

        return $staging;
    }

    private function swapSections(string $staging): int
    {
        $dest = storage_path('app/pbb-next');
        $count = is_dir($staging) ? count(File::allFiles($staging)) : 0;
        if ($count === 0) {
            File::deleteDirectory($staging);

            return 0;
        }
        $old = $dest.'-lama-'.now()->format('Ymd-His');
        if (is_dir($dest)) {
            rename($dest, $old);
        }
        rename($staging, $dest);

        return $count;
    }

    private function safetyBackup(): void
    {
        $db = config('database.connections.sqlite.database');
        if (is_string($db) && is_file($db)) {
            $dir = storage_path('app/backups');
            File::ensureDirectoryExists($dir);
            $snap = $dir.'/sebelum-restore-next-'.now()->format('Ymd-His').'.sqlite';
            try {
                DB::statement('VACUUM INTO ?', [$snap]);
            } catch (\Throwable) {
                copy($db, $snap);
            }
        }
    }

    private function writeData(array $data): array
    {
        if (!collect($data['users'])->contains(fn ($u) => ($u['role'] ?? '') === 'ADMIN')) {
            throw new \RuntimeException('Backup tidak punya pengguna ADMIN; restore dibatalkan.');
        }

        return DB::transaction(function () use ($data) {
            DB::table('payment_ledgers')->delete();
            DB::table('tax_data')->delete();
            DB::table('village_configs')->delete();
            DB::table('sessions')->delete();
            DB::table('users')->delete();

            $userMap = [];
            foreach ($data['users'] as $u) {
                $userMap[$u['id']] = DB::table('users')->insertGetId([
                    'name' => $u['name'] ?? null,
                    'username' => $u['username'],
                    'email' => $u['email'] ?? null,
                    'phone_number' => $u['phoneNumber'] ?? null,
                    'role' => in_array($u['role'] ?? '', ['ADMIN', 'PENARIK', 'PENGGUNA'], true) ? $u['role'] : 'PENGGUNA',
                    'dusun' => $u['dusun'] ?? null, 'rt' => $u['rt'] ?? null, 'rw' => $u['rw'] ?? null,
                    'must_change_password' => (int) (bool) ($u['mustChangePassword'] ?? true),
                    'password' => preg_replace('/^\$2[ab]\$/', '\$2y\$', (string) $u['password']),
                    'created_at' => $this->date($u['createdAt'] ?? null),
                    'updated_at' => $this->date($u['updatedAt'] ?? null),
                ]);
            }

            if ($c = $data['config']) {
                DB::table('village_configs')->insert([
                    'id' => 1,
                    'nama_desa' => $c['namaDesa'] ?? '', 'kecamatan' => $c['kecamatan'] ?? '',
                    'kabupaten' => $c['kabupaten'] ?? '', 'alamat_kantor' => $c['alamatKantor'] ?? null,
                    'nama_kades' => $c['namaKades'] ?? null, 'tahun_pajak' => $c['tahunPajak'] ?? 2026,
                    'jatuh_tempo' => $c['jatuhTempo'] ?? '31 Agustus',
                    'show_nominal_pajak' => (int) (bool) ($c['showNominalPajak'] ?? false),
                    'show_receipt_public' => (int) (bool) ($c['showReceiptPublic'] ?? true),
                    'admin_fee' => $c['adminFee'] ?? 2000, 'bapenda_url' => $c['bapendaUrl'] ?? null,
                    'enable_bapenda_sync' => (int) (bool) ($c['enableBapendaSync'] ?? false),
                    'enable_public_gis' => (int) (bool) ($c['enablePublicGis'] ?? true),
                    'created_at' => now(), 'updated_at' => $this->date($c['updatedAt'] ?? null),
                ]);
            }

            // Skema Laravel unik (nop,tahun); Next tidak. Simpan yang terbaru.
            $tax = collect($data['tax'])->sortBy(fn ($t) => $this->date($t['updatedAt'] ?? null))
                ->keyBy(fn ($t) => $t['nop'].'|'.$t['tahun']);
            $taxMap = [];
            foreach ($tax as $t) {
                $taxMap[$t['id']] = DB::table('tax_data')->insertGetId([
                    'nop' => $t['nop'], 'nama_wp' => $t['namaWp'], 'alamat_objek' => $t['alamatObjek'],
                    'luas_tanah' => $t['luasTanah'] ?? 0, 'luas_bangunan' => $t['luasBangunan'] ?? 0,
                    'ketetapan' => $t['ketetapan'] ?? 0, 'tagihan_denda' => $t['tagihanDenda'] ?? 0,
                    'pembayaran' => $t['pembayaran'] ?? 0, 'pokok' => $t['pokok'] ?? 0,
                    'denda' => $t['denda'] ?? 0, 'lebih_bayar' => $t['lebihBayar'] ?? 0,
                    'tanggal_bayar' => $this->date($t['tanggalBayar'] ?? null, true),
                    'sisa_tagihan' => $t['sisaTagihan'] ?? 0, 'tempat_bayar' => $t['tempatBayar'] ?? null,
                    'tahun' => $t['tahun'], 'dusun' => $t['dusun'] ?? null,
                    'rt' => $t['rt'] ?? null, 'rw' => $t['rw'] ?? null,
                    'status' => $t['status'] ?? 'UNMATCHED',
                    'payment_status' => in_array($t['paymentStatus'] ?? '', ['LUNAS', 'BELUM_LUNAS', 'TIDAK_TERBIT', 'SUSPEND'], true)
                        ? $t['paymentStatus'] : 'BELUM_LUNAS',
                    'penarik_id' => $userMap[$t['penarikId'] ?? ''] ?? null,
                    'created_at' => $this->date($t['createdAt'] ?? null),
                    'updated_at' => $this->date($t['updatedAt'] ?? null),
                ]);
            }

            $ledger = 0;
            foreach ($data['ledger'] as $l) {
                DB::table('payment_ledgers')->insert([
                    'tax_data_id' => $taxMap[$l['taxDataId'] ?? ''] ?? null,
                    'nop' => $l['nop'], 'tahun' => $l['tahun'], 'nama_wp' => $l['namaWp'] ?? null,
                    'from_status' => $l['fromStatus'] ?? null, 'to_status' => $l['toStatus'],
                    'amount_before' => $l['amountBefore'] ?? 0, 'amount_after' => $l['amountAfter'] ?? 0,
                    'sisa_before' => $l['sisaBefore'] ?? 0, 'sisa_after' => $l['sisaAfter'] ?? 0,
                    'tanggal_bayar' => $this->date($l['tanggalBayar'] ?? null, true),
                    'tempat_bayar' => $l['tempatBayar'] ?? null, 'source' => $l['source'] ?? 'IMPORT',
                    'actor_id' => $userMap[$l['actorId'] ?? ''] ?? null,
                    'created_at' => $this->date($l['createdAt'] ?? null),
                    'updated_at' => $this->date($l['createdAt'] ?? null),
                ]);
                $ledger++;
            }

            return ['users' => count($userMap), 'tax' => count($taxMap),
                'tax_skipped' => count($data['tax']) - count($taxMap), 'ledger' => $ledger];
        });
    }

    /** Prisma SQLite menyimpan DateTime sebagai ms epoch atau teks ISO. */
    private function date(mixed $value, bool $dateOnly = false): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $ts = is_numeric($value)
            ? (int) ((float) $value > 1e11 ? $value / 1000 : $value)
            : strtotime((string) $value);
        if (!$ts) {
            return null;
        }

        return date($dateOnly ? 'Y-m-d' : 'Y-m-d H:i:s', $ts);
    }
}
