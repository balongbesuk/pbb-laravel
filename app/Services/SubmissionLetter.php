<?php
namespace App\Services;
use App\Models\Submission;
use App\Models\VillageConfig;
use Illuminate\Support\Facades\Storage;

/**
 * Surat pengajuan BARU dan MUTASI/PECAH, dua halaman F4 seperti Next.js:
 * halaman 1 surat permohonan ke Kepala Bapenda, halaman 2 surat
 * keterangan desa berkop logo. Isi dibangun sekali sebagai daftar blok,
 * lalu dirender ke HTML cetak dan DOCX agar keduanya tidak berbeda isi.
 */
class SubmissionLetter {
 /** Payload ternormalisasi dari baris pengajuan tersimpan (termasuk lama). */
 public static function fromSubmission(Submission $s): array {
  $data = is_array($s->data) ? $s->data : [];
  $p = ['type' => $s->type, 'nama_pemohon' => (string) $s->nama_pemohon,
   'telepon' => $s->telepon, 'alamat' => $s->alamat, 'nop' => $s->nop,
   'keterangan' => $s->keterangan, 'data' => $data, 'legacy' => false];
  if ($s->type === 'MUTASI' && !isset($data['baru'])) {
   $p['legacy'] = true;
   $p['data'] = ['dasar' => $data['dasar'] ?? 'JUAL_BELI',
    'nomor_surat' => $data['nomor_surat'] ?? '', 'nama_kades' => $data['nama_kades'] ?? '',
    'nik_pemohon' => $data['nik_pemohon'] ?? '',
    'lama' => ['nop' => (string) ($s->nop ?? ''), 'nama_wp' => '', 'alamat' => '',
     'luas_tanah' => 0, 'luas_bangunan' => 0],
    'baru' => [['nop' => (string) ($s->nop ?? ''), 'nama_wp' => (string) ($data['nama_baru'] ?? ''),
     'alamat' => (string) ($s->alamat ?? ''), 'luas_tanah' => 0, 'luas_bangunan' => 0]],
    'luas_sebenarnya' => '', 'sisa' => 'HABIS'];
  }
  if ($s->type === 'PECAH' && !isset($data['baru']) && isset($data['bidang'])) {
   $p['legacy'] = true;
   $baru = [];
   foreach ((array) $data['bidang'] as $b)
    $baru[] = ['nop' => '', 'nama_wp' => (string) ($b['nama_wp'] ?? ''),
     'alamat' => (string) ($b['alamat'] ?? ''),
     'luas_tanah' => $b['luas_tanah'] ?? 0, 'luas_bangunan' => $b['luas_bangunan'] ?? 0];
   $p['data'] = ['dasar' => $data['dasar'] ?? 'JUAL_BELI',
    'nomor_surat' => $data['nomor_surat'] ?? '', 'nama_kades' => $data['nama_kades'] ?? '',
    'nik_pemohon' => $data['nik_pemohon'] ?? '',
    'lama' => ['nop' => (string) ($s->nop ?? ''), 'nama_wp' => '', 'alamat' => '',
     'luas_tanah' => 0, 'luas_bangunan' => 0],
    'baru' => $baru, 'luas_sebenarnya' => '', 'sisa' => 'HABIS'];
  }
  return $p;
 }

 public static function isLetterType(string $type): bool {
  return in_array($type, ['BARU', 'MUTASI', 'PECAH'], true);
 }

 /** Dokumen HTML cetak lengkap (F4, dua halaman). */
 public static function html(array $p, VillageConfig $cfg): string {
  $pages = self::pages($p, $cfg);
  $body = '';
  foreach ($pages as $blocks) {
   $body .= '<div class="letter-page">';
   foreach ($blocks as $b) $body .= self::htmlBlock($b, $cfg);
   $body .= '</div>';
  }
  $title = $p['type'] === 'BARU' ? 'Cetak Pengajuan SPPT Baru' : 'Cetak Pengajuan Mutasi/Pemecahan';
  return '<!doctype html><html lang="id"><head><meta charset="utf-8"/>'
   . '<meta name="viewport" content="width=device-width,initial-scale=1"/><title>'
   . self::e($title . ' - ' . $p['nama_pemohon']) . '</title><style>' . self::css()
   . '</style></head><body><div class="letter-stack">' . $body . '</div></body></html>';
 }

 /** Isi biner DOCX dua halaman F4, logo desa tertanam bila ada. */
 public static function docx(array $p, VillageConfig $cfg): string {
  $logo = self::logoFile($cfg);
  if ($logo && $logo[1] === 'webp') $logo = null;
  $body = '';
  foreach (self::pages($p, $cfg) as $i => $blocks) {
   if ($i > 0) $body .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
   foreach ($blocks as $b) $body .= self::docxBlock($b, $cfg, $logo !== null);
  }
  return self::zipDocx($body, $logo, 'Pengajuan ' . $p['type'] . ' ' . $p['nama_pemohon']);
 }

