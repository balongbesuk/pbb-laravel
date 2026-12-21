<?php
namespace Tests\Feature;
use App\Models\User;
use App\Models\VillageConfig;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use ZipArchive;

class NextBackupImportTest extends TestCase
{
    use DatabaseMigrations;

    private function makeNextZip(array $mutate = []): string
    {
        $db = tempnam(sys_get_temp_dir(), 'next-db-');
        $pdo = new \PDO('sqlite:'.$db);
        $pdo->exec('CREATE TABLE "User" (id TEXT PRIMARY KEY, name TEXT, email TEXT, phoneNumber TEXT, username TEXT, password TEXT, role TEXT, dusun TEXT, rt TEXT, rw TEXT, avatarUrl TEXT, signatureUrl TEXT, mustChangePassword INTEGER, createdAt DATETIME, updatedAt DATETIME)');
        $pdo->exec('CREATE TABLE "TaxData" (id INTEGER PRIMARY KEY, nop TEXT, namaWp TEXT, alamatObjek TEXT, luasTanah REAL, luasBangunan REAL, ketetapan REAL, tagihanDenda REAL, pembayaran REAL, pokok REAL, denda REAL, lebihBayar REAL, tanggalBayar DATETIME, sisaTagihan REAL, tempatBayar TEXT, tahun INTEGER, dusun TEXT, rt TEXT, rw TEXT, status TEXT, paymentStatus TEXT, penarikId TEXT, createdAt DATETIME, updatedAt DATETIME)');
        $pdo->exec('CREATE TABLE "VillageConfig" (id INTEGER PRIMARY KEY, namaDesa TEXT, kecamatan TEXT, kabupaten TEXT, alamatKantor TEXT, namaKades TEXT, tahunPajak INTEGER, jatuhTempo TEXT, bapendaUrl TEXT, enableBapendaSync INTEGER, showNominalPajak INTEGER, showReceiptPublic INTEGER, adminFee INTEGER, updatedAt DATETIME)');
        $pdo->exec('CREATE TABLE "PaymentLedger" (id TEXT PRIMARY KEY, taxDataId INTEGER, nop TEXT, tahun INTEGER, namaWp TEXT, fromStatus TEXT, toStatus TEXT, amountBefore REAL, amountAfter REAL, sisaBefore REAL, sisaAfter REAL, tanggalBayar DATETIME, tempatBayar TEXT, source TEXT, actorId TEXT, actorName TEXT, note TEXT, createdAt DATETIME)');
        $hash = str_replace('$2y$', '$2a$', password_hash('rahasia-admin-123', PASSWORD_BCRYPT));
        $ms = 1767225600000; // 2026-01-01 UTC, format ms Prisma
        $pdo->prepare('INSERT INTO "User" VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(['cuid-admin', 'Admin Desa', null, '0812', 'adminnext', $hash, 'ADMIN', null, null, null, null, null, 0, $ms, $ms]);
        $pdo->prepare('INSERT INTO "User" VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(['cuid-petugas', 'Petugas', null, null, 'petugasnext', $hash, 'PENARIK', 'Krajan', '001', '002', null, null, 0, $ms, $ms]);
        $pdo->exec("INSERT INTO \"VillageConfig\" VALUES (1,'Balongbesuk','Diwek','Jombang',NULL,'Kades',2026,'31 Agustus',NULL,1,1,1,2000,{$ms})");
        $tax = $pdo->prepare('INSERT INTO "TaxData" VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $tax->execute([1, '35.17.118.001.001-0001.0', 'Budi Santoso', 'Krajan', 100, 50, 100000, 0, 100000, 100000, 0, 0, $ms, 0, 'Desa', 2026, 'Krajan', '001', '002', 'MATCHED', 'LUNAS', 'cuid-petugas', $ms, $ms]);
        // duplikat nop+tahun lebih lama: harus dilewati
        $tax->execute([2, '35.17.118.001.001-0001.0', 'Budi Lama', 'Krajan', 100, 50, 90000, 0, 0, 0, 0, 0, null, 90000, null, 2026, 'Krajan', '001', '002', 'MATCHED', 'BELUM_LUNAS', null, $ms - 86400000, $ms - 86400000]);
        $pdo->prepare('INSERT INTO "PaymentLedger" VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(['cuid-ledger', 1, '35.17.118.001.001-0001.0', 2026, 'Budi Santoso', 'BELUM_LUNAS', 'LUNAS', 0, 100000, 100000, 0, $ms, 'Desa', 'MANUAL', 'cuid-petugas', 'Petugas', null, $ms]);
        $pdo = null;

        $files = ['dev.db' => file_get_contents($db), 'uploads/logo.png' => 'PNGDATA',
            'arsip-pbb/2026/sppt.pdf' => 'PDFDATA', 'storage-maps/wp.json' => '{"type":"FeatureCollection"}',
            'env.template' => "NEXTAUTH_SECRET=\"ganti\"\n"];
        $manifest = ['format' => 'pbb-full-backup', 'version' => 2, 'createdAt' => '2026-12-21T00:00:00Z',
            'appVersion' => '10.6.7', 'database' => 'dev.db', 'sections' => [], 'notes' => [],
            'files' => collect($files)->map(fn ($c, $p) => ['path' => $p, 'size' => strlen($c), 'sha256' => hash('sha256', $c)])->values()->all()];
        if ($mutate['bad_checksum'] ?? false) {
            $manifest['files'][0]['sha256'] = str_repeat('0', 64);
        }
        $zipPath = tempnam(sys_get_temp_dir(), 'next-zip-').'.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $path => $content) {
            $zip->addFromString($path, $content);
        }
        if ($mutate['traversal'] ?? false) {
            $zip->addFromString('../jahat.txt', 'x');
        }
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->close();
        @unlink($db);

        return $zipPath;
    }

    private function admin(): User
    {
        VillageConfig::create(['id' => 1, 'nama_desa' => 'Lama']);

        return User::factory()->create(['username' => 'admin', 'role' => 'ADMIN']);
    }

    public function test_import_next_backup_maps_data_and_password(): void
    {
        $file = new UploadedFile($this->makeNextZip(), 'backup-pbb-next.zip', 'application/zip', null, true);
        $this->actingAs($this->admin())->post('/backup/restore', ['file' => $file])
            ->assertRedirect('/login')->assertSessionHas('success');

        $this->assertDatabaseHas('tax_data', ['nama_wp' => 'Budi Santoso', 'payment_status' => 'LUNAS', 'tahun' => 2026]);
        $this->assertDatabaseMissing('tax_data', ['nama_wp' => 'Budi Lama']);
        $this->assertDatabaseCount('tax_data', 1);
        $this->assertDatabaseHas('village_configs', ['nama_desa' => 'Balongbesuk', 'kabupaten' => 'Jombang']);
        $petugas = User::where('username', 'petugasnext')->first();
        $this->assertDatabaseHas('payment_ledgers', ['nop' => '35.17.118.001.001-0001.0', 'actor_id' => $petugas->id, 'source' => 'MANUAL']);
        $this->assertDatabaseHas('tax_data', ['penarik_id' => $petugas->id]);
        $this->assertTrue(Hash::check('rahasia-admin-123', User::where('username', 'adminnext')->value('password')));
        $this->assertFileExists(storage_path('app/pbb-next/uploads/logo.png'));
        $this->assertFileExists(storage_path('app/pbb-next/arsip-pbb/2026/sppt.pdf'));
        $this->assertFileExists(storage_path('app/pbb-next/storage-maps/wp.json'));
    }

    public function test_import_rejects_bad_checksum_and_traversal(): void
    {
        $admin = $this->admin();
        foreach ([['bad_checksum' => true], ['traversal' => true]] as $mutate) {
            $file = new UploadedFile($this->makeNextZip($mutate), 'b.zip', 'application/zip', null, true);
            $this->actingAs($admin)->post('/backup/restore', ['file' => $file])->assertStatus(422);
        }
        $this->assertDatabaseHas('users', ['username' => 'admin']); // data lama utuh
    }
}
