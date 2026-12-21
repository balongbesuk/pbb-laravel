<?php
namespace App\Services;
use App\Models\{PushSubscription,VillageConfig};
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
/** Web Push (VAPID). Diam saja bila kunci belum diisi; endpoint mati dibersihkan. */
class PushNotifier {
 public static function configured(): bool {
  return (bool)(config('services.vapid.public_key') && config('services.vapid.private_key'));
 }
 /** @param int[] $userIds @return array{sent:int,failed:int,configured:bool} */
 public static function sendToUsers(array $userIds, string $title, string $body, string $url='/'): array {
  // Saklar push mati: langganan lama pun tidak dikirimi.
  if (!VillageConfig::current()->featureEnabled('enable_push'))
   return ['sent'=>0,'failed'=>0,'configured'=>self::configured()];
  if (!self::configured() || !$userIds) return ['sent'=>0,'failed'=>0,'configured'=>self::configured()];
  $subs=PushSubscription::whereIn('user_id',$userIds)->get();
  if ($subs->isEmpty()) return ['sent'=>0,'failed'=>0,'configured'=>true];
  $sent=0;$failed=0;
  try {
   $push=new WebPush(['VAPID'=>[
    'subject'=>config('services.vapid.subject','mailto:admin@localhost'),
    'publicKey'=>config('services.vapid.public_key'),
    'privateKey'=>config('services.vapid.private_key'),
   ]]);
   $payload=json_encode(['title'=>$title,'body'=>$body,'url'=>$url]);
   foreach($subs as $s) $push->queueNotification(Subscription::create([
    'endpoint'=>$s->endpoint,'keys'=>['p256dh'=>$s->p256dh,'auth'=>$s->auth]]),$payload);
   foreach($push->flush() as $report){
    if($report->isSuccess()) $sent++;
    else { $failed++; if($report->isSubscriptionExpired())
     PushSubscription::where('endpoint',$report->getEndpoint())->delete(); }
   }
  } catch (\Throwable $e) { Log::warning('Push gagal: '.$e->getMessage()); $failed=$subs->count(); }
  return ['sent'=>$sent,'failed'=>$failed,'configured'=>true];
 }
}
