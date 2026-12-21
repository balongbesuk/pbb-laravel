<?php
namespace App\Services;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validasi dan normalisasi payload pengajuan publik.
 * Aturan meniru formulir Next.js (SPPT baru, mutasi/pecah, SPOP),
 * payload lama (MUTASI nama_baru, PECAH bidang, SPOP tanpa data.spop)
 * tetap diterima agar klien dan test lama tidak rusak.
 */
class SubmissionInput {
 public const TYPES = ['BARU', 'MUTASI', 'PECAH', 'SPOP', 'LSPOP'];

 private const SPOP_KEYS = [
  'transactionType','nop','nopBersama','nopAsal','noSpptLama','namaJalanObjek',
  'nomorBlokObjek','desaObjek','rwObjek','rtObjek','statusSubjek','pekerjaan',
  'namaSubjekPajak','npwp','namaJalanSubjek','blokSubjek','desaSubjek','rwSubjek',
  'rtSubjek','kabupaten','kodePosSubjek','nomorKtp','luasTanah','zonaNilaiTanah',
  'jenisTanah','jumlahBangunan','namaPenandatangan','tanggalTandaTangan',
  'petugasPendata','nipPetugasPendata','pejabatBerwenang','nipPejabatBerwenang',
  'jenisBangunan','bangunanKe','luasBangunan','jumlahLantai','tahunDibangun',
  'tahunRenovasi','dayaListrik','kondisi','konstruksi','atap','dinding','lantai',
  'langitLangit',
 ];

 private const SPOP_ENUMS = [
  'transactionType' => ['PEMUTAKHIRAN','PEREKAMAN','PENGHAPUSAN'],
  'statusSubjek' => ['PEMILIK','PENYEWA','PENGELOLA','PEMAKAI','SENGKETA'],
  'pekerjaan' => ['PNS','TNI','PENSIUNAN','BADAN','LAINNYA'],
  'jenisTanah' => ['TANAH_BANGUNAN','KAVLING_SIAP_BANGUN','TANAH_KOSONG','FASILITAS_UMUM'],
  'jenisBangunan' => ['PERUMAHAN','PERKANTORAN','PABRIK','TOKO','RUMAH_SAKIT','OLAHRAGA',
   'HOTEL','BENGKEL','GEDUNG_PEMERINTAH','LAINNYA','BANGUNAN_TIDAK_KENA_PAJAK',
   'BANGUN_PARKIR','APARTEMEN','POMPA_BENSIN','TANGKI_MINYAK','GEDUNG_SEKOLAH'],
  'kondisi' => ['SANGAT_BAIK','BAIK','SEDANG','JELEK'],
  'konstruksi' => ['BAJA','BETON','BATU_BATA','KAYU'],
  'atap' => ['DECRABON','GENTENG_BETON','GENTENG_BIASA','ASBES','SENG'],
  'dinding' => ['KACA','BETON','BATA','KAYU','SENG','TANPA_DINDING'],
  'lantai' => ['MARMER','KERAMIK','TERASO','UBIN','SEMEN'],
  'langitLangit' => ['AKUSTIK','TRIPLEK','TANPA_LANGIT'],
 ];

 private const SPOP_DEFAULTS = [
  'transactionType' => 'PEMUTAKHIRAN', 'statusSubjek' => 'PEMILIK',
  'pekerjaan' => 'LAINNYA', 'jenisTanah' => 'TANAH_BANGUNAN',
  'jenisBangunan' => 'PERUMAHAN', 'kondisi' => 'BAIK', 'konstruksi' => 'BETON',
  'atap' => 'GENTENG_BIASA', 'dinding' => 'BATA', 'lantai' => 'KERAMIK',
  'langitLangit' => 'TRIPLEK',
 ];

