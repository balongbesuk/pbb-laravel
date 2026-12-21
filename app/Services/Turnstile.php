<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
class Turnstile {
 public function enabled(): bool { return (bool) config('services.turnstile.secret_key'); }
 public function verify(?string $token, ?string $ip): bool {
  if (!$this->enabled()) return true; // mode lokal tanpa kunci
  if (!$token) return false;
  try {
   $r=Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify',[
    'secret'=>config('services.turnstile.secret_key'),'response'=>$token,'remoteip'=>$ip]);
   return $r->successful() && $r->json('success')===true;
  } catch (\Throwable) { return false; }
 }
}
