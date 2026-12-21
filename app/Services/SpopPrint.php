<?php
namespace App\Services;
use App\Models\VillageConfig;

/**
 * Formulir resmi SPOP/LSPOP siap cetak, port dari spop-print.ts,
 * spop-print-helpers.ts, dan spop-print-styles.ts di Next.js.
 * Empat halaman A4, dua halaman bila jenis tanah TANAH_KOSONG.
 * Sel kotak huruf dan tanda X opsi sama seperti versi Next.
 */
class SpopPrint {
 private const DEFAULTS = [
  'transactionType' => 'PEMUTAKHIRAN', 'nop' => '', 'nopBersama' => '',
  'nopAsal' => '', 'noSpptLama' => '', 'namaJalanObjek' => '',
  'nomorBlokObjek' => '', 'desaObjek' => '', 'rwObjek' => '', 'rtObjek' => '',
  'statusSubjek' => 'PEMILIK', 'pekerjaan' => 'LAINNYA', 'namaSubjekPajak' => '',
  'npwp' => '', 'namaJalanSubjek' => '', 'blokSubjek' => '', 'desaSubjek' => '',
  'rwSubjek' => '', 'rtSubjek' => '', 'kabupaten' => '', 'kodePosSubjek' => '',
  'nomorKtp' => '', 'luasTanah' => '', 'zonaNilaiTanah' => '',
  'jenisTanah' => 'TANAH_BANGUNAN', 'jumlahBangunan' => '',
  'namaPenandatangan' => '', 'tanggalTandaTangan' => '', 'petugasPendata' => '',
  'nipPetugasPendata' => '', 'pejabatBerwenang' => '', 'nipPejabatBerwenang' => '',
  'jenisBangunan' => 'PERUMAHAN', 'bangunanKe' => '', 'luasBangunan' => '',
  'jumlahLantai' => '', 'tahunDibangun' => '', 'tahunRenovasi' => '',
  'dayaListrik' => '', 'kondisi' => 'BAIK', 'konstruksi' => 'BETON',
  'atap' => 'GENTENG_BIASA', 'dinding' => 'BATA', 'lantai' => 'KERAMIK',
  'langitLangit' => 'TRIPLEK',
 ];

