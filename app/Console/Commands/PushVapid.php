<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
class PushVapid extends Command {
 protected $signature='push:vapid';
 protected $description='Buat pasangan kunci VAPID untuk Web Push (salin ke .env, jangan dibagikan)';
 public function handle(): int {
  $keys=VAPID::createVapidKeys();
  $this->info('Salin ke .env (kunci privat rahasia, jangan commit):');
  $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
  $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
  $this->line('VAPID_SUBJECT=mailto:admin@contoh.desa.id');
  return self::SUCCESS;
 }
}
