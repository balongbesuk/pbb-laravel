<?php
namespace App\Http\Middleware;
use App\Models\VillageConfig;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Saklar fitur di Pengaturan: mati berarti endpoint ditolak, bukan hanya disembunyikan. */
class EnsureFeatureEnabled {
 private const LABELS=['enable_archive'=>'Arsip E-SPPT','enable_push'=>'Notifikasi push',
  'enable_pbb_mobile'=>'PBB Mobile'];
 public function handle(Request $request, Closure $next, string $feature): Response {
  if (VillageConfig::current()->featureEnabled($feature)) return $next($request);
  $msg=(self::LABELS[$feature]??'Fitur ini').' sedang dinonaktifkan oleh admin desa.';
  if ($request->is('api/*') || $request->expectsJson())
   return response()->json(['success'=>false,'error'=>$msg],403);
  abort(403,$msg);
 }
}