 /**
  * Kembalikan payload ternormalisasi:
  * type, nama_pemohon, telepon, alamat, nop, keterangan, data, legacy.
  * @throws ValidationException
  */
 public static function validate(Request $r): array {
  $type = strtoupper(trim((string) $r->input('type', '')));
  if (!in_array($type, self::TYPES, true))
   throw ValidationException::withMessages(['type' => 'Jenis pengajuan tidak sah.']);
  if ($type === 'LSPOP') $type = 'SPOP';

  $base = Validator::make($r->all(), [
   'nama_pemohon' => 'nullable|string|max:150',
   'telepon' => 'nullable|string|max:30',
   'alamat' => 'nullable|string|max:255',
   'nop' => 'nullable|string|max:30',
   'keterangan' => 'nullable|string|max:2000',
   'data' => 'nullable|array',
   'sket' => 'nullable|file|image|max:2048',
  ])->validate();

  $data = is_array($r->input('data')) ? $r->input('data') : [];
  $out = [
   'type' => $type,
   'nama_pemohon' => trim((string) ($base['nama_pemohon'] ?? '')),
   'telepon' => $base['telepon'] ?? null,
   'alamat' => $base['alamat'] ?? null,
   'nop' => isset($base['nop']) ? trim((string) $base['nop']) : null,
   'keterangan' => $base['keterangan'] ?? null,
   'data' => [],
   'legacy' => false,
  ];
  if ($out['nop'] === '') $out['nop'] = null;

  match ($type) {
   'BARU' => self::baru($out, $data),
   'MUTASI', 'PECAH' => self::mutasiPecah($out, $data),
   default => self::spop($out, $data),
  };
  return $out;
 }

 private static function fail(array $errors): never {
  throw ValidationException::withMessages($errors);
 }

 private static function str(mixed $v): string {
  return is_scalar($v) ? trim((string) $v) : '';
 }

 private static function num(mixed $v): ?float {
  if ($v === null || $v === '' || !is_numeric($v)) return null;
  return (float) $v;
 }

 private static function nikOk(string $nik, bool $placeholderOk): bool {
  if ($placeholderOk && in_array($nik, ['0', '-'], true)) return true;
  return strlen(preg_replace('/\D/', '', $nik)) === 16
   && preg_match('/^[0-9.\-\s]+$/', $nik) === 1;
 }

 private static function baru(array &$out, array $data): void {
  $d = [
   'nomor_surat' => self::str($data['nomor_surat'] ?? null),
   'nama_kades' => self::str($data['nama_kades'] ?? null),
   'nik_pemohon' => self::str($data['nik_pemohon'] ?? null),
   'objek_nama' => self::str($data['objek_nama'] ?? null),
   'objek_alamat' => self::str($data['objek_alamat'] ?? null),
   'luas_tanah' => self::num($data['luas_tanah'] ?? null),
   'luas_bangunan' => self::num($data['luas_bangunan'] ?? null) ?? 0.0,
  ];
  $e = [];
  if ($out['nama_pemohon'] === '') $e['nama_pemohon'] = 'Nama pemohon wajib diisi.';
  if ($d['nomor_surat'] === '') $e['data.nomor_surat'] = 'Nomor surat wajib diisi.';
  if (strlen($d['nomor_surat']) > 80) $e['data.nomor_surat'] = 'Nomor surat terlalu panjang.';
  if (!self::nikOk($d['nik_pemohon'], true))
   $e['data.nik_pemohon'] = "NIK pemohon harus 16 digit atau isi '0' / '-' jika tidak ada.";
  if ($d['nama_kades'] === '') $e['data.nama_kades'] = 'Nama kepala desa wajib diisi.';
  if ($d['objek_nama'] === '') $e['data.objek_nama'] = 'Nama WP objek wajib diisi.';
  if ($d['objek_alamat'] === '') $e['data.objek_alamat'] = 'Alamat objek wajib diisi.';
  if ($d['luas_tanah'] === null || $d['luas_tanah'] <= 0)
   $e['data.luas_tanah'] = 'Luas tanah harus lebih dari 0.';
  if ($d['luas_bangunan'] < 0) $e['data.luas_bangunan'] = 'Luas bangunan tidak boleh negatif.';
  foreach (['nama_kades','objek_nama'] as $k)
   if (strlen($d[$k]) > 150) $e["data.$k"] = 'Isian terlalu panjang.';
  if (strlen($d['objek_alamat']) > 255) $e['data.objek_alamat'] = 'Alamat objek terlalu panjang.';
  if ($e) self::fail($e);
  $out['data'] = $d;
  $out['alamat'] ??= $d['objek_alamat'];
 }

