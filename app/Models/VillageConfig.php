<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VillageConfig extends Model {
 protected $guarded=[];
 protected function casts(): array { return ['show_nominal_pajak'=>'boolean','show_receipt_public'=>'boolean','enable_bapenda_sync'=>'boolean','enable_public_gis'=>'boolean','enable_pbb_mobile'=>'boolean','enable_bapenda_payment'=>'boolean','is_jombang_bapenda'=>'boolean','enable_archive'=>'boolean','enable_push'=>'boolean','map_center_lat'=>'float','map_center_lng'=>'float']; }
 public static function current(): self { return static::firstOrCreate(['id'=>1]); }
 // Null (baris lama sebelum kolom saklar ada) dianggap aktif agar fitur yang
 // sudah jalan tidak mati sendiri. Hanya false eksplisit yang mematikan.
 public function featureEnabled(string $feature): bool { return $this->{$feature}!==false; }
}