 // ---------------------------------------------------------------- isi

 private static function pages(array $p, VillageConfig $cfg): array {
  return $p['type'] === 'BARU' ? self::pagesBaru($p, $cfg) : self::pagesMutasi($p, $cfg);
 }

 private static function head(array $left, VillageConfig $cfg): array {
  $kab = (string) ($cfg->kabupaten ?? '');
  return ['head', $left, [
   'Kepada Yth.',
   [['t' => 'Kepala Badan Pendapatan Daerah', 'b' => 1]],
   [['t' => 'Kabupaten ' . $kab, 'b' => 1]],
   'di -',
   [['t' => implode(' ', preg_split('//u', $kab, -1, PREG_SPLIT_NO_EMPTY) ?: []), 'b' => 1, 'indent' => 1]],
  ]];
 }

 private static function kop(VillageConfig $cfg): array {
  return ['kop'];
 }

 private static function suratKeteranganHead(array $p, VillageConfig $cfg): array {
  $d = $p['data'];
  $desa = (string) ($cfg->nama_desa ?? '');
  return [
   self::kop($cfg),
   ['center', [['t' => 'SURAT KETERANGAN', 'b' => 1, 'u' => 1, 'size' => 16]], 30],
   ['center', 'Nomor : ' . (($d['nomor_surat'] ?? '') ?: '.... / .... / .... / ....'), 28],
   ['p', 'Yang bertanda tangan di bawah ini :'],
   ['kv', [
    ['Nama', ($d['nama_kades'] ?? '') ?: '(diisi Nama Kepala Desa)'],
    ['Jabatan', 'Kepala Desa / Lurah ' . $desa],
   ]],
   ['p', 'Menerangkan dengan sebenarnya bahwa :', 'gap'],
   ['kv', [
    ['Nama', [['t' => $p['nama_pemohon'], 'b' => 1, 'upper' => 1]]],
    ['NIK', ($d['nik_pemohon'] ?? '') ?: '..............................'],
    ['Telp', ($p['telepon'] ?? '') ?: '(Nomor Telp aktif)'],
   ]],
  ];
 }

 private static function sigKades(array $p, VillageConfig $cfg): array {
  $desa = (string) ($cfg->nama_desa ?? '');
  return ['sig', [
   $desa . ', ' . self::tanggal(),
   'Kepala Desa ' . $desa,
   [['t' => ($p['data']['nama_kades'] ?? '') ?: '................', 'b' => 1, 'u' => 1]],
  ]];
 }

