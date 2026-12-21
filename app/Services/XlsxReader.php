<?php
namespace App\Services;
/** Pembaca .xlsx minimal (ZipArchive + SimpleXML), tanpa dependensi baru. */
class XlsxReader {
 /** @return array<int,array<int,string>> baris sel sebagai string */
 public static function rows(string $path): array {
  $zip=new \ZipArchive();
  if ($zip->open($path)!==true) throw new \RuntimeException('File xlsx tidak bisa dibuka.');
  $shared=[];
  if (($s=$zip->getFromName('xl/sharedStrings.xml'))!==false) {
   $xml=simplexml_load_string($s);
   foreach ($xml->si as $si) { $t=''; foreach ($si->xpath('.//*[local-name()="t"]') as $n) $t.=(string)$n; $shared[]=$t; }
  }
  // sheet pertama dari workbook rels, fallback sheet1
  $sheet='xl/worksheets/sheet1.xml';
  if ($zip->getFromName($sheet)===false) {
   for($i=0;$i<$zip->numFiles;$i++){ $n=$zip->getNameIndex($i); if(str_starts_with($n,'xl/worksheets/')&&str_ends_with($n,'.xml')){$sheet=$n;break;} }
  }
  $content=$zip->getFromName($sheet); $zip->close();
  if ($content===false) throw new \RuntimeException('Sheet xlsx tidak ditemukan.');
  $xml=simplexml_load_string($content); $out=[];
  foreach ($xml->xpath('//*[local-name()="row"]') as $row) {
   $cells=[];
   foreach ($row->xpath('./*[local-name()="c"]') as $c) {
    $ref=(string)$c['r']; $col=0;
    foreach (str_split(preg_replace('/\d/','',$ref)) as $ch) $col=$col*26+(ord(strtoupper($ch))-64);
    $type=(string)$c['t']; $v=$c->xpath('./*[local-name()="v"]'); $is=$c->xpath('./*[local-name()="is"]//*[local-name()="t"]');
    if ($type==='s' && $v) $val=$shared[(int)$v[0]]??'';
    elseif ($type==='inlineStr' && $is) { $val=''; foreach($is as $n)$val.=(string)$n; }
    elseif ($v) $val=(string)$v[0];
    else $val='';
    $cells[max(0,$col-1)]=$val;
   }
   if ($cells) { ksort($cells); $max=max(array_keys($cells)); $line=[]; for($i=0;$i<=$max;$i++)$line[]=$cells[$i]??''; $out[]=$line; }
  }
  return $out;
 }
}
