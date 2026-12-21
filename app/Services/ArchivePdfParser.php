<?php
namespace App\Services;
/**
 * Parse arsip dari lapisan teks asli PDF, pola yang sama dengan KkPdfParser
 * OpenSIDOCR: teks digital di dalam file diekstrak langsung (operator
 * Tj/TJ/'/" pada stream FlateDecode maupun polos), murni PHP — tanpa OCR,
 * tanpa mesin/model, tanpa API luar, tidak menebak huruf dari piksel.
 * Foto dan PDF hasil pindai tidak punya lapisan teks: status
 * NO_TEXT_LAYER, admin diminta mengunggah PDF asli atau mengisi manual.
 * Hasil deteksi hanya draf pratinjau koreksi, tidak pernah diterapkan
 * otomatis ke arsip/data pajak.
 */
class ArchivePdfParser {
 private const MAX_BYTES=20*1024*1024;
 private const MAX_STREAMS=200;
 private const MAX_TEXT=20000;
 /** @return array{status:string,text:?string,nop:?string,tahun:?int,nama:?string,alamat:?string,nominal:?int,reason:?string} */
 public static function parse(string $path, ?string $mime=null): array {
  $noText=['status'=>'NO_TEXT_LAYER','text'=>null,'nop'=>null,'tahun'=>null,'nama'=>null,'alamat'=>null,'nominal'=>null,
   'reason'=>'Tidak ada lapisan teks (foto/hasil pindai) — unggah PDF asli atau isi NOP/tahun manual di pratinjau. Tidak ditebak.'];
  if (!is_file($path) || filesize($path)>self::MAX_BYTES) return $noText;
  $raw=file_get_contents($path);
  if ($raw===false || !str_starts_with($raw,'%PDF')) return $noText;
  $text='';
  if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s',$raw,$m)) {
   foreach (array_slice($m[1],0,self::MAX_STREAMS) as $stream) {
    $decoded=@gzuncompress($stream);
    $content=$decoded===false?$stream:$decoded;
    if (!str_contains($content,'BT')) continue;
    $text.=self::contentText($content);
    if (strlen($text)>=self::MAX_TEXT) break;
   }
  }
  $text=trim(mb_substr(preg_replace('/[ \t]+/',' ',$text),0,self::MAX_TEXT));
  if (mb_strlen($text)<10) return $noText;
  return ['status'=>'TEXT_EXTRACTED','text'=>$text,
   'nop'=>self::detectNop($text),'tahun'=>self::detectTahun($text),
   'nama'=>self::detectNama($text),'alamat'=>self::detectAlamat($text),
   'nominal'=>self::detectNominal($text),'reason'=>null];
 }
 /** Teks satu content stream, urut operator tampilnya. */
 private static function contentText(string $c): string {
  $lit='\((?:\\\\.|[^\\\\()])*\)';
  $hex='<[0-9A-Fa-f\s]+>';
  $pattern='/\[(?:[^\[\]]|'.$lit.')*\]\s*TJ'          // [(a) -120 (b)] TJ
   .'|'.$lit.'\s*(?:Tj|\')'                            // (teks) Tj / '
   .'|(?:-?[\d.]+\s+){2}'.$lit.'\s*"'                 // aw ac (teks) "
   .'|'.$hex.'\s*Tj'                                   // <686578> Tj
   .'|\b(?:Td|TD|T\*)\b/s';                            // pindah baris
  if (!preg_match_all($pattern,$c,$m)) return '';
  $out='';
  foreach ($m[0] as $op) {
   if (preg_match('/^(?:Td|TD|T\*)$/',$op)) { $out.="\n"; continue; }
   if (str_ends_with($op,'TJ')) { $out.=self::arrayText($op)."\n"; continue; }
   if (preg_match('/^<([0-9A-Fa-f\s]+)>/',$op,$h)) { $out.=self::decodeHex($h[1])."\n"; continue; }
   if (preg_match('/'.$lit.'/s',$op,$s)) $out.=self::decodeLiteral(substr($s[0],1,-1))."\n";
  }
  return $out;
 }
 /** Isi array TJ: potongan teks + angka kerning (jarak kata = angka sangat negatif). */
 private static function arrayText(string $op): string {
  $lit='\((?:\\\\.|[^\\\\()])*\)';
  if (!preg_match_all('/'.$lit.'|<[0-9A-Fa-f\s]+>|-?\d+(?:\.\d+)?/s',$op,$m)) return '';
  $out='';
  foreach ($m[0] as $tok) {
   if ($tok[0]==='(') $out.=self::decodeLiteral(substr($tok,1,-1));
   elseif ($tok[0]==='<') $out.=self::decodeHex(substr($tok,1,-1));
   elseif ((float)$tok<-120 && $out!=='' && !str_ends_with($out,' ')) $out.=' ';
  }
  return $out;
 }
 private static function decodeLiteral(string $s): string {
  $s=preg_replace_callback('/\\\\([0-7]{1,3})/',fn($m)=>chr(octdec($m[1])&0xFF),$s);
  $s=strtr($s,['\\('=>'(','\\)'=>')','\\\\'=>'\\','\\n'=>"\n",'\\r'=>"\r",'\\t'=>"\t",
   '\\b'=>"\x08",'\\f'=>"\x0C","\\\r\n"=>'',"\\\n"=>'',"\\\r"=>'']);
  return self::toUtf8($s);
 }
 private static function decodeHex(string $s): string {
  $s=preg_replace('/\s+/','',$s);
  if (strlen($s)%2) $s.='0';
  return self::toUtf8(hex2bin($s)?:'');
 }
 private static function toUtf8(string $s): string {
  if (str_starts_with($s,"\xFE\xFF")) return mb_convert_encoding(substr($s,2),'UTF-8','UTF-16BE');
  if (preg_match('/^(?:\x00.)+$/s',$s)) return mb_convert_encoding($s,'UTF-8','UTF-16BE');
  return mb_check_encoding($s,'UTF-8') ? $s : mb_convert_encoding($s,'UTF-8','Windows-1252');
 }
 public static function detectNop(string $text): ?string {
  if (preg_match('/\b\d{2}\.\d{2}\.\d{3}\.\d{3}\.\d{3}-\d{4}\.\d\b/',$text,$m)) return $m[0];
  if (preg_match('/\b(\d{18})\b/',$text,$m)) return self::formatNop($m[1]);
  // Berlabel NOP dengan pemisah longgar (titik/strip/spasi), tetap wajib 18 digit.
  if (preg_match('/NOP\D{0,10}(\d[\d.\-\s]{16,30}\d)/i',$text,$m)) {
   $digits=preg_replace('/\D/','',$m[1]);
   if (strlen($digits)===18) return self::formatNop($digits);
  }
  return null;
 }
 private static function formatNop(string $d): string {
  return substr($d,0,2).'.'.substr($d,2,2).'.'.substr($d,4,3).'.'.substr($d,7,3)
   .'.'.substr($d,10,3).'-'.substr($d,13,4).'.'.substr($d,17,1);
 }
 public static function detectTahun(string $text): ?int {
  if (preg_match('/(?:tahun(?:\s+pajak)?|thn)\D{0,20}(20\d{2})/i',$text,$m)) return (int)$m[1];
  return null;
 }
 // --- Field SPPT utuh: draf pratinjau, tidak pernah diterapkan otomatis ---
 private static function clean(?string $v): ?string {
  $v=trim(preg_replace('/\s+/',' ',(string)$v)," \t:.-");
  return $v!=='' && mb_strlen($v)<=150 ? $v : null;
 }
 public static function detectNama(string $text): ?string {
  // Baris dua kolom "ALAMAT OP : ... NAMA WP : <nama>" dan stub "Nama WP : <nama>".
  if (preg_match_all('/NAMA\s+WP\s*:\s*([^\n]+)/i',$text,$m))
   foreach ($m[1] as $v) if ($n=self::clean($v)) return $n;
  if (preg_match('/(?:nama wajib pajak|wajib pajak)\s*:\s*([^\n]+)/i',$text,$m))
   return self::clean($m[1]);
  return null;
 }
 public static function detectAlamat(string $text): ?string {
  // Stub bawah: "Alamat Objek : <alamat>".
  if (preg_match('/Alamat\s+Objek\s*:\s*([^\n]+)/i',$text,$m) && ($a=self::clean($m[1]))) {
   // Lengkapi blok/RT/RW + desa dari kolom kiri atas bila ada.
   $extra=[];
   if (preg_match('/^BLOK\s+\S+\s+RT\.?\s*\d+\s+RW\.?\s*\d+/mi',$text,$b)) $extra[]=self::clean($b[0]);
   if (preg_match('/^DESA\s*:\s*([^\n]+?)(?=\s+BLOK\b|$)/mi',$text,$d)) $extra[]='Desa '.self::clean($d[1]);
   $full=self::clean(implode(', ',array_filter([$a,...$extra])));
   return $full ?: $a;
  }
  if (preg_match('/ALAMAT\s+OP\s*:\s*([^\n]+?)(?=\s+NAMA\s+WP\b|$)/i',$text,$m))
   return self::clean($m[1]);
  if (preg_match('/(?:alamat objek pajak|alamat)\s*:\s*([^\n]+)/i',$text,$m))
   return self::clean($m[1]);
  return null;
 }
 public static function detectNominal(string $text): ?int {
  $amount='(?:Rp\.?\s*)?([0-9]{1,3}(?:[.,][0-9]{3})+|[0-9]{4,})';
  // Stub: "PBB-P2 yang harus dibayar : Rp 12.345" / utama: label lalu baris ": 12,345".
  if (preg_match('/yang harus dibayar\s*:\s*'.$amount.'/i',$text,$m))
   return (int)preg_replace('/\D/','',$m[1]);
  if (preg_match('/PBB YANG HARUS DIBAYAR[^\n]*\n\s*:\s*'.$amount.'/i',$text,$m))
   return (int)preg_replace('/\D/','',$m[1]);
  if (preg_match('/(?:jumlah yang harus dibayar|total tagihan|nominal)\s*:?\s*'.$amount.'/i',$text,$m))
   return (int)preg_replace('/\D/','',$m[1]);
  return null;
 }
}