 private static function pagesBaru(array $p, VillageConfig $cfg): array {
  $d = $p['data'];
  $desa = (string) ($cfg->nama_desa ?? '');
  $kec = (string) ($cfg->kecamatan ?? '');
  $kab = (string) ($cfg->kabupaten ?? '');
  $year = now('Asia/Jakarta')->format('Y');
  $page1 = [
   self::head([
    'Lampiran : 1 (Satu) berkas',
    'Perihal : Pengajuan data/Obyek Pajak Baru atas',
    [['t' => 'SPPT PBB Tahun ' . $year, 'labelIndent' => 1]],
   ], $cfg),
   ['p', 'Yang bertanda tangan di bawah ini :', 'gap'],
   ['kv', [
    ['Nama Wajib Pajak', [['t' => $p['nama_pemohon'], 'b' => 1, 'upper' => 1]]],
    ['Alamat', [['t' => (string) ($d['objek_alamat'] ?? ''), 'upper' => 1]]],
    ['Nomor Telpon', ($p['telepon'] ?? '') ?: '-'],
   ]],
   ['p', 'Dengan ini mengajukan permohonan Data Baru atas Obyek Pajak :', 'gap'],
   ['kv', [
    ['Nama Jalan', [['t' => (string) ($d['objek_alamat'] ?? ''), 'upper' => 1]]],
    ['Kel/Desa', [['t' => 'Desa ' . $desa . ',', 'upper' => 1]]],
    ['Kecamatan', [['t' => $kec, 'upper' => 1]]],
    ['Kabupaten', [['t' => $kab, 'upper' => 1]]],
   ]],
   ['p', 'Karena sampai saat ini obyek pajak tersebut belum pernah dikenakan Pajak Bumi dan '
    . 'Bangunan (belum pernah diterbitkan SPPT PBB-nya)', 'gap-indent'],
   ['p', 'Untuk kelengkapan dan proses lebih lanjut, bersama ini kami sertakan:', 'gap'],
   ['ol', [
    'Fotocopy KTP / Kartu Keluarga / Identitas lainnya *)',
    'SPPT dan Tanda Bukti Pembayaran (STTS) PBB tahun terakhir',
    'Tidak mempunyai tunggakan PBB 5 tahun terakhir (dikeluarkan oleh Dinas)',
    'SPOP dan LSPOP yang telah diisi dan ditandatangani',
    ['Fotocopy salah satu surat tanah dan bangunan, antara lain:',
     ['Sertifikat tanah', 'Akta Jual Beli', 'Akta Waris', 'Izin Mendirikan Bangunan (IMB)']],
    'Surat Keterangan Kepala Desa/Lurah',
   ]],
   ['p', 'Demikian atas perhatiannya, kami sampaikan terima kasih.', 'gap'],
   ['sig', [
    $kab . ', ' . self::tanggal(),
    'Pemohon,',
    [['t' => $p['nama_pemohon'] ?: '................', 'b' => 1, 'u' => 1, 'upper' => 1]],
   ]],
  ];
  $page2 = [
   ...self::suratKeteranganHead($p, $cfg),
   ['p', ['Mengajukan ', ['t' => 'penerbitan SPPT PBB baru', 'b' => 1],
    ' (belum pernah terbit SPPT sama sekali) dengan data sebagai berikut :'], 'gap'],
   ['kv', [
    ['NOP', ': ..................................'],
    ['Nama', [['t' => (string) ($d['objek_nama'] ?? ''), 'b' => 1, 'upper' => 1]]],
    ['Alamat', [['t' => (string) ($d['objek_alamat'] ?? ''), 'upper' => 1]]],
    ['Luas Tanah / Bangunan', [[
     ['t' => self::num($d['luas_tanah'] ?? 0), 'b' => 1], ' m² / ',
     ['t' => self::num($d['luas_bangunan'] ?? 0), 'b' => 1], ' m²']]],
   ]],
   ['p', 'Demikian surat ini dibuat, untuk dipergunakan sebagaimana mestinya.', 'big-gap'],
   self::sigKades($p, $cfg),
  ];
  return [$page1, $page2];
 }

