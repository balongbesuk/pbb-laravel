<?php
namespace App\Services;
/** Penjaga SSRF untuk URL keluar yang bisa diatur (Bapenda, endpoint push):
 *  hanya HTTPS ke host publik. Sisa risiko DNS-rebinding TOCTOU diterima dan
 *  dicatat di README; IP literal privat/reserved selalu ditolak. */
class PublicHttpsUrl {
 public static function ok(?string $url): bool {
  if (!$url || !str_starts_with($url,'https://')) return false;
  $host=strtolower((string)parse_url($url,PHP_URL_HOST));
  if ($host==='' || $host==='localhost' || str_ends_with($host,'.local')
      || str_ends_with($host,'.internal')) return false;
  $ips=[];
  if (filter_var(trim($host,'[]'),FILTER_VALIDATE_IP)) $ips=[trim($host,'[]')];
  else {
   $a=@gethostbynamel($host)?:[];
   $aaaa=array_column(@dns_get_record($host,DNS_AAAA)?:[],'ipv6');
   $ips=array_merge($a,$aaaa);
  }
  foreach ($ips as $ip) {
   $flags=FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE
     |(str_contains($ip,':')?FILTER_FLAG_IPV6:FILTER_FLAG_IPV4);
   if (!filter_var($ip,FILTER_VALIDATE_IP,$flags)) return false;
  }
  return true;
 }
}
