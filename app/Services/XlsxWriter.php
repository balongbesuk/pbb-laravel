<?php
namespace App\Services;
/** Penulis .xlsx minimal (inlineStr + angka) tanpa dependensi baru. */
class XlsxWriter {
 /** @param array<int,array<int,string|int|float|null>> $rows baris pertama = header */
 public static function make(array $rows, array $widths=[]): string {
  $sheetRows='';
  foreach($rows as $ri=>$row){
   $cells='';
   foreach(array_values($row) as $ci=>$v){
    $ref=self::col($ci).($ri+1); $style=$ri===0?' s="1"':'';
    if($v===null||$v==='') $cells.='<c r="'.$ref.'"'.$style.'/>';
    elseif(is_int($v)||is_float($v)) $cells.='<c r="'.$ref.'"'.$style.'><v>'.$v.'</v></c>';
    else $cells.='<c r="'.$ref.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.htmlspecialchars((string)$v,ENT_XML1).'</t></is></c>';
   }
   $sheetRows.='<row r="'.($ri+1).'">'.$cells.'</row>';
  }
  $cols='';
  foreach($widths as $i=>$w) $cols.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.$w.'" customWidth="1"/>';
  $lastCol=self::col(max(0,count($rows[0]??[])-1));
  $sheet='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
   .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
   .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
   .($cols?'<cols>'.$cols.'</cols>':'').'<sheetData>'.$sheetRows.'</sheetData>'
   .'<autoFilter ref="A1:'.$lastCol.max(1,count($rows)).'"/></worksheet>';
  $files=[
   '[Content_Types].xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
   '_rels/.rels'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
   'xl/workbook.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/></sheets></workbook>',
   'xl/_rels/workbook.xml.rels'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
   'xl/styles.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0A192F"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
   'xl/worksheets/sheet1.xml'=>$sheet,
  ];
  $tmp=tempnam(sys_get_temp_dir(),'xlsx');
  $zip=new \ZipArchive(); $zip->open($tmp,\ZipArchive::OVERWRITE);
  foreach($files as $name=>$content) $zip->addFromString($name,$content);
  $zip->close();
  $data=file_get_contents($tmp); @unlink($tmp);
  return $data;
 }
 private static function col(int $i): string { $s=''; $i++; while($i>0){$i--;$s=chr(65+$i%26).$s;$i=intdiv($i,26);} return $s; }
}