 private static function pagesMutasi(array $p, VillageConfig $cfg): array {
  $d = $p['data'];
  $desa = (string) ($cfg->nama_desa ?? '');
  $lama = is_array($d['lama'] ?? null) ? $d['lama'] : [];
  $baru = is_array($d['baru'] ?? null) ? array_values($d['baru']) : [];
  $year = now('Asia/Jakarta')->format('Y');
  $dasar = str_replace('_', ' ', (string) ($d['dasar'] ?? ''));

  $page1 = [
   self::head([
    'Perihal : Perubahan Mutasi/Pemecahan',
    [['t' => 'Objek/Subjek PBB Tahun ' . $year, 'labelIndent' => 1]],
   ], $cfg),
   ['p', ['Sehubungan dengan terjadinya: ',
     ['t' => $dasar, 'b' => 1, 'u' => 1, 'i' => 1, 'upper' => 1],
     ' ... ',
     ['t' => (string) ($lama['nama_wp'] ?? ''), 'b' => 1, 'u' => 1, 'i' => 1, 'upper' => 1],
     ' ... *), kami mohon untuk diadakan perubahan data Objek/Subjek PBB sebagai berikut:'],
    'gap-indent'],
   ['section', 'Lama:'],
   ['kv', [
    ['1. NOP SPPT', [['t' => (string) ($lama['nop'] ?? ''), 'mono' => 1]]],
    ['Nama Wajib Pajak', [['t' => (string) ($lama['nama_wp'] ?? ''), 'b' => 1, 'upper' => 1]]],
    ['Alamat', [['t' => (string) ($lama['alamat'] ?? ''), 'upper' => 1]]],
    ['Luas Tanah', [[['t' => self::num($lama['luas_tanah'] ?? 0), 'b' => 1], ' m²']]],
    ['Luas Bangunan', [[['t' => self::num($lama['luas_bangunan'] ?? 0), 'b' => 1], ' m²']]],
   ]],
   ['section', 'Baru:'],
  ];
  foreach ($baru as $i => $b) {
   $page1[] = ['kv', [
    [($i + 1) . '. NOP SPPT', [['t' => ($b['nop'] ?? '') ?: '-', 'mono' => 1]]],
    ['Nama Wajib Pajak', [['t' => ($b['nama_wp'] ?? '') ?: '................', 'b' => 1, 'upper' => 1]]],
    ['Alamat', [['t' => ($b['alamat'] ?? '') ?: '................', 'upper' => 1]]],
    ['Luas Tanah', [[['t' => self::num($b['luas_tanah'] ?? null), 'b' => 1], ' m²']]],
    ['Luas Bangunan', [[['t' => self::num($b['luas_bangunan'] ?? null), 'b' => 1], ' m²']]],
   ], $i > 0 ? 'gap' : null];
  }
  $page1[] = ['p', [[
    ['t' => 'Luas Tanah dan Bangunan sebenarnya saat ini: '
     . (($d['luas_sebenarnya'] ?? '') ?: '........ m²') . ', dan saat ini sisa: ', 'b' => 1],
    ['t' => ($d['sisa'] ?? '') ?: 'HABIS', 'b' => 1, 'u' => 1, 'upper' => 1],
    ['t' => '.', 'b' => 1]]], 'big-gap'];
  $page1[] = ['p', 'Untuk kelengkapan dan proses lebih lanjut, bersama ini kami sertakan:', 'big-gap'];
  $page1[] = ['ol', [
   'Fotocopy KTP / Kartu Keluarga / Identitas lainnya *)',
   'SPPT dan Tanda Bukti Pembayaran (STTS) PBB tahun terakhir',
   'Tidak mempunyai tunggakan PBB 5 tahun terakhir (dikeluarkan oleh Dinas)',
   'SPOP dan LSPOP yang telah diisi dan ditandatangani',
   ['Fotocopy salah satu surat tanah dan bangunan, antara lain:',
    ['Sertifikat tanah', 'Akta Jual Beli', 'Akta Waris', 'Izin Mendirikan Bangunan (IMB)']],
   'Alas hak tanah / Akta Jual Beli / Surat Hibah / Surat Waris / Surat Tanah *)',
   'KTP dan KK pihak-pihak terkait *)',
  ]];
  $page1[] = ['sig', [
   $desa . ', ' . self::tanggal(),
   'Hormat kami,',
   [['t' => $p['nama_pemohon'] ?: '................', 'b' => 1, 'u' => 1, 'upper' => 1]],
  ]];

  $page2 = [
   ...self::suratKeteranganHead($p, $cfg),
   ['p', 'Mengajukan perubahan SPPT PBB (Mutasi/Pembetulan) sebagai berikut:', 'gap'],
   ['kv', [
    ['NOP', [['t' => (string) ($lama['nop'] ?? ''), 'mono' => 1]]],
    ['Luas Tanah', [[['t' => self::num($lama['luas_tanah'] ?? 0), 'b' => 1], ' M²']]],
    ['Luas Bangunan', [[['t' => self::num($lama['luas_bangunan'] ?? 0), 'b' => 1], ' M²']]],
   ]],
   ['p', 'Dimutasi / diubah menjadi :', 'gap'],
  ];
  foreach ($baru as $i => $b) {
   $page2[] = ['kv', [
    ['Nama', [['t' => ($b['nama_wp'] ?? '') ?: '.......................', 'b' => 1, 'upper' => 1]]],
    ['Alamat Objek', [['t' => ($b['alamat'] ?? '') ?: '(diisi jika ada perubahan)', 'upper' => 1]]],
    ['Luas Tanah', [[['t' => self::num($b['luas_tanah'] ?? null), 'b' => 1], ' M²']]],
    ['Luas Bangunan', [[['t' => self::num($b['luas_bangunan'] ?? null), 'b' => 1], ' M²']]],
   ], $i > 0 ? 'gap' : null];
  }
  $page2[] = ['p', 'Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.', 'big-gap'];
  $page2[] = self::sigKades($p, $cfg);
  return [$page1, $page2];
 }

 // ---------------------------------------------------------------- HTML

 private static function e(?string $v): string {
  return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
 }

 /** Ratakan nilai menjadi daftar segmen teks. */
 private static function segments(mixed $v): array {
  if (is_string($v) || is_numeric($v)) return [(string) $v];
  if (!is_array($v)) return [''];
  if (isset($v['t'])) return [$v];
  $out = [];
  foreach ($v as $item) $out = [...$out, ...self::segments($item)];
  return $out ?: [''];
 }

 private static function htmlSegments(mixed $v): string {
  $out = '';
  foreach (self::segments($v) as $s) {
   if (is_string($s)) { $out .= self::e($s); continue; }
   $cls = [];
   if (!empty($s['b'])) $cls[] = 'font-bold';
   if (!empty($s['u'])) $cls[] = 'underline';
   if (!empty($s['i'])) $cls[] = 'italic';
   if (!empty($s['upper'])) $cls[] = 'uppercase';
   if (!empty($s['mono'])) $cls[] = 'font-mono';
   if (!empty($s['indent'])) $cls[] = 'letter-city-indent';
   if (!empty($s['labelIndent'])) $cls[] = 'letter-label-indent';
   $style = !empty($s['size']) ? ' style="font-size:' . (int) $s['size'] . 'pt;letter-spacing:2px"' : '';
   $out .= $cls || $style
    ? '<span class="' . implode(' ', $cls) . '"' . $style . '>' . self::e($s['t']) . '</span>'
    : self::e($s['t']);
  }
  return $out;
 }

