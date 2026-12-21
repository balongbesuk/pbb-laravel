<?php
namespace App\Services;
use App\Models\Submission;
use App\Models\VillageConfig;

/**
 * Generator .docx murni ZipArchive (tanpa dependensi) untuk dokumen
 * pengajuan SPOP/LSPOP/MUTASI/PECAH, mengikuti pola XlsxWriter.
 * Isi: kop desa, tabel data pengajuan, rincian khusus per jenis
 * (nama baru untuk MUTASI, daftar bidang untuk PECAH), pernyataan,
 * dan blok tanda tangan pemohon + kepala desa.
 */
class SubmissionDocx {
 private const LABEL = [
  'SPOP' => 'Surat Pemberitahuan Objek Pajak (SPOP)',
  'LSPOP' => 'Lampiran Surat Pemberitahuan Objek Pajak (LSPOP)',
  'MUTASI' => 'Mutasi / Balik Nama SPPT',
  'PECAH' => 'Pemecahan SPPT',
 ];
 private const DASAR = ['JUAL_BELI' => 'Jual Beli', 'HIBAH' => 'Hibah', 'WARIS' => 'Waris'];

 /** Nama file unduhan, mis. pengajuan-pecah-PECAH-20261221-ABC123.docx */
 public static function filename(Submission $s): string {
  $code = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) ($s->code ?: $s->id));
  return 'pengajuan-' . strtolower((string) $s->type) . '-' . $code . '.docx';
 }

 /** Kembalikan isi biner .docx. */
 public static function make(Submission $s, ?VillageConfig $cfg = null): string {
  $cfg ??= VillageConfig::current();
  $data = is_array($s->data) ? $s->data : [];
  $body = '';

  // Kop surat desa.
  if ($cfg->kabupaten) $body .= self::p('PEMERINTAH KABUPATEN ' . strtoupper($cfg->kabupaten), ['b' => 1, 'sz' => 26, 'align' => 'center', 'after' => 0]);
  if ($cfg->kecamatan) $body .= self::p('KECAMATAN ' . strtoupper($cfg->kecamatan), ['b' => 1, 'sz' => 26, 'align' => 'center', 'after' => 0]);
  $body .= self::p('DESA ' . strtoupper($cfg->nama_desa ?: '-'), ['b' => 1, 'sz' => 32, 'align' => 'center', 'after' => 0]);
  if ($cfg->alamat_kantor) $body .= self::p($cfg->alamat_kantor, ['sz' => 20, 'align' => 'center', 'after' => 60]);
  $body .= self::p('', ['borderBottom' => 1, 'after' => 240]);

  $body .= self::p('FORMULIR PENGAJUAN', ['b' => 1, 'sz' => 28, 'align' => 'center', 'after' => 0]);
  $body .= self::p(self::LABEL[$s->type] ?? (string) $s->type, ['b' => 1, 'sz' => 24, 'align' => 'center', 'after' => 240]);

  // Data utama pengajuan.
  $rows = [
   ['Kode Pengajuan', $s->code],
   ['Tanggal Pengajuan', $s->created_at?->format('d-m-Y H:i')],
   ['Status', $s->status],
   ['NOP', $s->nop ?: '-'],
   ['Nama Pemohon', $s->nama_pemohon],
   ['Alamat', $s->alamat ?: '-'],
   ['No. Telepon/WA', $s->telepon ?: '-'],
  ];
  if ($s->type === 'MUTASI') $rows[] = ['Nama Pemilik Baru', $data['nama_baru'] ?? '-'];
  if ($s->type === 'PECAH') $rows[] = ['Dasar Pemecahan', self::DASAR[$data['dasar'] ?? ''] ?? ($data['dasar'] ?? '-')];
  if ($s->keterangan) $rows[] = ['Keterangan', $s->keterangan];
  if ($s->catatan_admin) $rows[] = ['Catatan Admin', $s->catatan_admin];
  // Kunci data lain yang belum dikenal tetap ditampilkan agar tidak hilang.
  foreach ($data as $k => $v) {
   if (in_array($k, ['nama_baru', 'dasar', 'bidang'], true) || !is_scalar($v) || $v === '') continue;
   $rows[] = [ucwords(str_replace('_', ' ', (string) $k)), (string) $v];
  }
  $body .= self::table($rows, [3200, 5800]);

  // Rincian bidang hasil pecahan.
  if ($s->type === 'PECAH' && !empty($data['bidang']) && is_array($data['bidang'])) {
   $body .= self::p('Bidang Hasil Pemecahan', ['b' => 1, 'sz' => 24, 'before' => 240, 'after' => 80]);
   $bidang = [['No', 'Nama Wajib Pajak', 'Alamat', 'Luas Tanah (m²)', 'Luas Bangunan (m²)']];
   $totalTanah = 0; $totalBangunan = 0;
   foreach (array_values($data['bidang']) as $i => $b) {
    if (!is_array($b)) continue;
    $totalTanah += (float) ($b['luas_tanah'] ?? 0);
    $totalBangunan += (float) ($b['luas_bangunan'] ?? 0);
    $bidang[] = [(string) ($i + 1), (string) ($b['nama_wp'] ?? '-'), (string) ($b['alamat'] ?? '-'),
     self::num($b['luas_tanah'] ?? null), self::num($b['luas_bangunan'] ?? null)];
   }
   $bidang[] = ['', 'Total', '', self::num($totalTanah), self::num($totalBangunan)];
   $body .= self::table($bidang, [600, 3000, 2600, 1400, 1400], true);
  }

  $body .= self::p('Dengan ini saya menyatakan bahwa data yang saya sampaikan dalam pengajuan ini adalah benar '
   . 'dan dapat dipertanggungjawabkan. Apabila di kemudian hari terdapat kekeliruan, saya bersedia '
   . 'melakukan perbaikan sesuai ketentuan yang berlaku.',
   ['align' => 'both', 'before' => 240, 'after' => 240]);

  // Tanda tangan: pemohon (kiri) dan kepala desa (kanan).
  $tempat = trim(($cfg->nama_desa ?: '') . ', ' . self::tanggalIndonesia(now()));
  $ttd = self::table([
   ['', $tempat],
   ['Pemohon,', 'Kepala Desa' . ($cfg->nama_desa ? ' ' . $cfg->nama_desa : '') . ','],
   ['', ''],
   ['', ''],
   ['(' . $s->nama_pemohon . ')', '(' . ($cfg->nama_kades ?: '........................') . ')'],
  ], [4500, 4500], false, false);
  $body .= $ttd;

  $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
   . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
   . $body
   . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
   . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
   . '</w:body></w:document>';

  $files = [
   '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
    . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
    . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>',
   '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
   'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
   'word/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
    . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/>'
    . '<w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:rPrDefault></w:docDefaults>'
    . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style></w:styles>',
   'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
    . 'xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'
    . self::x('Pengajuan ' . $s->type . ' ' . $s->code) . '</dc:title></cp:coreProperties>',
   'word/document.xml' => $document,
  ];

  $tmp = tempnam(sys_get_temp_dir(), 'docx');
  $zip = new \ZipArchive();
  if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Gagal membuat berkas DOCX.');
  foreach ($files as $name => $content) $zip->addFromString($name, $content);
  $zip->close();
  $bin = file_get_contents($tmp);
  @unlink($tmp);
  return $bin;
 }

 private static function x(?string $v): string {
  return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
 }

 private static function num(mixed $v): string {
  if ($v === null || $v === '') return '-';
  $f = (float) $v;
  return rtrim(rtrim(number_format($f, 2, ',', '.'), '0'), ',');
 }

 private static function tanggalIndonesia(\DateTimeInterface $d): string {
  $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
   'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  return $d->format('j') . ' ' . $bulan[(int) $d->format('n')] . ' ' . $d->format('Y');
 }

 /** Paragraf; opsi: b, sz (half-point), align, before/after (twip), borderBottom. */
 private static function p(?string $text, array $o = []): string {
  $pPr = '';
  if (!empty($o['align'])) $pPr .= '<w:jc w:val="' . $o['align'] . '"/>';
  if (isset($o['before']) || isset($o['after']))
   $pPr .= '<w:spacing w:before="' . (int) ($o['before'] ?? 0) . '" w:after="' . (int) ($o['after'] ?? 120) . '"/>';
  if (!empty($o['borderBottom']))
   $pPr .= '<w:pBdr><w:bottom w:val="single" w:sz="12" w:space="1" w:color="000000"/></w:pBdr>';
  $rPr = '';
  if (!empty($o['b'])) $rPr .= '<w:b/>';
  if (!empty($o['sz'])) $rPr .= '<w:sz w:val="' . (int) $o['sz'] . '"/><w:szCs w:val="' . (int) $o['sz'] . '"/>';
  $runs = '';
  foreach (explode("\n", (string) $text) as $i => $line) {
   if ($i) $runs .= '<w:r><w:br/></w:r>';
   $runs .= '<w:r>' . ($rPr ? '<w:rPr>' . $rPr . '</w:rPr>' : '')
    . '<w:t xml:space="preserve">' . self::x($line) . '</w:t></w:r>';
  }
  return '<w:p>' . ($pPr ? '<w:pPr>' . $pPr . '</w:pPr>' : '') . $runs . '</w:p>';
 }

 /**
  * Tabel dari baris sel teks. $header: baris pertama tebal + arsir;
  * untuk tabel label-nilai kolom pertama ditebalkan. $borders=false
  * untuk blok tanda tangan.
  */
 private static function table(array $rows, array $widths, bool $header = false, bool $borders = true): string {
  $grid = '';
  foreach ($widths as $w) $grid .= '<w:gridCol w:w="' . (int) $w . '"/>';
  $tblPr = '<w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblLayout w:type="fixed"/>';
  if ($borders) {
   $tblPr .= '<w:tblBorders>';
   foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side)
    $tblPr .= '<w:' . $side . ' w:val="single" w:sz="4" w:space="0" w:color="999999"/>';
   $tblPr .= '</w:tblBorders>';
  }
  $tblPr .= '</w:tblPr>';
  $out = '<w:tbl>' . $tblPr . '<w:tblGrid>' . $grid . '</w:tblGrid>';
  foreach (array_values($rows) as $ri => $row) {
   $out .= '<w:tr>';
   foreach (array_values($row) as $ci => $cell) {
    $bold = ($header && $ri === 0) || (!$header && $borders && $ci === 0)
     || ($header && $ri === count($rows) - 1 && $ci === 1);
    $shd = ($header && $ri === 0) ? '<w:shd w:val="clear" w:color="auto" w:fill="D9E2F3"/>' : '';
    $out .= '<w:tc><w:tcPr><w:tcW w:w="' . (int) ($widths[$ci] ?? 2000) . '" w:type="dxa"/>' . $shd . '</w:tcPr>'
     . self::p((string) ($cell ?? ''), ['b' => $bold ? 1 : 0, 'after' => 40])
     . '</w:tc>';
   }
   $out .= '</w:tr>';
  }
  return $out . '</w:tbl>';
 }
}