 private static function mutasiPecah(array &$out, array $data): void {
  $isNew = isset($data['baru']) || isset($data['lama']);
  if (!$isNew) { self::mutasiPecahLegacy($out, $data); return; }

  $lamaIn = is_array($data['lama'] ?? null) ? $data['lama'] : [];
  $lama = [
   'nop' => self::str($lamaIn['nop'] ?? null) ?: (string) ($out['nop'] ?? ''),
   'nama_wp' => self::str($lamaIn['nama_wp'] ?? null),
   'alamat' => self::str($lamaIn['alamat'] ?? null),
   'luas_tanah' => self::num($lamaIn['luas_tanah'] ?? null) ?? 0.0,
   'luas_bangunan' => self::num($lamaIn['luas_bangunan'] ?? null) ?? 0.0,
  ];
  $baru = [];
  foreach (is_array($data['baru'] ?? null) ? array_values($data['baru']) : [] as $item) {
   $item = is_array($item) ? $item : [];
   $baru[] = [
    'nop' => self::str($item['nop'] ?? null),
    'nama_wp' => self::str($item['nama_wp'] ?? null),
    'alamat' => self::str($item['alamat'] ?? null),
    'luas_tanah' => self::num($item['luas_tanah'] ?? null),
    'luas_bangunan' => self::num($item['luas_bangunan'] ?? null) ?? 0.0,
   ];
  }
  $d = [
   'dasar' => strtoupper(self::str($data['dasar'] ?? null)),
   'nomor_surat' => self::str($data['nomor_surat'] ?? null),
   'nama_kades' => self::str($data['nama_kades'] ?? null),
   'nik_pemohon' => self::str($data['nik_pemohon'] ?? null),
   'lama' => $lama,
   'baru' => $baru,
   'luas_sebenarnya' => self::str($data['luas_sebenarnya'] ?? null),
   'sisa' => strtoupper(self::str($data['sisa'] ?? null)) ?: 'HABIS',
  ];

  $e = [];
  if (!in_array($d['dasar'], ['JUAL_BELI','HIBAH','WARIS'], true))
   $e['data.dasar'] = 'Dasar perubahan wajib dipilih (jual beli, hibah, atau waris).';
  if (strlen($d['nomor_surat']) < 5) $e['data.nomor_surat'] = 'Nomor surat wajib diisi.';
  if (strlen($d['nomor_surat']) > 80) $e['data.nomor_surat'] = 'Nomor surat terlalu panjang.';
  if (strlen($out['nama_pemohon']) < 3) $e['nama_pemohon'] = 'Nama pemohon wajib diisi.';
  if (!self::nikOk($d['nik_pemohon'], false))
   $e['data.nik_pemohon'] = 'NIK pemohon wajib diisi (16 digit).';
  if (strlen($d['nama_kades']) < 3) $e['data.nama_kades'] = 'Nama kepala desa wajib diisi.';
  if ($lama['nop'] === '') $e['data.lama.nop'] = 'NOP lama wajib diisi.';
  if ($lama['nama_wp'] === '') $e['data.lama.nama_wp'] = 'Nama WP lama wajib diisi.';
  if ($lama['luas_tanah'] < 0) $e['data.lama.luas_tanah'] = 'Luas tanah lama tidak boleh negatif.';
  if ($lama['luas_bangunan'] < 0) $e['data.lama.luas_bangunan'] = 'Luas bangunan lama tidak boleh negatif.';
  $minBaru = $out['type'] === 'PECAH' ? 2 : 1;
  if (count($baru) < $minBaru || count($baru) > 20)
   $e['data.baru'] = $out['type'] === 'PECAH'
    ? 'Pemecahan wajib berisi minimal 2 data baru (maksimal 20).'
    : 'Data baru wajib berisi minimal 1 data (maksimal 20).';
  foreach ($baru as $i => $b) {
   $nopDigits = preg_replace('/\D/', '', $b['nop']);
   if (!in_array($b['nop'], ['', '-', '0'], true) && strlen($nopDigits) !== 18)
    $e["data.baru.$i.nop"] = 'NOP objek #' . ($i + 1) . " harus 18 digit atau isi '-' jika belum ada.";
   if ($b['nama_wp'] === '') $e["data.baru.$i.nama_wp"] = 'Nama WP objek #' . ($i + 1) . ' wajib diisi.';
   if ($b['alamat'] === '') $e["data.baru.$i.alamat"] = 'Alamat objek #' . ($i + 1) . ' wajib diisi.';
   if ($b['luas_tanah'] === null || $b['luas_tanah'] <= 0)
    $e["data.baru.$i.luas_tanah"] = 'Luas tanah objek #' . ($i + 1) . ' harus lebih dari 0.';
   elseif ($b['luas_bangunan'] < 0 || $b['luas_bangunan'] > $b['luas_tanah'])
    $e["data.baru.$i.luas_bangunan"] = 'Luas bangunan objek #' . ($i + 1) . ' tidak boleh melebihi luas tanah.';
  }
  if ($d['luas_sebenarnya'] === '') $e['data.luas_sebenarnya'] = 'Luas sebenarnya wajib diisi.';
  if (!in_array($d['sisa'], ['HABIS', 'MASIH SISA'], true))
   $e['data.sisa'] = 'Keterangan sisa tidak sah.';
  if ($e) self::fail($e);

  $out['data'] = $d;
  $out['nop'] = $lama['nop'];
 }