 private static function htmlBlock(array $b, VillageConfig $cfg): string {
  switch ($b[0]) {
   case 'head':
    $left = implode('', array_map(fn($l) => '<p>' . self::htmlSegments($l) . '</p>', $b[1]));
    $right = implode('', array_map(fn($l) => '<p>' . self::htmlSegments($l) . '</p>', $b[2]));
    return '<table class="letter-header-grid"><tbody><tr>'
     . '<td class="letter-left-head">' . $left . '</td>'
     . '<td class="letter-right-head">' . $right . '</td></tr></tbody></table>';
   case 'kop':
    $logo = self::logoDataUri($cfg);
    $img = $logo ? '<img src="' . self::e($logo) . '" class="letter-kop-logo" alt=""/>' : '';
    $kontak = self::kontakLine($cfg);
    return '<div class="letter-kop"><div class="letter-kop-flex">' . $img
     . '<div class="letter-kop-text">'
     . '<p class="font-bold uppercase">PEMERINTAH KABUPATEN ' . self::e($cfg->kabupaten) . '</p>'
     . '<p class="font-bold uppercase">KECAMATAN ' . self::e($cfg->kecamatan) . '</p>'
     . '<p class="font-bold" style="font-size:14pt;letter-spacing:1px">KANTOR DESA '
     . self::e($cfg->nama_desa) . '</p>'
     . ($cfg->alamat_kantor ? '<p class="letter-kop-address">' . self::e($cfg->alamat_kantor) . '</p>' : '')
     . ($kontak ? '<p class="letter-kop-address">' . self::e($kontak) . '</p>' : '')
     . '</div></div></div>';
   case 'center':
    return '<div class="letter-center" style="margin-bottom:' . (int) ($b[2] ?? 0) . 'px"><p>'
     . self::htmlSegments($b[1]) . '</p></div>';
   case 'section':
    return '<p class="letter-section-title">' . self::e($b[1]) . '</p>';
   case 'p':
    $cls = match ($b[2] ?? null) {
     'gap' => 'letter-block-gap',
     'big-gap' => 'letter-big-gap',
     'gap-indent' => 'letter-block-gap letter-indent',
     default => '',
    };
    return '<p' . ($cls ? ' class="' . $cls . '"' : '') . '>' . self::htmlSegments($b[1]) . '</p>';
   case 'kv':
    $rows = '';
    foreach ($b[1] as $row)
     $rows .= '<tr><td>' . self::e($row[0]) . '</td><td>:</td><td>'
      . self::htmlSegments($row[1]) . '</td></tr>';
    return '<div class="letter-table-wrap' . (($b[2] ?? null) === 'gap' ? ' letter-block-gap' : '')
     . '"><table class="letter-table"><tbody>' . $rows . '</tbody></table></div>';
   case 'ol':
    $items = '';
    foreach ($b[1] as $item) {
     if (is_array($item)) {
      $sub = implode('', array_map(fn($s) => '<li>' . self::e($s) . '</li>', $item[1]));
      $items .= '<li>' . self::e($item[0]) . '<ul class="letter-list-disc">' . $sub . '</ul></li>';
     } else $items .= '<li>' . self::e($item) . '</li>';
    }
    return '<ol class="letter-list">' . $items . '</ol>';
   case 'sig':
    $lines = $b[1];
    $last = array_pop($lines);
    $out = '<div class="letter-signature">';
    foreach ($lines as $i => $l)
     $out .= '<p' . ($i > 0 ? ' class="letter-block-gap"' : '') . '>'
      . self::htmlSegments($l) . '</p>';
    return $out . '<div class="letter-sign-space"></div><p>' . self::htmlSegments($last) . '</p></div>';
  }
  return '';
 }

 private static function kontakLine(VillageConfig $cfg): string {
  $parts = [];
  if (!empty($cfg->email)) $parts[] = 'E-mail: ' . $cfg->email;
  if (!empty($cfg->kode_pos)) $parts[] = 'Kode Pos: ' . $cfg->kode_pos;
  return implode(' | ', $parts);
 }

