<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
class Turnstile {
 // Aktif hanya bila DUA kunci terisi. Satu kunci saja = salah konfigurasi:
 // verify() gagal tertutup (fail-closed) agar portal tidak terasa terlindungi
 // padahal tidak, dan tidak lolos tanpa widget. Tanpa kunci sama sekali =
 // mode lokal, portal tetap jalan. Panduan: docs/TURNSTILE.md
 public function enabled(): bool {
  return (bool) trim((string) config('services.turnstile.site_key'))
   && (bool) trim((string) config('services.turnstile.secret_key'));
 }
 public function verify(?string $token, ?string $ip): bool {
  $site=trim((string) config('services.turnstile.site_key'));
  $secret=trim((string) config('services.turnstile.secret_key'));
  if (!$site && !$secret) return true; // mode lokal tanpa kunci
  if (!$site || !$secret || !$token) return false;
  try {
   $r=Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify',[
    'secret'=>$secret,'response'=>$token,'remoteip'=>$ip]);
   return $r->successful() && $r->json('success')===true;
  } catch (\Throwable) { return false; }
 }
}