 private static function mutasiPecahLegacy(array &$out, array $data): void {
  $out['legacy'] = true;
  if ($out['nama_pemohon'] === '')
   self::fail(['nama_pemohon' => 'Nama pemohon wajib diisi.']);
  if ($out['type'] === 'MUTASI') {
   $namaBaru = self::str($data['nama_baru'] ?? null);
   $out['data'] = $namaBaru !== '' ? ['nama_baru' => substr($namaBaru, 0, 150)] : [];
   return;
  }
  // PECAH lama: aturan persis sebelum paritas, kunci error sama.
  $e = [];
  if (!$out['nop']) $e['nop'] = 'NOP wajib diisi.';
  $dasar = strtoupper(self::str($data['dasar'] ?? null));
  if (!in_array($dasar, ['JUAL_BELI','HIBAH','WARIS'], true))
   $e['data.dasar'] = 'Dasar pemecahan tidak sah.';
  $bidangIn = is_array($data['bidang'] ?? null) ? array_values($data['bidang']) : [];
  if (count($bidangIn) < 2 || count($bidangIn) > 20)
   $e['data.bidang'] = 'Bidang hasil pemecahan wajib minimal 2 (maksimal 20).';
  $bidang = [];
  foreach ($bidangIn as $i => $b) {
   $b = is_array($b) ? $b : [];
   $row = [
    'nama_wp' => self::str($b['nama_wp'] ?? null),
    'alamat' => self::str($b['alamat'] ?? null),
    'luas_tanah' => self::num($b['luas_tanah'] ?? null),
    'luas_bangunan' => self::num($b['luas_bangunan'] ?? null),
   ];
   if ($row['nama_wp'] === '') $e["data.bidang.$i.nama_wp"] = 'Nama WP bidang wajib diisi.';
   if ($row['luas_tanah'] === null || $row['luas_tanah'] < 0)
    $e["data.bidang.$i.luas_tanah"] = 'Luas tanah bidang wajib diisi.';
   if ($row['luas_bangunan'] !== null && $row['luas_bangunan'] < 0)
    $e["data.bidang.$i.luas_bangunan"] = 'Luas bangunan bidang tidak boleh negatif.';
   $bidang[] = $row;
  }
  if ($e) self::fail($e);
  $out['data'] = ['dasar' => $dasar, 'bidang' => $bidang];
 }

