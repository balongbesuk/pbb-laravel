<?php
/**
 * Uji API mobile petugas PBB Laravel sebelum APK asli diarahkan ke sini.
 * Baca-saja secara bawaan; mode --tulis menguji tandai status idempoten +
 * konflik memakai satu data wilayah petugas (ubah lalu kembalikan status awal).
 *
 * Pakai:
 *   PBB_BASE=http://127.0.0.1:8013 PBB_USER=petugas PBB_PASS='...' \
 *     php scripts/uji-api-mobile.php [--tulis]
 * Kredensial hanya dari env, tidak ditulis ke file/log. Token tidak dicetak.
 */
$base=rtrim(getenv('PBB_BASE')?:'http://127.0.0.1:8013','/');
$user=getenv('PBB_USER'); $pass=getenv('PBB_PASS');
$tulis=in_array('--tulis',$argv,true);
if (!$user || !$pass) { fwrite(STDERR,"Isi PBB_USER dan PBB_PASS lewat env.\n"); exit(2); }
$fail=0;
function req(string $method,string $url,?array $body=null,?string $token=null): array {
 $ch=curl_init($url);
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,
  CURLOPT_CUSTOMREQUEST=>$method,
  CURLOPT_HTTPHEADER=>array_filter(['Content-Type: application/json','Accept: application/json',
   $token?"Authorization: Bearer $token":null])]);
 if ($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));
 $raw=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
 return [$code,json_decode((string)$raw,true)];
}
function cek(string $nama,bool $ok,string $detail=''): void {
 global $fail; if (!$ok) $fail++;
 echo ($ok?'LULUS':'GAGAL')."  $nama".($detail?" — $detail":'')."\n";
}
[$c,$r]=req('GET',"$base/api/mobile/health");
cek('health', $c===200 && ($r['status']??null)==='ok', "HTTP $c");
[$c,$r]=req('GET',"$base/api/mobile/connect");
cek('connect', $c===200 && ($r['success']??false), ($r['data']['namaDesa']??'').' '.($r['data']['tahunPajak']??''));
[$c,$r]=req('POST',"$base/api/mobile/auth/login",['username'=>$user,'password'=>$pass]);
cek('login petugas', $c===200 && !empty($r['magicToken']), "HTTP $c ".($r['error']??''));
if (empty($r['magicToken'])) { echo "Berhenti: login gagal.\n"; exit(1); }
$token=$r['magicToken'];
[$c,$r]=req('GET',"$base/api/mobile/officer/dashboard",$token ? null : null,$token);
cek('dashboard', $c===200 && isset($r['data']['total']), 'total='.($r['data']['total']??'?'));
[$c,$r]=req('GET',"$base/api/mobile/officer/taxpayers?limit=5",null,$token);
$rows=$r['data']??[];
cek('daftar WP wilayah', $c===200 && is_array($rows), count($rows).' baris contoh');
[$c]=req('GET',"$base/api/mobile/officer/taxpayers",null,'token-salah');
cek('token salah ditolak', $c===401, "HTTP $c");
if ($tulis && $rows) {
 $tax=$rows[0]; $awal=$tax['paymentStatus'];
 $tujuan=$awal==='LUNAS'?'BELUM_LUNAS':'LUNAS'; $op='uji-'.bin2hex(random_bytes(6));
 $payload=['taxId'=>$tax['id'],'status'=>$tujuan,'clientOpId'=>$op,'baseStatus'=>$awal];
 [$c,$r]=req('POST',"$base/api/mobile/officer/taxpayers/status",$payload,$token);
 cek('tandai status', $c===200 && ($r['data']['paymentStatus']??null)===$tujuan, "HTTP $c");
 [$c,$r]=req('POST',"$base/api/mobile/officer/taxpayers/status",$payload,$token);
 cek('kirim ulang idempoten (duplikat)', $c===200 && !empty($r['duplicate']), "HTTP $c");
 [$c,$r]=req('POST',"$base/api/mobile/officer/taxpayers/status",
  ['taxId'=>$tax['id'],'status'=>$awal,'clientOpId'=>$op.'-basi','baseStatus'=>$awal],$token);
 cek('antrean basi konflik 409', $c===409 && ($r['code']??null)==='SYNC_CONFLICT', "HTTP $c");
 [$c,$r]=req('POST',"$base/api/mobile/officer/taxpayers/status",
  ['taxId'=>$tax['id'],'status'=>$awal,'clientOpId'=>$op.'-pulih','baseStatus'=>$tujuan],$token);
 cek('status dikembalikan awal', $c===200 && ($r['data']['paymentStatus']??null)===$awal, "HTTP $c");
} elseif ($tulis) {
 cek('mode tulis', false, 'daftar WP kosong, tidak ada data uji');
} else {
 echo "Mode baca-saja. Tambah --tulis untuk uji tandai status + idempoten + konflik.\n";
}
echo $fail? "HASIL: $fail gagal\n" : "HASIL: semua lulus\n";
exit($fail?1:0);