 public static function html(array $spop, VillageConfig $cfg, ?string $sketDataUri = null): string {
  $f = self::DEFAULTS;
  foreach ($spop as $k => $v) if (is_scalar($v) && array_key_exists($k, $f)) $f[$k] = (string) $v;
  $logo = SubmissionLetter::logoDataUri($cfg);
  $logoImg = $logo
   ? '<img src="' . self::esc($logo) . '" alt="Lambang Kabupaten '
     . self::esc((string) $cfg->kabupaten) . '" />' : '';
  $kabUpper = self::esc(strtoupper((string) ($cfg->kabupaten ?? '')));
  $sketImg = ($sketDataUri && preg_match('#^data:image/(png|jpe?g|webp|gif);base64,[A-Za-z0-9+/=]+$#', $sketDataUri))
   ? '<img src="' . self::esc($sketDataUri)
     . '" style="width:100%;height:100%;object-fit:contain;display:block" alt="Sket lokasi"/>' : '';
  [$d, $m, $y] = self::splitDate($f['tanggalTandaTangan']);
  $tgl = $d === '' ? '' : "$d/$m/$y";
  $esc = fn($v) => self::esc((string) $v);
  $digits = fn($v) => preg_replace('/\D/', '', (string) $v);
  $text = fn($v) => strtoupper(trim(preg_replace('/\s+/', ' ',
   preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $v))));
  $cells = fn($v, $n, $cls = '', $align = 'left') => self::cells((string) $v, $n, $cls, $align);
  $opt = fn($n, $label, $on) => '<span class="opt"><span class="cb">' . ($on ? 'X' : '')
   . '</span>' . ($n !== '' ? '<span class="num">' . self::esc($n) . '.</span>' : '')
   . '<span>' . self::esc($label) . '</span></span>';
  $label = fn($n, $t, $cls = '') => '<div class="lbl ' . self::esc($cls)
   . '"><span class="no">' . ($n !== '' ? self::esc($n) . '.' : '')
   . '</span><span>' . self::esc($t) . '</span></div>';
  $bar = fn($c, $t) => '<div class="bar">' . self::esc($c) . '. ' . self::esc($t) . '</div>';
  $cb = fn($on) => $on ? 'X' : '';
  $nop = substr($digits($f['nop']), 0, 18);
  $bersama = $digits($f['nopBersama']);
  $asal = $digits($f['nopAsal']);
  $pages = self::page1($f, $logoImg, $kabUpper, $esc, $digits, $text, $cells, $opt, $label, $bar, $nop, $bersama, $asal)
   . self::page2($f, $sketImg, $tgl, $d, $m, $y, $esc, $digits, $text, $cells, $opt, $label, $bar);
  if ($f['jenisTanah'] !== 'TANAH_KOSONG')
   $pages .= self::page3($f, $esc, $digits, $text, $cells, $opt, $label, $bar, $nop)
    . self::page4($f, $esc, $digits, $text, $cells, $opt, $label, $bar, $cb);
  return '<!doctype html><html lang="id"><head><meta charset="utf-8"/>'
   . '<meta name="viewport" content="width=device-width,initial-scale=1"/>'
   . '<title>SPOP / LSPOP</title><style>' . self::css()
   . '</style></head><body><div class="doc">' . $pages . '</div></body></html>';
 }

 private static function esc(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
 }

 private static function cells(string $value, int $count, string $cls = '', string $align = 'left'): string {
  $chars = array_slice(preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, $count);
  $pad = array_fill(0, max(0, $count - count($chars)), ' ');
  $chars = $align === 'right' ? [...$pad, ...$chars] : [...$chars, ...$pad];
  $out = '<div class="cells ' . self::esc($cls) . '">';
  foreach ($chars as $c)
   $out .= '<span class="cell">' . ($c === ' ' ? '&nbsp;' : self::esc($c)) . '</span>';
  return $out . '</div>';
 }

 private static function splitDate(string $v): array {
  if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return ['', '', ''];
  return [$m[3], $m[2], $m[1]];
 }

 private static function css(): string {
  return <<<'CSS'
@page{size:A4 portrait;margin:3mm}*{box-sizing:border-box}body{margin:0;background:#edf1f5;color:#111;font-family:Arial,Helvetica,sans-serif;font-size:12px;print-color-adjust:exact;-webkit-print-color-adjust:exact}.doc{padding:8px 0 16px;display:flex;flex-direction:column;align-items:center;gap:12px}.page{width:210mm;min-height:297mm;background:#fff;box-shadow:0 10px 26px rgba(15,23,42,.12);padding:1.6mm;page-break-after:always}.page:last-child{page-break-after:auto}.pno{text-align:center;font-size:12px;margin-bottom:3px}.head,.blk,.lshead{border:1px solid #222}.head{display:grid;grid-template-columns:1.08fr .92fr}.head-l,.head-r,.row,.r2,.r3,.g2,.g3,.g4,.seg,.body,.mh,.mv,.wo,.wr,.opts,.tail,.rhs{min-width:0}.head-l,.head-r{min-height:42mm;padding:8px 6px}.head-r{border-left:1px solid #222;display:flex;flex-direction:column;gap:8px}.fno-box{border:1px solid #222;display:flex;align-items:center;padding:5px 8px;gap:12px;font-size:12px}.ins-box{border:1px solid #222;padding:6px 8px;font-size:12px;line-height:1.42;height:100%}.head-l{display:flex;align-items:center;gap:15px;padding:10px;height:100%}.logo{width:56px;height:56px;display:flex;align-items:center;justify-content:center;font-size:8px;font-weight:700}.emblem{position:relative;width:68px;height:68px;overflow:hidden;flex:0 0 auto;padding:0}.emblem img{display:block;width:100%;height:100%;object-fit:contain}.gov-wrap{padding-top:2px}.gov{font-size:16px;font-weight:700;line-height:1.4}.gov-sub{margin-top:4px;font-size:15px}.title{border:1px solid #222;border-top:0;text-align:center;font-size:12px;font-weight:700;padding:5px}.bar{margin-top:-1px;border:1px solid #222;background:#444;color:#fff;text-align:center;font-size:12px;font-weight:700;padding:3px 6px}.row,.r2,.r3,.g2,.g3,.g4{border-bottom:1px solid #222}.row:last-child,.g2:last-child,.g3:last-child,.g4:last-child{border-bottom:0}.row{display:grid;grid-template-columns:105px 1fr}.row.no-grid{display:block}.no-border-b{border-bottom:0}.no-border-r{border-right:0}.full-w{width:100%}.side-blk{border-left:1px solid #222}.no-gap{gap:0}.sn.border-b{border-bottom:1px solid #222}.twoline{line-height:1.1;padding-top:4px}.pad{padding:5px 7px}.border-b{border-bottom:1px solid #222}.mh-plain{display:flex;align-items:center;gap:8px}.flex-row{display:flex;align-items:center;justify-content:space-between;gap:6px}.grid-table{width:100%;border-collapse:collapse;font-size:11px}.grid-table td{padding:2px 0;vertical-align:middle}.fac-row{display:flex;justify-content:space-between;align-items:center;height:24px}.fac-row .opts{display:flex;gap:12px}.nob{border-bottom:0}.lbl{padding:5px 4px 5px 6px;font-size:12px;display:flex;gap:3px;line-height:1.2}.no{white-space:nowrap}.body{padding:4px 6px;min-height:26px;display:flex;align-items:center;gap:8px;font-size:12px;overflow:hidden}.body:has(.mh){flex-direction:column;align-items:flex-start;gap:4px}.r2{display:grid;grid-template-columns:1.5fr 1fr}.r3{display:grid;grid-template-columns:1.7fr .55fr .55fr}.eq{grid-template-columns:1fr 1fr}.seg{display:grid;grid-template-columns:105px 1fr}.v-seg{display:flex;flex-direction:column;gap:1px}.v-seg .lbl{border-right:0;border-bottom:1px solid #222;min-height:22px}.v-seg .body{border-top:0;justify-content:flex-start;padding:6px 7px}.wr.g3{display:grid;grid-template-columns:repeat(3, 1fr);gap:4px 8px;padding:8px 6px}.side,.small{border-left:1px solid #222}.cells{display:inline-grid;grid-auto-flow:column;grid-auto-columns:14px;gap:2px;align-items:center;max-width:100%;flex-shrink:1}.tiny{grid-auto-columns:15px}.cell{height:20px;border:1px solid #444;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;text-transform:uppercase}.mh,.mv{display:grid;grid-template-columns:32px 32px 48px 48px 48px 62px 20px;gap:6px;align-items:center;max-width:100%}.mh{font-size:10px;margin-bottom:3px}.opts,.wr,.mat .mr,.stack{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center}.opt{display:inline-flex;align-items:center;gap:6px;font-size:12px;line-height:1.2}.cb{width:18px;height:18px;border:1px solid #444;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}.dual{justify-content:space-between;width:100%;gap:8px}.soil{gap:8px 10px}.foot{display:flex;justify-content:space-between;margin-top:4px;font-size:11px}.stmt{padding:5px 6px 9px;border-bottom:1px solid #222;font-size:11px;line-height:1.3}.sig3{display:grid;grid-template-columns:1.45fr .85fr .85fr;gap:12px;padding:8px 6px 0}.st{font-size:12px;text-align:center;min-height:30px}.line{margin:20px auto 0;width:80%;border-bottom:1px solid #222;min-height:16px;text-align:center;font-size:12px;font-weight:700;padding-bottom:2px}.line.long{width:92%}.dt{display:flex;align-items:center;gap:4px}.notes{border-top:1px solid #222;padding:7px 6px 5px}.idb{display:grid;grid-template-columns:1fr 1fr}.col+.col{border-left:1px solid #222}.col{padding:7px;min-height:118px}.ct{text-align:center;font-size:12px;font-weight:700;margin-bottom:7px}.idr{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:11px;margin-bottom:5px}.lf{display:grid;grid-template-columns:132px 1fr;gap:6px;align-items:end;margin-top:7px;font-size:12px}.lv{min-height:16px;border-bottom:1px solid #222;font-weight:700;padding-left:6px}.sketch{height:120mm;border:1px solid #222;border-top:0;position:relative}.north,.nu{position:absolute;right:10px;top:8px;text-align:center;font-size:14px;font-weight:700}.arr{width:0;border-left:2px solid #111;height:36px;margin:4px auto 0;position:relative;color:#111}.arr:before{content:"";position:absolute;top:-6px;left:-5px;border-left:4px solid transparent;border-right:4px solid transparent;border-bottom:7px solid currentColor;color:#111}.arr.dark,.arr.dark:before{color:#111;border-color:#111}.guides{display:grid;grid-template-columns:1.1fr .9fr;gap:10px;padding-top:7px}.gt{font-size:12px;font-weight:700;margin-bottom:3px}.ex{position:relative;height:78px}.rh,.rv,.b{position:absolute;font-size:11px;display:flex;align-items:center;justify-content:center;background:#fff}.rh{left:20px;right:50px;height:18px;border-style:solid;border-color:#222;border-width:1px 0}.rh.t{top:8px}.rh.m{top:38px;left:4px;right:auto;width:58px}.rv{top:6px;bottom:2px;width:16px;border-style:solid;border-color:#222;border-width:0 1px}.rv.l{left:14px}.rv.r{right:42px}.b{border:1px solid #777;background:#f6f6f6;padding:1px 4px}.b1{left:56px;top:34px;width:48px;height:18px}.b2{left:104px;top:34px;width:48px;height:18px}.b3{left:80px;top:54px;width:48px;height:18px}.nu{right:0;top:8px;font-size:16px}.lshead{display:flex;justify-content:space-between;align-items:center;padding:5px 7px;margin-bottom:-1px}.lst{font-size:12px;font-weight:700}.sn{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:5px 6px;font-size:12px}.wo{display:grid;grid-template-columns:96px 1fr;border-bottom:1px solid #222}.wo.compact{grid-template-columns:126px 1fr}.wo:last-child{border-bottom:0}.wl{border-right:1px solid #222;padding:5px;font-size:12px;line-height:1.35}.wr{padding:5px 6px}.g2{display:grid;grid-template-columns:1fr 1fr}.g3{display:grid;grid-template-columns:.9fr .9fr 1.2fr}.g4{display:grid;grid-template-columns:repeat(4,1fr)}.it{border-right:1px solid #222}.it:last-child{border-right:0}.span2{grid-column:span 2}.suf{border:1px solid #444;min-width:36px;height:17px;display:inline-flex;align-items:center;justify-content:center;font-size:12px}.mat .mr{border-bottom:1px solid #222;padding:5px 6px}.mat .mr:last-child{border-bottom:0}.mat .mr>span:first-child{min-width:102px}.fac .fr{display:flex;align-items:center;gap:8px;padding:5px 6px;border-bottom:1px solid #222;font-size:12px}.fac .fr:last-child{border-bottom:0}.fac .fr.multi{align-items:flex-start}.fl{min-width:122px;line-height:1.3}.tail{display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap}.stack{display:grid;gap:4px;align-content:start}.compact{font-size:12px}.ns .nr{border-bottom:1px solid #222}.ns .nr:last-child{border-bottom:0}.ns .lbl{border-right:0}.nl{padding:5px 6px 0;font-size:12px}.extra{display:grid;gap:4px;padding:5px 6px}.rhs{justify-content:flex-start;flex-wrap:wrap}@media print{body{background:#fff}.doc{padding:0;gap:0}.page{box-shadow:none}}
CSS;
 }

 private static function page1(array $f, string $logoImg, string $kabUpper, $esc, $digits, $text, $cells, $opt, $label, $bar, string $nop, string $bersama, string $asal): string {
  return <<<HTML
  <section class="page">
    <div class="pno">- 1 -</div>
    <div class="head">
      <div class="head-l"><div class="logo emblem">{$logoImg}</div><div class="gov-wrap"><div class="gov">PEMERINTAH KABUPATEN {$kabUpper}</div><div class="gov gov-sub">BADAN PENDAPATAN DAERAH</div></div></div>
      <div class="head-r"><div class="fno-box"><span>No. Formulir</span>{$cells('', 2, 'tiny')}{$cells('', 4, 'tiny')}{$cells('', 3, 'tiny')}</div><div class="ins-box">Selain yang diisi oleh petugas (bagian yang diarsir)<br/>diisi oleh wajib pajak<br />Beri tanda silang pada kolom yang sesuai</div></div>
    </div>
    <div class="title">SURAT PEMBERITAHUAN OBJEK PAJAK</div>
    <div class="blk">
      <div class="row">{$label('1', 'JENIS TRANSAKSI')}<div class="body opts" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; width: 100%;">{$opt('1', 'Perekaman Data', $f['transactionType'] === 'PEREKAMAN')}{$opt('2', 'Pemutakhiran Data', $f['transactionType'] === 'PEMUTAKHIRAN')}{$opt('3', 'Penghapusan Data', $f['transactionType'] === 'PENGHAPUSAN')}</div></div>
      <div class="row">{$label('2', 'NOP')}<div class="body" style="padding-top: 2px;"><div class="v-seg" style="border-right: 0; flex: 1;"><div class="mh"><span>PR</span><span>DT II</span><span>KEC</span><span>KEL./DES.</span><span>BLOK</span><span>NO. URUT</span><span>KODE</span></div><div class="mv">{$cells(substr($nop, 0, 2-0), 2)}{$cells(substr($nop, 2, 4-2), 2)}{$cells(substr($nop, 4, 7-4), 3)}{$cells(substr($nop, 7, 10-7), 3)}{$cells(substr($nop, 10, 13-10), 3)}{$cells(substr($nop, 13, 17-13), 4)}{$cells(substr($nop, 17, 18-17), 1)}</div></div></div></div>
      <div class="row">{$label('3', 'NOP BERSAMA')}<div class="body"><div class="mv">{$cells(substr($bersama, 0, 2-0), 2)}{$cells(substr($bersama, 2, 4-2), 2)}{$cells(substr($bersama, 4, 7-4), 3)}{$cells(substr($bersama, 7, 10-7), 3)}{$cells(substr($bersama, 10, 13-10), 3)}{$cells(substr($bersama, 13, 17-13), 4)}{$cells(substr($bersama, 17, 18-17), 1)}</div></div></div>
    </div>
    {$bar('A', 'INFORMASI TAMBAHAN UNTUK DATA BARU')}
    <div class="blk">
      <div class="row">{$label('4', 'NOP ASAL')}<div class="body"><div class="mv">{$cells(substr($asal, 0, 2-0), 2)}{$cells(substr($asal, 2, 4-2), 2)}{$cells(substr($asal, 4, 7-4), 3)}{$cells(substr($asal, 7, 10-7), 3)}{$cells(substr($asal, 10, 13-10), 3)}{$cells(substr($asal, 13, 17-13), 4)}{$cells(substr($asal, 17, 18-17), 1)}</div></div></div>
      <div class="row no-border-b">{$label('5', 'NO. SPPT LAMA', 'twoline')}<div class="body">{$cells(substr($digits($f['noSpptLama']), -4), 4)}</div></div>
    </div>
    {$bar('B', 'DATA LETAK OBJEK')}
    <div class="blk">
      <div class="r2">
        <div class="v-seg">{$label('6', 'NAMA JALAN')}<div class="body">{$cells($text($f['namaJalanObjek']), 21)}</div></div>
        <div class="v-seg side">{$label('7', 'NOMOR / KAV / BLOK')}<div class="body">{$cells($text($f['nomorBlokObjek']), 12)}</div></div>
      </div>
      <div class="r3" style="grid-template-columns: 1.5fr 0.5fr 0.5fr">
        <div class="v-seg">{$label('8', 'NAMA DESA / KELURAHAN')}<div class="body">{$cells($text($f['desaObjek']), 21)}</div></div>
        <div class="v-seg side small">{$label('9', 'RW')}<div class="body">{$cells($digits($f['rwObjek']), 2, '', 'left')}</div></div>
        <div class="v-seg side small">{$label('10', 'RT')}<div class="body">{$cells($digits($f['rtObjek']), 2, '', 'left')}</div></div>
      </div>
    </div>
    {$bar('C', 'DATA OBJEK PAJAK')}
    <div class="blk">
      <div class="row">{$label('11', 'STATUS')}<div class="body opts" style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px; width: 100%;">{$opt('1', 'Pemilik', $f['statusSubjek'] === 'PEMILIK')}{$opt('2', 'Penyewa', $f['statusSubjek'] === 'PENYEWA')}{$opt('3', 'Pengelola', $f['statusSubjek'] === 'PENGELOLA')}{$opt('4', 'Pemakai', $f['statusSubjek'] === 'PEMAKAI')}{$opt('5', 'Sengketa', $f['statusSubjek'] === 'SENGKETA')}</div></div>
      <div class="row">{$label('12', 'PEKERJAAN')}<div class="body opts" style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px; width: 100%;">{$opt('1', 'PNS *)', $f['pekerjaan'] === 'PNS')}{$opt('2', 'TNI *)', $f['pekerjaan'] === 'TNI')}{$opt('3', 'Pensiunan *)', $f['pekerjaan'] === 'PENSIUNAN')}{$opt('4', 'Badan', $f['pekerjaan'] === 'BADAN')}{$opt('5', 'Lainnya', $f['pekerjaan'] === 'LAINNYA')}</div></div>
      <div class="r2">
        <div class="v-seg">{$label('13', 'NAMA SUBJEK PAJAK')}<div class="body">{$cells($text($f['namaSubjekPajak']), 21)}</div></div>
        <div class="v-seg side">{$label('14', 'NPWP')}<div class="body">{$cells($digits($f['npwp']), 14)}</div></div>
      </div>
      <div class="r2">
        <div class="v-seg">{$label('15', 'NAMA JALAN')}<div class="body">{$cells($text($f['namaJalanSubjek']), 21)}</div></div>
        <div class="v-seg side">{$label('16', 'BLOK/KAV./NOMOR')}<div class="body">{$cells($text($f['blokSubjek']), 12)}</div></div>
      </div>
      <div class="r3" style="grid-template-columns: 1.5fr 0.5fr 0.5fr">
        <div class="v-seg">{$label('17', 'KELURAHAN / DESA')}<div class="body">{$cells($text($f['desaSubjek']), 21)}</div></div>
        <div class="v-seg side small">{$label('18', 'RW')}<div class="body">{$cells($digits($f['rwSubjek']), 2, '', 'left')}</div></div>
        <div class="v-seg side small">{$label('19', 'RT')}<div class="body">{$cells($digits($f['rtSubjek']), 2, '', 'left')}</div></div>
      </div>
      <div class="r2">
        <div class="v-seg no-border-r">{$label('20', 'KABUPATEN / KOTA MADYA')}<div class="body">{$cells($text($f['kabupaten']), 8)}</div></div>
        <div class="v-seg side">{$label('', 'KODE POS')}<div class="body">{$cells($digits($f['kodePosSubjek']), 5)}</div></div>
      </div>
      <div class="row no-grid no-border-b">
        <div class="v-seg full-w">{$label('21', 'NOMOR KTP')}<div class="body">{$cells($digits($f['nomorKtp']), 16)}</div></div>
      </div>
    </div>
    {$bar('D', 'DATA TANAH')}
    <div class="blk">
      <div class="r2">
        <div class="seg">{$label('22', 'LUAS TANAH (M2)', 'twoline')}<div class="body">{$cells($digits($f['luasTanah']), 10, '', 'right')}</div></div>
        <div class="seg side">{$label('23', 'ZONA NILAI TANAH')}<div class="body">{$cells($text($f['zonaNilaiTanah']), 3)}</div></div>
      </div>
      <div class="row nob">{$label('24', 'JENIS TANAH')}<div class="body opts soil">{$opt('1', 'Tanah+Bangunan', $f['jenisTanah'] === 'TANAH_BANGUNAN')}{$opt('2', 'Kav.Siap Bangun', $f['jenisTanah'] === 'KAVLING_SIAP_BANGUN')}{$opt('3', 'Tanah Kosong', $f['jenisTanah'] === 'TANAH_KOSONG')}{$opt('4', 'Fasilitas Umum', $f['jenisTanah'] === 'FASILITAS_UMUM')}</div></div>
    </div>
    <div class="foot"><span>Catatn: * ) yang penghasilannya semata - mata berasal dari gaji atau uang pensiunan</span><span>Dilanjutkan di halaman berikutnya</span></div>
  </section>
HTML;
 }

 private static function page2(array $f, string $sketImg, string $tgl, string $d, string $m, string $y, $esc, $digits, $text, $cells, $opt, $label, $bar): string {
  return <<<HTML
  <section class="page">
    <div class="pno">- 2 -</div>
    {$bar('E', 'DATA BANGUNAN')}
    <div class="blk">
      <div class="row no-border-b" style="display: flex; align-items: center;">{$label('25', 'JUMLAH BANGUNAN')}<div class="body" style="padding-left: 0;">{$cells($digits($f['jumlahBangunan']), 3, '', 'right')}</div></div>
    </div>
    {$bar('F', 'PERNYATAAN SUBJEK PAJAK')}
    <div class="blk">
      <div class="stmt">Saya Menyatakan bahwa informasi yang telah saya berikan dalam formulir ini termasuk lampirannya adalah benar, jelas dan dan lengkap menurut keadaan yang sebenarnya, sesuai dengan Pasal 83 ayat (2) Undang - Undang No. 28 Tahun 2009</div>
      <div class="sig3">
        <div><div class="st">26. NAMA SUBJEK PAJAK /<br />KUASANYA</div><div class="line long">{$esc($text($f['namaPenandatangan']))}</div></div>
        <div><div class="st">27. TANGGAL</div><div class="dt" style="justify-content: center; font-weight: 700; font-size: 13px; margin-top: 18px">{$tgl}</div></div>
        <div><div class="st">28. TANDA TANGAN</div><div class="line"></div></div>
      </div>
      <div class="notes"><div>- Dalam Hal bertindak selaku Kuasa, Surat Kuasa harap dilampirkan</div><div>- Dalam Hal Subjek Pajak mendatarkan diri sendiri Objek Pajak supaya menggambarkan Sket / Denah Lokasi Objek Pajak</div><div>- Batas waktu pengembalian SPOP 30 (tiga puluh) hari sejak diterima oleh Subyek Pajak sesuai Pasal 83 ayat (2) Undang - Undang No. 28 Tahun 2009</div></div>
    </div>
    {$bar('G', 'IDENTITAS PENDATA / PEJABAT YG BERWENANG')}
    <div class="blk idb">
      <div class="col"><div class="ct">PETUGAS PENDATA</div><div class="idr"><span>29. TANGGAL (TGL/BLN/THN)</span><div class="dt">{$cells($d, 2)} / {$cells($m, 2)} / {$cells($y, 4)}</div></div><div class="lf"><span>30. TANDA TANGAN</span><div class="lv"></div></div><div class="lf"><span>31. NAMA JELAS</span><div class="lv">{$esc($text($f['petugasPendata']))}</div></div><div class="lf"><span>32. NIP</span><div class="lv">{$esc($digits($f['nipPetugasPendata']))}</div></div></div>
      <div class="col"><div class="ct">MENGETAHUI PEJABAT YG BERWENANG</div><div class="idr"><span>29. TANGGAL (TGL/BLN/THN)</span><div class="dt">{$cells($d, 2)} / {$cells($m, 2)} / {$cells($y, 4)}</div></div><div class="lf"><span>30. TANDA TANGAN</span><div class="lv"></div></div><div class="lf"><span>31. NAMA JELAS</span><div class="lv">{$esc($text($f['pejabatBerwenang']))}</div></div><div class="lf"><span>32. NIP</span><div class="lv">{$esc($digits($f['nipPejabatBerwenang']))}</div></div></div>
    </div>
    <div class="title">SKET / DENAH LOKASI OBJEK PAJAK</div>
    <div class="sketch">
      {$sketImg}
      <div class="north"><div>U</div><div class="arr dark"></div></div>
    </div>
    <div class="guides">
      <div><div class="gt">KETERANGAN</div><div>- Gambarkan sket / denah lokasi objek pajak (tanpa skala) yang dihubungkan dengan jalan raya / protokol, jalan lingkungan dan lain-lain yang sudah diketahui umum</div><div>- Sebutkan batas - batas kepemilikan sebelah utara, selatan, timur dan barat</div></div>
      <div><div class="gt">CONTOH PENGGAMBARAN</div><div class="ex"><div class="rh t">Jl. Seroja</div><div class="rh m">SAIM</div><div class="rv l"></div><div class="rv r"></div><div class="b b1">UCUP</div><div class="b b2">SAKLIS</div><div class="b b3">ANAM</div><div class="nu"><div>U</div><div class="arr dark"></div></div></div></div>
    </div>
  </section>
HTML;
 }

 private static function page3(array $f, $esc, $digits, $text, $cells, $opt, $label, $bar, string $nop): string {
  return <<<HTML
  <section class="page">
    <div class="pno">- 3 -</div>
    <div class="lshead"><div class="lst">LAMPIRAN SURAT PEMBERITAHUAN OBJEK PAJAK</div><div class="fno-box" style="margin-bottom: 0;"><span>No. Formulir</span>{$cells('', 2, 'tiny')}{$cells('', 4, 'tiny')}{$cells('', 3, 'tiny')}</div></div>
    <div class="blk">
      <div class="row">{$label('1', 'JENIS TRANSAKSI', 'twoline')}<div class="body opts" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px; width: 100%;">{$opt('1', 'Perekaman Data', $f['transactionType'] === 'PEREKAMAN')}{$opt('2', 'Pemutakhiran Data', $f['transactionType'] === 'PEMUTAKHIRAN')}{$opt('3', 'Penghapusan Data', $f['transactionType'] === 'PENGHAPUSAN')}{$opt('4', 'Penilaian Individual', false)}</div></div>
      <div class="r2 no-grid" style="grid-template-columns: 1.4fr 0.6fr; display: grid;">
        <div class="row" style="border-bottom: 0;">{$label('2', 'NOP')}<div class="body" style="padding-top: 2px;"><div class="v-seg" style="border-right: 0; flex: 1;"><div class="mh"><span>PR</span><span>DT II</span><span>KEC</span><span>KEL./DES.</span><span>BLOK</span><span>NO. URUT</span><span>KODE</span></div><div class="mv">{$cells(substr($nop, 0, 2-0), 2)}{$cells(substr($nop, 2, 4-2), 2)}{$cells(substr($nop, 4, 7-4), 3)}{$cells(substr($nop, 7, 10-7), 3)}{$cells(substr($nop, 10, 13-10), 3)}{$cells(substr($nop, 13, 17-13), 4)}{$cells(substr($nop, 17, 18-17), 1)}</div></div></div></div>
        <div class="side-blk" style="display: flex; flex-direction: column; height: 100%; border-bottom: 0;"><div class="flex-row" style="border-bottom: 1px solid #222; padding: 4px 6px; flex: 1; white-space: nowrap;">{$label('3', 'JUMLAH BANGUNAN')}{$cells($digits($f['jumlahBangunan']), 3, '', 'right')}</div><div class="flex-row" style="padding: 4px 6px; flex: 1; white-space: nowrap;">{$label('4', 'BANGUNAN KE')}{$cells($digits($f['bangunanKe']), 2, '', 'right')}</div></div>
      </div>
      {$bar('A', 'RINCIAN DATA BANGUNAN')}
      <div class="row">
        {$label('5', 'JENIS PENGGUNAAN BANGUNAN', 'twoline')}
        <div class="body wr g3">
          {$opt('1', 'Perumahan', $f['jenisBangunan'] === 'PERUMAHAN')}
          {$opt('2', 'Perkantoran', $f['jenisBangunan'] === 'PERKANTORAN')}
          {$opt('3', 'Pabrik', $f['jenisBangunan'] === 'PABRIK')}
          {$opt('4', 'Toko/Apotik/Pasar/Ruko', $f['jenisBangunan'] === 'TOKO')}
          {$opt('5', 'Rumah Sakit/Klinik', $f['jenisBangunan'] === 'RUMAH_SAKIT')}
          {$opt('6', 'Olah Raga/Rekreasi', $f['jenisBangunan'] === 'OLAHRAGA')}
          {$opt('7', 'Hotel/Wisma', $f['jenisBangunan'] === 'HOTEL')}
          {$opt('8', 'Bengkel/Gedung/Pertanian', $f['jenisBangunan'] === 'BENGKEL')}
          {$opt('9', 'Gedung Pemerintah', $f['jenisBangunan'] === 'GEDUNG_PEMERINTAH')}
          {$opt('10', 'Lain-lain', $f['jenisBangunan'] === 'LAINNYA')}
          {$opt('11', 'Bangunan Tidak Kena Pajak', $f['jenisBangunan'] === 'BANGUNAN_TIDAK_KENA_PAJAK')}
          {$opt('12', 'Bangun Parkir', $f['jenisBangunan'] === 'BANGUN_PARKIR')}
          {$opt('13', 'Apartemen', $f['jenisBangunan'] === 'APARTEMEN')}
          {$opt('14', 'Pompa Bensin', $f['jenisBangunan'] === 'POMPA_BENSIN')}
          {$opt('15', 'Tangki Minyak', $f['jenisBangunan'] === 'TANGKI_MINYAK')}
          {$opt('16', 'Gedung Sekolah', $f['jenisBangunan'] === 'GEDUNG_SEKOLAH')}
        </div>
      </div>
      <div class="g2 border-b">
        <div class="it pad" style="display: flex; align-items: center; gap: 8px;"><span>6. LUAS BANGUNAN (M2)</span> {$cells($digits($f['luasBangunan']), 9, '', 'right')}</div>
        <div class="it pad side" style="display: flex; align-items: center; gap: 8px;"><span>7. JUMLAH LANTAI</span> {$cells($digits($f['jumlahLantai']), 3, '', 'right')}</div>
      </div>
      <div class="row border-b">{$label('8', 'TAHUN DIBANGUN')}<div class="body">{$cells($digits($f['tahunDibangun']), 4)}</div></div>
      <div class="g2 border-b" style="grid-template-columns: 1fr 1.5fr;">
        <div class="it pad" style="display: flex; align-items: center; gap: 8px;"><span>9. TAHUN DIRENOVASI</span> {$cells($digits($f['tahunRenovasi']), 4)}</div>
        <div class="it pad side" style="display: flex; align-items: center; gap: 8px;"><span>10. DAYA LISTRIK TERPASANG WATT</span> <div style="display: flex; align-items: center;">{$cells($digits($f['dayaListrik']), 7, '', 'right')}<div class="cell" style="width: 40px; border-left: 0;">WATT</div></div></div>
      </div>
      <div class="row border-b">{$label('11', 'KONDISI PADA UMUMNYA', 'twoline')}<div class="body opts" style="gap: 16px;">{$opt('1', 'Sangat Baik', $f['kondisi'] === 'SANGAT_BAIK')}{$opt('2', 'Baik', $f['kondisi'] === 'BAIK')}{$opt('3', 'Sedang', $f['kondisi'] === 'SEDANG')}{$opt('4', 'Jelek', $f['kondisi'] === 'JELEK')}</div></div>
      <div class="row border-b">{$label('12', 'KONSTRUKSI')}<div class="body opts" style="gap: 16px;">{$opt('1', 'Baja', $f['konstruksi'] === 'BAJA')}{$opt('2', 'Beton', $f['konstruksi'] === 'BETON')}{$opt('3', 'Batu Bata', $f['konstruksi'] === 'BATU_BATA')}{$opt('4', 'Kayu', $f['konstruksi'] === 'KAYU')}</div></div>
      <div class="row border-b">{$label('13', 'ATAP')}<div class="body opts" style="gap: 12px;">{$opt('1', 'Decrabon/Beton', $f['atap'] === 'DECRABON' || $f['atap'] === 'GENTENG_BETON')}{$opt('2', 'Gtg Beton', $f['atap'] === 'GENTENG_BETON')}{$opt('3', 'Gtg Biasa/Sirap', $f['atap'] === 'GENTENG_BIASA')}{$opt('4', 'Asbes', $f['atap'] === 'ASBES')}{$opt('5', 'Seng', $f['atap'] === 'SENG')}</div></div>
      <div class="row border-b">{$label('14', 'DINDING')}<div class="body opts" style="gap: 8px;">{$opt('1', 'Kaca/Alumunium', $f['dinding'] === 'KACA')}{$opt('2', 'Beton', $f['dinding'] === 'BETON')}{$opt('3', 'Bata/Conblok', $f['dinding'] === 'BATA')}{$opt('4', 'Kayu', $f['dinding'] === 'KAYU')}{$opt('5', 'Seng', $f['dinding'] === 'SENG')}{$opt('6', 'Tdk ada Dinding', $f['dinding'] === 'TANPA_DINDING')}</div></div>
      <div class="row border-b">{$label('15', 'LANTAI')}<div class="body opts" style="gap: 12px;">{$opt('1', 'Marmer', $f['lantai'] === 'MARMER')}{$opt('2', 'Keramik', $f['lantai'] === 'KERAMIK')}{$opt('3', 'Teraso', $f['lantai'] === 'TERASO')}{$opt('4', 'Ubin PC/Papan', $f['lantai'] === 'UBIN')}{$opt('5', 'Semen', $f['lantai'] === 'SEMEN')}</div></div>
      <div class="row border-b">{$label('16', 'LANGIT - LANGIT')}<div class="body opts" style="gap: 16px;">{$opt('1', 'Akustik/Jati', $f['langitLangit'] === 'AKUSTIK')}{$opt('2', 'Triplek/Asbes/Bambu', $f['langitLangit'] === 'TRIPLEK')}{$opt('3', 'Tidak ada', $f['langitLangit'] === 'TANPA_LANGIT')}</div></div>
      {$bar('B', 'FASILITAS')}
      <div class="g2 border-b">
        <div class="it pad" style="display: flex; align-items: center; gap: 8px;"><span>17. JUMLAH AC</span> <div style="display: flex; align-items: center; gap: 4px;">{$cells('', 2)} Split {$cells('', 2)} Window</div></div>
        <div class="it pad side" style="display: flex; align-items: center; gap: 8px;"><span>18. AC SENTRAL</span> <div class="opts" style="margin-left: 0;">{$opt('1', 'Ada', false)}{$opt('2', 'Tidak Ada', false)}</div></div>
      </div>
      <div class="g2 border-b">
        <div class="it pad"><div style="display: grid; grid-template-columns: 180px 1fr; align-items: center; margin-bottom: 5px;"><span>19. LUAS KOLAM RENANG (M2)</span>{$cells('', 4)}</div> <div class="opts" style="gap: 12px; margin-left: 0;">{$opt('1', 'Diplester', false)}{$opt('2', 'Dengan Pelapis', false)}</div></div>
        <div class="it pad side">20. LUAS PERKERASAN HALAMAN (M2)
          <div class="body stack" style="margin-top: 5px">
            <div class="row no-border-b no-grid no-gap">{$cells('', 4)} Ringan &nbsp;&nbsp;&nbsp;&nbsp;&nbsp; {$cells('', 4)} Berat</div>
            <div class="row no-border-b no-grid no-gap">{$cells('', 4)} Sedang &nbsp;&nbsp;&nbsp;&nbsp; {$cells('', 4)} Dgn Penutup Lantai</div>
          </div>
        </div>
      </div>
      <div class="g2 border-b">
        <div class="it pad">
          <div class="v-seg no-border-b" style="min-height: 0">
            <div style="font-size: 12px; margin-bottom: 5px;">21. JUMLAH LAPANGAN TENIS</div>
            <table class="grid-table" style="width: auto; gap: 20px;">
              <tr>
                <td style="width: 100px;"></td>
                <td style="text-align: center; padding-bottom: 4px;">Dengan Lampu</td>
                <td style="text-align: center; padding-bottom: 4px; padding-left: 20px;">Tanpa Lampu</td>
              </tr>
              <tr><td>Beton</td><td style="text-align: center;">{$cells('', 2)}</td><td style="text-align: center; padding-left: 20px;">{$cells('', 2)}</td></tr>
              <tr><td>Aspal/Tanah Liat</td><td style="text-align: center;">{$cells('', 2)}</td><td style="text-align: center; padding-left: 20px;">{$cells('', 2)}</td></tr>
              <tr><td>Rumput</td><td style="text-align: center;">{$cells('', 2)}</td><td style="text-align: center; padding-left: 20px;">{$cells('', 2)}</td></tr>
            </table>
          </div>
        </div>
        <div class="it pad side">
          <div class="g2 no-grid" style="grid-template-columns: 1fr 1fr; border-bottom: 0">
            <div class="v-seg no-border-b no-border-r">
              <div style="font-size: 11px; margin-bottom: 5px">22. JUMLAH LIFT</div>
              <div class="body stack no-gap" style="gap: 2px;">
                <div>{$cells('', 2)} Penumpang</div>
                <div>{$cells('', 2)} Kapsul</div>
                <div>{$cells('', 2)} Barang</div>
              </div>
            </div>
            <div class="v-seg no-border-b no-border-r">
              <div style="font-size: 11px; margin-bottom: 5px">23. JUMLAH TANGGA BERJALAN</div>
              <div class="body stack no-gap" style="gap: 2px;">
                <div>Lebar &lt; 0,80 M {$cells('', 2)}</div>
                <div>Lebar &gt; 0,80 M {$cells('', 2)}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="g2 border-b">
        <div class="it pad">
          <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
            <span style="font-size: 12px;">24. PANJANG PAGAR</span> {$cells('', 4)} <span style="font-size: 12px;">Meter</span>
          </div>
          <div class="opts" style="gap: 12px; margin-left: 0;">
            {$opt('1', 'Baja / Besi', false)}{$opt('2', 'Bata / Batako', false)}
          </div>
        </div>
        <div class="it pad side no-border-b">
          <div style="margin-bottom: 4px; font-size: 11px;">25. PEMADAM KEBAKARAN</div>
          <table class="grid-table" style="margin-left: -4px">
            <tr><td>{$opt('1', 'Hydrant', false)}</td><td>{$opt('1', 'Ada', false)}</td><td>{$opt('2', 'Tidak Ada', false)}</td></tr>
            <tr><td>{$opt('2', 'Sprinkler', false)}</td><td>{$opt('1', 'Ada', false)}</td><td>{$opt('2', 'Tidak Ada', false)}</td></tr>
            <tr><td>{$opt('3', 'Fire Alarm', false)}</td><td>{$opt('1', 'Ada', false)}</td><td>{$opt('2', 'Tidak Ada', false)}</td></tr>
          </table>
        </div>
      </div>
      <div class="g2">
        <div class="it pad">26. JUMLAH SALURAN PES PABX<div class="body" style="margin-top: 5px">{$cells('', 5)}</div></div>
        <div class="it pad side">27. KEDALAMAN SUMUR ARTESIS (M)<div class="body" style="margin-top: 5px">{$cells('', 5)}</div></div>
      </div>
    </div>
  </section>
HTML;
 }

 private static function page4(array $f, $esc, $digits, $text, $cells, $opt, $label, $bar, $cb): string {
  return <<<HTML
  <section class="page">
    <div class="pno">- 4 -</div>
    {$bar('C', 'DATA TAMBAHAN UNTUK JPB = 3/8')}
    <div class="blk compact" style="padding: 5px 6px;">
      <div class="opt" style="font-size: 11px; margin-bottom: 8px;">
        <div class="cb">{$cb($f['jenisBangunan'] === "PABRIK" || $f['jenisBangunan'] === "BENGKEL")}</div> PABRIK / BENGKEL/GUDANG/PERTANIAN (JPB=3/8)
      </div>
      <div style="display: grid; grid-template-columns: 1.1fr 1fr; gap: 6px 12px;">
         <div style="display: flex; align-items: center; gap: 8px;">
            <div style="width: 135px; line-height: 1.1">28. TINGGI KOLOM (M)</div> {$cells('', 2)}
         </div>
         <div style="display: flex; align-items: center; gap: 8px;">
            <div style="width: 145px; line-height: 1.1">29. LEBAR BENTENG (M)</div> {$cells('', 2)}
         </div>
         <div style="display: flex; align-items: center; gap: 8px;">
            <div style="width: 135px; line-height: 1.1">30. DAYA DUKUNG<br/>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;LANTAI (kg/M2)</div> {$cells('', 4)}
         </div>
         <div style="display: flex; align-items: center; gap: 8px; grid-column: span 1 / span 1;">
            <div style="display: flex; align-items: center; gap: 8px;">
              <div style="width: 145px; line-height: 1.1">31. KELILING DINDING (M)</div> {$cells('', 4)}
            </div>
            <div style="display: flex; align-items: center; gap: 8px; margin-left: 20px;">
              <div style="width: 145px; line-height: 1.1">32. LUAS MEZZANINE (M2)</div> {$cells('', 5)}
            </div>
         </div>
      </div>
    </div>
    {$bar('D', 'DATA TAMBAHAN UNTUK BANGUNAN NON - STANDAR')}
    <div class="blk compact ns">
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "PERKANTORAN" || $f['jenisBangunan'] === "GEDUNG_PEMERINTAH")}</div> PERKANTORAN / SWASTA / GEDUNG PEMERINTAH (JPB-2/9)
        </div>
        <div class="wr">{$label('33', 'KELAS BANGUNAN')}{$opt('1', 'Kelas 1', false)}{$opt('2', 'Kelas 2', false)}{$opt('3', 'Kelas 3', false)}{$opt('4', 'Kelas 4', false)}</div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "TOKO")}</div> TOKO/APOTIK/PASAR/RUKO (JPB-4)
        </div>
        <div class="wr">{$label('34', 'KELAS BANGUNAN')}{$opt('1', 'Kelas 1', false)}{$opt('2', 'Kelas 2', false)}{$opt('3', 'Kelas 3', false)}{$opt('4', 'Kelas 4', false)}</div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "RUMAH_SAKIT")}</div> RUMAH SAKIT/KLINIK (JPB-5)
        </div>
        <div class="wr">{$label('35', 'KELAS BANGUNAN')}{$opt('1', 'Kelas 1', false)}{$opt('2', 'Kelas 2', false)}{$opt('3', 'Kelas 3', false)}{$opt('4', 'Kelas 4', false)}</div>
        <div class="extra" style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
          <div style="display: flex; align-items: center; gap: 8px; white-space: nowrap;"><span>36. LUAS KAMAR DNGN AC SENTRAL (M2)</span> {$cells('', 6)}</div>
          <div style="display: flex; align-items: center; gap: 8px; white-space: nowrap;"><span>37. LUAS LAIN DNGN AC SENTRAL (M2)</span> {$cells('', 6)}</div>
        </div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "OLAHRAGA")}</div> OLAH RAGA / REKREASI (JPB-6)
        </div>
        <div class="wr">{$label('38', 'KELAS BANGUNAN')}{$opt('1', 'Kelas 1', false)}{$opt('2', 'Kelas 2', false)}</div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "HOTEL")}</div> HOTEL / WISMA (JPB-7)
        </div>
        <div class="wr">{$label('39', 'JENIS HOTEL')}{$opt('1', 'Non Resort', false)}{$opt('2', 'Resort', false)}</div>
        <div class="wr">{$label('40', 'JML BINTANG')}{$opt('1', 'Bintang 5', false)}{$opt('2', 'Bintang 4', false)}{$opt('3', 'Bintang 3', false)}{$opt('4', 'Bintang 1-2', false)}{$opt('5', 'Non Bintang', false)}</div>
        <div class="extra" style="display: grid; grid-template-columns: 1fr 1fr 1.2fr; gap: 8px;">
          <div style="display: flex; flex-direction: column; gap: 2px;">{$label('41', 'JML KAMAR')} {$cells('', 4)}</div>
          <div style="display: flex; flex-direction: column; gap: 2px;">{$label('42', 'LUAS APT DGN AC SENTRAL (M2)')} {$cells('', 6)}</div>
          <div style="display: flex; flex-direction: column; gap: 2px;">{$label('43', 'LUAS RUANG LAIN DGN AC SENTRAL (M2)')} {$cells('', 6)}</div>
        </div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "BANGUN_PARKIR")}</div> BANGUNAN PARKIR (JPB - 12)
        </div>
        <div class="wr">{$label('44', 'TIPE BANGUNAN')}{$opt('1', 'Tipe 4', false)}{$opt('2', 'Tipe 3', false)}{$opt('3', 'Tipe 2', false)}{$opt('4', 'Tipe 1', false)}</div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "APARTEMEN")}</div> APARTEMEN (JPB=13)
        </div>
        <div class="wr">{$label('45', 'KELAS BANGUNAN')}{$opt('1', 'Kelas 1', false)}{$opt('2', 'Kelas 2', false)}{$opt('3', 'Kelas 3', false)}{$opt('4', 'Kelas 4', false)}</div>
        <div class="extra" style="display: grid; grid-template-columns: 1fr 1fr 1.2fr; gap: 8px;">
          <div style="display: flex; flex-direction: column; gap: 2px;">{$label('46', 'JML APARTEMEN')} {$cells('', 4)}</div>
          <div style="display: flex; flex-direction: column; gap: 2px;">{$label('47', 'LUAS KMR DG AC SENTRAL (M2)')} {$cells('', 6)}</div>
          <div style="display: flex; flex-direction: column; gap: 2px;">{$label('48', 'LUAS RUANG LAIN DGN AC SENTRAL (M2)')} {$cells('', 6)}</div>
        </div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "TANGKI_MINYAK")}</div> TANGKI MINYAK (JPB=15)
        </div>
        <div class="wr">{$label('49', 'KAPASITAS TANGKI (M3)')} {$cells('', 6)}</div>
        <div class="wr">{$label('50', 'LETAK TANGKI')}{$opt('1', 'Di Atas Tanah', false)}{$opt('2', 'Di Bawah Tanah', false)}</div>
      </div>
      <div class="nr">
        <div class="nl" style="display: flex; align-items: center; gap: 8px;">
          <div class="cb">{$cb($f['jenisBangunan'] === "GEDUNG_SEKOLAH")}</div> GEDUNG SEKOLAH (JPB-16)
        </div>
        <div class="wr">{$label('51', 'KELAS BANGUNAN')}{$opt('1', 'Kelas 1', false)}{$opt('2', 'Kelas 2', false)}</div>
      </div>
    </div>
    {$bar('E', 'PENILAIAN INDIVIDUAL ( X 1000 Rp. )')}
    <div class="blk compact"><div class="g2"><div class="it pad" style="display: flex; align-items: center; gap: 8px;"><span>52. NILAI SISTEM</span> {$cells('', 10)}</div><div class="it pad side" style="display: flex; align-items: center; gap: 8px;"><span>53. NILAI INDIVIDUAL</span> {$cells('', 10)}</div></div></div>
    {$bar('F', 'IDENTITAS PENDATA / PEJABAT YANG BERWENANG')}
    <div class="blk idb"><div class="col"><div class="ct">PETUGAS PENDATA</div><div class="idr"><span>54. TGL. KUNJUNGAN KEMBALI</span><div class="dt">{$cells('', 2)} / {$cells('', 2)} / {$cells('', 4)}</div></div><div class="lf"><span>55. TGL. PENDATAAN</span><div class="lv"></div></div><div class="lf"><span>56. TANDA TANGAN</span><div class="lv"></div></div><div class="lf"><span>57. NAMA JELAS</span><div class="lv"></div></div><div class="lf"><span>58. NIP</span><div class="lv"></div></div></div><div class="col"><div class="ct">PEJABAT YANG BERWENANG</div><div class="idr"><span>59. TGL. PENELITIAN</span><div class="dt">{$cells('', 2)} / {$cells('', 2)} / {$cells('', 4)}</div></div><div class="lf"><span>56. TANDA TANGAN</span><div class="lv"></div></div><div class="lf"><span>57. NAMA JELAS</span><div class="lv"></div></div><div class="lf"><span>58. NIP.</span><div class="lv"></div></div></div></div>
  </section>
HTML;
 }
}