 private static function spop(array &$out, array $data): void {
  $in = $data['spop'] ?? null;
  if (!is_array($in) || $in === []) {
   // SPOP lama: cukup nama pemohon, data lain disimpan apa adanya bila skalar.
   $out['legacy'] = true;
   if ($out['nama_pemohon'] === '')
    self::fail(['nama_pemohon' => 'Nama pemohon wajib diisi.']);
   $keep = [];
   foreach ($data as $k => $v)
    if (is_scalar($v) && $k !== 'sket_image') $keep[$k] = $v;
   $out['data'] = $keep;
   return;
  }

  $f = [];
  foreach (self::SPOP_KEYS as $k) $f[$k] = self::str($in[$k] ?? null);
  foreach (self::SPOP_DEFAULTS as $k => $v) if ($f[$k] === '') $f[$k] = $v;

  $e = [];
  foreach (self::SPOP_ENUMS as $k => $allowed)
   if (!in_array($f[$k], $allowed, true)) $e["data.spop.$k"] = 'Pilihan tidak sah.';
  foreach (self::SPOP_KEYS as $k)
   if (strlen($f[$k]) > 255) $e["data.spop.$k"] = 'Isian terlalu panjang.';

  $nopDigits = preg_replace('/\D/', '', $f['nop']);
  $wajibNop = in_array($f['transactionType'], ['PEMUTAKHIRAN','PENGHAPUSAN'], true);
  if ($wajibNop && strlen($nopDigits) < 13)
   $e['data.spop.nop'] = 'Untuk transaksi ini, NOP wajib diisi (minimal 13 digit).';
  elseif ($nopDigits !== '' && (strlen($nopDigits) < 13 || strlen($nopDigits) > 18))
   $e['data.spop.nop'] = 'Jika diisi, NOP minimal 13 digit dan maksimal 18 digit.';
  foreach (['nopBersama','nopAsal','noSpptLama'] as $k)
   if (strlen(preg_replace('/\D/', '', $f[$k])) > 18)
    $e["data.spop.$k"] = 'NOP maksimal 18 digit.';

  $wajib = [
   'namaJalanObjek' => 'Nama jalan objek wajib diisi.',
   'desaObjek' => 'Desa objek wajib diisi.',
   'rwObjek' => 'RW objek wajib diisi.',
   'rtObjek' => 'RT objek wajib diisi.',
   'namaSubjekPajak' => 'Nama subjek pajak wajib diisi.',
   'namaJalanSubjek' => 'Nama jalan subjek wajib diisi.',
   'desaSubjek' => 'Desa subjek wajib diisi.',
   'rwSubjek' => 'RW subjek wajib diisi.',
   'rtSubjek' => 'RT subjek wajib diisi.',
   'kabupaten' => 'Kabupaten subjek wajib diisi.',
   'kodePosSubjek' => 'Kode pos subjek wajib diisi.',
   'namaPenandatangan' => 'Nama penandatangan wajib diisi.',
  ];
  foreach ($wajib as $k => $msg) if ($f[$k] === '') $e["data.spop.$k"] = $msg;
  if (!self::nikOk($f['nomorKtp'], true))
   $e['data.spop.nomorKtp'] = "Nomor KTP wajib 16 digit atau isi '0' / '-'.";
  $luasTanah = self::num($f['luasTanah']);
  if ($luasTanah === null || $luasTanah <= 0)
   $e['data.spop.luasTanah'] = 'Luas tanah wajib diisi.';
  if ($f['tanggalTandaTangan'] !== ''
   && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['tanggalTandaTangan']))
   $e['data.spop.tanggalTandaTangan'] = 'Tanggal tanda tangan tidak sah.';

  if ($f['jenisTanah'] !== 'TANAH_KOSONG') {
   $positif = [
    'jumlahBangunan' => 'Jumlah bangunan wajib diisi.',
    'luasBangunan' => 'Luas bangunan wajib diisi.',
    'jumlahLantai' => 'Jumlah lantai wajib diisi.',
    'dayaListrik' => 'Daya listrik wajib diisi.',
   ];
   foreach ($positif as $k => $msg) {
    $v = self::num($f[$k]);
    if ($v === null || $v <= 0) $e["data.spop.$k"] = $msg;
   }
   if ($f['bangunanKe'] === '') $e['data.spop.bangunanKe'] = 'Urutan bangunan ke- wajib diisi.';
   if ($f['tahunDibangun'] === '') $e['data.spop.tahunDibangun'] = 'Tahun bangunan wajib diisi.';
   elseif (!preg_match('/^\d{4}$/', $f['tahunDibangun']))
    $e['data.spop.tahunDibangun'] = 'Tahun bangunan harus 4 digit.';
  }
  if ($e) self::fail($e);

  $out['data'] = ['spop' => $f];
  if ($out['nama_pemohon'] === '') $out['nama_pemohon'] = $f['namaSubjekPajak'];
  if (!$out['nop'] && $nopDigits !== '') $out['nop'] = $f['nop'];
  $out['alamat'] ??= trim($f['namaJalanSubjek'] . ', ' . $f['desaSubjek'], ', ');
 }

 /**
  * Data URI sket untuk pratinjau SPOP. Null bila tidak dikirim.
  * @throws ValidationException
  */
 public static function sketDataUri(Request $r): ?string {
  $uri = $r->input('data.sket_image');
  if ($uri === null || $uri === '') return null;
  if (!is_string($uri)
   || !preg_match('#^data:image/(png|jpe?g|webp|gif);base64,([A-Za-z0-9+/=\\s]+)$#', $uri, $m))
   self::fail(['data.sket_image' => 'Gambar sket tidak sah.']);
  $bin = base64_decode(preg_replace('/\s/', '', $m[2]), true);
  if ($bin === false || $bin === '' || strlen($bin) > 2 * 1024 * 1024
   || @getimagesizefromstring($bin) === false)
   self::fail(['data.sket_image' => 'Gambar sket tidak sah atau lebih dari 2 MB.']);
  return 'data:image/' . $m[1] . ';base64,' . base64_encode($bin);
 }
}