 private static function css(): string {
  return <<<'CSS'
@page{size:215mm 330mm;margin:14mm}*{box-sizing:border-box}
body{margin:0;padding:20px;background:#f3f4f6;color:#000;font-family:"Times New Roman",Times,serif}
p{margin:0}.letter-stack{display:flex;flex-direction:column;gap:32px;align-items:center}
.letter-page{width:215mm;min-height:330mm;padding:18mm 20mm;background:#fff;color:#000;border:1px solid #d4d4d8;box-shadow:0 10px 30px rgba(0,0,0,.1);font-size:12pt;line-height:1.35}
.letter-header-grid{width:100%;border-collapse:collapse;margin-bottom:24px}
.letter-header-grid td{vertical-align:top}.letter-left-head{width:55%;padding-right:28px}.letter-right-head{width:45%}
.letter-indent{text-indent:40px}.letter-label-indent{padding-left:54px}
.letter-city-indent{padding-left:32px;letter-spacing:2px}
.letter-section-title{margin-top:18px;font-weight:700;text-transform:uppercase}
.letter-table-wrap{padding-left:24px}.letter-table{width:100%;border-collapse:collapse;margin-top:6px}
.letter-table td{padding:2px 0;vertical-align:top}
.letter-table td:first-child{width:185px}.letter-table td:nth-child(2){width:14px}
.letter-block-gap{margin-top:16px}.letter-big-gap{margin-top:28px}
.letter-list{margin:6px 0 0;padding-left:22px}.letter-list li{margin-bottom:4px}
.letter-list-disc{margin:4px 0 0;padding-left:22px;list-style:disc}
.letter-signature{margin-top:42px;padding-right:48px;text-align:right}.letter-sign-space{height:84px}
.letter-kop{border-bottom:3px double #000;margin-bottom:28px;padding-bottom:8px}
.letter-kop-flex{display:flex;align-items:center;gap:18px}
.letter-kop-logo{width:78px;height:auto;object-fit:contain;flex-shrink:0}
.letter-kop-text{flex:1;text-align:center}.letter-kop-address{font-size:9pt;font-style:italic}
.letter-center{text-align:center}
.font-bold{font-weight:700}.underline{text-decoration:underline}.italic{font-style:italic}
.uppercase{text-transform:uppercase}.font-mono{font-family:"Courier New",Courier,monospace}
@media print{body{background:#fff;padding:0}.letter-stack{gap:0}
.letter-page{border:none;box-shadow:none;margin:0;page-break-after:always}
.letter-page:last-child{page-break-after:auto}}
CSS;
 }

 // ---------------------------------------------------------------- logo

 /** Berkas logo desa dari disk public: [bin, ekstensi, mime] atau null. */
 public static function logoFile(VillageConfig $cfg): ?array {
  $path = $cfg->logo_path ?? null;
  if (!$path) return null;
  try {
   if (!Storage::disk('public')->exists($path)) return null;
   $bin = Storage::disk('public')->get($path);
  } catch (\Throwable) {
   return null;
  }
  if (!$bin) return null;
  $info = @getimagesizefromstring($bin);
  if ($info === false) return null;
  $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif',
   'image/webp' => 'webp'][$info['mime']] ?? null;
  return $ext ? [$bin, $ext, $info['mime'], $info[0], $info[1]] : null;
 }

 public static function logoDataUri(VillageConfig $cfg): ?string {
  $logo = self::logoFile($cfg);
  return $logo ? 'data:' . $logo[2] . ';base64,' . base64_encode($logo[0]) : null;
 }

 public static function logoUrl(VillageConfig $cfg): ?string {
  return ($cfg->logo_path && Storage::disk('public')->exists($cfg->logo_path))
   ? Storage::disk('public')->url($cfg->logo_path) : null;
 }

 // ---------------------------------------------------------------- DOCX

 private static function x(?string $v): string {
  return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
 }

 private static function docxRuns(mixed $v, array $base = []): string {
  $out = '';
  foreach (self::segments($v) as $s) {
   $o = $base;
   $text = is_string($s) ? $s : (string) ($s['t'] ?? '');
   if (is_array($s)) {
    foreach (['b','i','u'] as $k) if (!empty($s[$k])) $o[$k] = 1;
    if (!empty($s['upper'])) $text = strtoupper($text);
    if (!empty($s['size'])) $o['sz'] = (int) $s['size'] * 2;
    if (!empty($s['mono'])) $o['font'] = 'Courier New';
    if (!empty($s['labelIndent'])) $text = '            ' . $text;
    if (!empty($s['indent'])) $text = '        ' . $text;
   }
   $rPr = '<w:rFonts w:ascii="' . ($o['font'] ?? 'Times New Roman')
    . '" w:hAnsi="' . ($o['font'] ?? 'Times New Roman') . '"/>';
   if (!empty($o['b'])) $rPr .= '<w:b/>';
   if (!empty($o['i'])) $rPr .= '<w:i/>';
   if (!empty($o['u'])) $rPr .= '<w:u w:val="single"/>';
   $sz = (int) ($o['sz'] ?? 24);
   $rPr .= '<w:sz w:val="' . $sz . '"/><w:szCs w:val="' . $sz . '"/>';
   $out .= '<w:r><w:rPr>' . $rPr . '</w:rPr><w:t xml:space="preserve">'
    . self::x($text) . '</w:t></w:r>';
  }
  return $out;
 }

 private static function docxP(mixed $v, array $o = []): string {
  $pPr = '';
  if (!empty($o['align'])) $pPr .= '<w:jc w:val="' . $o['align'] . '"/>';
  $before = (int) ($o['before'] ?? 0);
  $after = (int) ($o['after'] ?? 0);
  if ($before || $after) $pPr .= '<w:spacing w:before="' . $before . '" w:after="' . $after . '"/>';
  if (!empty($o['indent'])) $pPr .= '<w:ind w:left="' . (int) $o['indent'] . '"/>';
  if (!empty($o['firstLine'])) $pPr .= '<w:ind w:firstLine="' . (int) $o['firstLine'] . '"/>';
  if (!empty($o['borderBottom']))
   $pPr .= '<w:pBdr><w:bottom w:val="double" w:sz="6" w:space="1" w:color="000000"/></w:pBdr>';
  return '<w:p>' . ($pPr ? '<w:pPr>' . $pPr . '</w:pPr>' : '')
   . self::docxRuns($v, $o) . '</w:p>';
 }

 private static function docxTable(array $rows, array $widths, bool $bottomDouble = false): string {
  $grid = implode('', array_map(fn($w) => '<w:gridCol w:w="' . (int) $w . '"/>', $widths));
  $tblPr = '<w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblLayout w:type="fixed"/>'
   . '<w:tblBorders>';
  foreach (['top','left','right','insideH','insideV'] as $side)
   $tblPr .= '<w:' . $side . ' w:val="nil" w:sz="0" w:space="0" w:color="auto"/>';
  $tblPr .= $bottomDouble
   ? '<w:bottom w:val="double" w:sz="6" w:space="0" w:color="000000"/>'
   : '<w:bottom w:val="nil" w:sz="0" w:space="0" w:color="auto"/>';
  $tblPr .= '</w:tblBorders></w:tblPr>';
  $out = '<w:tbl>' . $tblPr . '<w:tblGrid>' . $grid . '</w:tblGrid>';
  foreach ($rows as $row) {
   $out .= '<w:tr>';
   foreach (array_values($row) as $ci => $cell) {
    $out .= '<w:tc><w:tcPr><w:tcW w:w="' . (int) ($widths[$ci] ?? 2000)
     . '" w:type="dxa"/></w:tcPr>' . $cell . '</w:tc>';
   }
   $out .= '</w:tr>';
  }
  return $out . '</w:tbl>';
 }

 private static function docxBlock(array $b, VillageConfig $cfg, bool $hasLogo): string {
  switch ($b[0]) {
   case 'head':
    $cell = fn(array $lines) => implode('', array_map(fn($l) => self::docxP($l), $lines));
    return self::docxTable([[$cell($b[1]), $cell($b[2])]], [5600, 4600])
     . self::docxP('');
   case 'kop':
    $kontak = self::kontakLine($cfg);
    $text = self::docxP([['t' => 'PEMERINTAH KABUPATEN ' . strtoupper((string) $cfg->kabupaten),
       'b' => 1, 'size' => 13]], ['align' => 'center'])
     . self::docxP([['t' => 'KECAMATAN ' . strtoupper((string) $cfg->kecamatan),
       'b' => 1, 'size' => 13]], ['align' => 'center'])
     . self::docxP([['t' => 'KANTOR DESA ' . strtoupper((string) $cfg->nama_desa),
       'b' => 1, 'size' => 16]], ['align' => 'center'])
     . ($cfg->alamat_kantor ? self::docxP($cfg->alamat_kantor,
       ['align' => 'center', 'i' => 1, 'sz' => 18]) : '')
     . ($kontak ? self::docxP($kontak, ['align' => 'center', 'i' => 1, 'sz' => 18]) : '');
    $logoCell = $hasLogo
     ? '<w:p><w:pPr><w:jc w:val="center"/></w:pPr>' . self::docxImageRun() . '</w:p>'
     : self::docxP('');
    return self::docxTable([[$logoCell, $text]], [1600, 8600], true)
     . self::docxP('') . self::docxP('');
   case 'center':
    return self::docxP($b[1], ['align' => 'center', 'after' => (int) ($b[2] ?? 0) * 15]);
   case 'section':
    return self::docxP([['t' => strtoupper($b[1]), 'b' => 1]], ['before' => 240]);
   case 'p':
    $o = match ($b[2] ?? null) {
     'gap' => ['before' => 200],
     'big-gap' => ['before' => 360],
     'gap-indent' => ['before' => 200, 'firstLine' => 567, 'align' => 'both'],
     default => [],
    };
    return self::docxP($b[1], $o);
   case 'kv':
    $rows = [];
    foreach ($b[1] as $row)
     $rows[] = [self::docxP($row[0]), self::docxP(':'), self::docxP($row[1])];
    return self::docxTable($rows, [3000, 300, 6900]);
   case 'ol':
    $out = '';
    foreach (array_values($b[1]) as $i => $item) {
     if (is_array($item)) {
      $out .= self::docxP(($i + 1) . '. ' . $item[0], ['indent' => 400]);
      foreach ($item[1] as $sub) $out .= self::docxP('- ' . $sub, ['indent' => 800]);
     } else $out .= self::docxP(($i + 1) . '. ' . $item, ['indent' => 400]);
    }
    return $out;
   case 'sig':
    $lines = $b[1];
    $last = array_pop($lines);
    $out = '';
    foreach ($lines as $i => $l)
     $out .= self::docxP($l, ['align' => 'right', 'before' => $i === 0 ? 600 : 200]);
    return $out . self::docxP('', ['after' => 1200])
     . self::docxP($last, ['align' => 'right']);
  }
  return '';
 }

 private static function docxImageRun(): string {
  // Kotak 80x80 px seperti Next.js, relasi rId2 ke word/media/logo.*
  $emu = 80 * 9525;
  return '<w:r><w:drawing>'
   . '<wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0">'
   . '<wp:extent cx="' . $emu . '" cy="' . $emu . '"/>'
   . '<wp:docPr id="1" name="Logo Desa"/>'
   . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
   . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
   . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
   . '<pic:nvPicPr><pic:cNvPr id="0" name="logo"/><pic:cNvPicPr/></pic:nvPicPr>'
   . '<pic:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="rId2"/>'
   . '<a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
   . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $emu . '" cy="' . $emu . '"/></a:xfrm>'
   . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
   . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
 }

 private static function zipDocx(string $body, ?array $logo, string $title): string {
  // WebP tidak didukung Word dengan andal, logo format itu dilewati di DOCX.
  if ($logo && $logo[1] === 'webp') $logo = null;
  $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
   . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
   . $body
   . '<w:sectPr><w:pgSz w:w="12189" w:h="18709"/>'
   . '<w:pgMar w:top="720" w:right="1000" w:bottom="720" w:left="1000"/></w:sectPr>'
   . '</w:body></w:document>';
  $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
   . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
   . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
   . '<Default Extension="xml" ContentType="application/xml"/>'
   . ($logo ? '<Default Extension="' . $logo[1] . '" ContentType="' . $logo[2] . '"/>' : '')
   . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
   . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
   . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>';
  $docRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
   . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
   . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
   . ($logo ? '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/logo.' . $logo[1] . '"/>' : '')
   . '</Relationships>';
  $files = [
   '[Content_Types].xml' => $types,
   '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
   'word/_rels/document.xml.rels' => $docRels,
   'word/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
    . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman"/>'
    . '<w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:rPrDefault></w:docDefaults>'
    . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style></w:styles>',
   'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
    . 'xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'
    . self::x($title) . '</dc:title></cp:coreProperties>',
   'word/document.xml' => $document,
  ];
  if ($logo) $files['word/media/logo.' . $logo[1]] = $logo[0];

  $tmp = tempnam(sys_get_temp_dir(), 'docx');
  $zip = new \ZipArchive();
  if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true)
   throw new \RuntimeException('Gagal membuat berkas DOCX.');
  foreach ($files as $name => $content) $zip->addFromString($name, $content);
  $zip->close();
  $bin = file_get_contents($tmp);
  @unlink($tmp);
  return $bin;
 }

 // ---------------------------------------------------------------- umum

 private static function num(mixed $v): string {
  if ($v === null || $v === '' || !is_numeric($v)) return '....';
  return rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
 }

 private static function tanggal(): string {
  $bulan = [1 => 'Januari','Februari','Maret','April','Mei','Juni','Juli',
   'Agustus','September','Oktober','November','Desember'];
  $d = now('Asia/Jakarta');
  return $d->format('j') . ' ' . $bulan[(int) $d->format('n')] . ' ' . $d->format('Y');
 }
}
