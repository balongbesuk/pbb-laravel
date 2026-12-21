<?php
namespace App\Services;
/** PDF teks minimal tanpa dependensi: Helvetica, multi-halaman, tabel sederhana. */
class SimplePdf {
 /** @param array<int,array{text:string,size?:int,bold?:bool,align?:string,gap?:int}> $lines */
 public static function text(array $lines, float $w=595.28, float $h=841.89, float $margin=42): string {
  $pages=[]; $ops=[]; $y=$h-$margin;
  foreach ($lines as $line) {
   $size=$line['size']??10; $gap=$line['gap']??($size+5);
   foreach (self::wrap((string)$line['text'],$size,$w-2*$margin) as $part) {
    if ($y<$margin+10) { $pages[]=$ops; $ops=[]; $y=$h-$margin; }
    $font=!empty($line['bold'])?'F2':'F1';
    $x=$margin;
    if (($line['align']??'')==='center') $x=max($margin,($w-self::width($part,$size))/2);
    if (($line['align']??'')==='right') $x=max($margin,$w-$margin-self::width($part,$size));
    $ops[]='BT /'.$font.' '.$size.' Tf '.round($x,2).' '.round($y,2).' Td ('.self::esc($part).') Tj ET';
    $y-=$gap;
   }
  }
  $pages[]=$ops;
  return self::assemble($pages,$w,$h);
 }
 /** Tabel landscape/portrait: header berulang tiap halaman. */
 public static function table(string $title, array $headers, array $rows, array $widths, bool $landscape=true): string {
  $w=$landscape?841.89:595.28; $h=$landscape?595.28:841.89; $m=30; $size=8; $rowH=14;
  $scale=($w-2*$m)/array_sum($widths); $widths=array_map(fn($x)=>$x*$scale,$widths);
  $pages=[]; $ops=[]; $y=$h-$m;
  $header=function() use (&$ops,&$y,$headers,$widths,$m,$rowH,$size,$title,$w){
   $ops[]='BT /F2 14 Tf '.$m.' '.round($y,2).' Td ('.self::esc($title).') Tj ET'; $y-=24;
   $x=$m;
   foreach($headers as $i=>$hd){ $ops[]='0.04 0.10 0.18 rg '.round($x,2).' '.round($y-4,2).' '.round($widths[$i],2).' '.$rowH.' re f';
    $ops[]='1 1 1 rg BT /F2 '.$size.' Tf '.round($x+3,2).' '.round($y,2).' Td ('.self::esc(self::fit((string)$hd,$size,$widths[$i]-6)).') Tj ET 0 0 0 rg'; $x+=$widths[$i]; }
   $y-=$rowH;
  };
  $header();
  foreach($rows as $ri=>$row){
   if($y<$m+$rowH){$pages[]=$ops;$ops=[];$y=$h-$m;$header();}
   if($ri%2){$ops[]='0.96 0.98 0.97 rg '.$m.' '.round($y-4,2).' '.round($w-2*$m,2).' '.$rowH.' re f 0 0 0 rg';}
   $x=$m;
   foreach(array_values($row) as $i=>$v){ $txt=self::fit((string)$v,$size,$widths[$i]-6);
    $right=is_numeric(str_replace(['.','Rp',' '],'',(string)$v));
    $tx=$right?$x+$widths[$i]-3-self::width($txt,$size):$x+3;
    $ops[]='BT /F1 '.$size.' Tf '.round($tx,2).' '.round($y,2).' Td ('.self::esc($txt).') Tj ET'; $x+=$widths[$i]; }
   $y-=$rowH;
  }
  $pages[]=$ops;
  return self::assemble($pages,$w,$h);
 }
 private static function assemble(array $pages,float $w,float $h): string {
  $objs=[]; $pageIds=[];
  // 1 catalog,2 pages,3 F1,4 F2, lalu per halaman page+content
  $next=5;
  foreach($pages as $ops){$pageIds[]=$next;$next+=2;}
  $objs[1]='<< /Type /Catalog /Pages 2 0 R >>';
  $objs[2]='<< /Type /Pages /Kids ['.implode(' ',array_map(fn($i)=>"$i 0 R",$pageIds)).'] /Count '.count($pages).' >>';
  $objs[3]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
  $objs[4]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
  foreach($pages as $idx=>$ops){
   $pid=$pageIds[$idx]; $cid=$pid+1; $stream=implode("\n",$ops);
   $objs[$pid]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.round($w,2).' '.round($h,2).'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$cid.' 0 R >>';
   $objs[$cid]='<< /Length '.strlen($stream).' >>'."\nstream\n".$stream."\nendstream";
  }
  ksort($objs); $pdf="%PDF-1.4\n"; $offsets=[];
  foreach($objs as $id=>$body){$offsets[$id]=strlen($pdf);$pdf.="$id 0 obj\n$body\nendobj\n";}
  $xref=strlen($pdf); $max=max(array_keys($objs));
  $pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";
  for($i=1;$i<=$max;$i++) $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
  $pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
  return $pdf;
 }
 private static function esc(string $s): string {
  $s=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s)?:$s;
  return str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],$s);
 }
 private static function width(string $s,int $size): float { return strlen(self::esc($s))*$size*0.52; }
 private static function fit(string $s,int $size,float $max): string {
  while($s!==''&&self::width($s,$size)>$max) $s=mb_substr($s,0,-1);
  return $s;
 }
 private static function wrap(string $s,int $size,float $max): array {
  if($s==='') return [''];
  $out=[];$line='';
  foreach(preg_split('/\s+/',$s) as $word){
   $try=$line===''?$word:"$line $word";
   if(self::width($try,$size)>$max&&$line!==''){$out[]=$line;$line=$word;}else $line=$try;
  }
  if($line!=='')$out[]=$line;
  return $out?:[''];
 }
}
