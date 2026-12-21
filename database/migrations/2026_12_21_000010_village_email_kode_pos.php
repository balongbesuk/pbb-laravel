<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  // Email dan kode pos desa untuk kop surat keterangan pengajuan.
  foreach (['email', 'kode_pos'] as $col)
   if (!Schema::hasColumn('village_configs', $col))
    Schema::table('village_configs', fn(Blueprint $t) => $t->string($col)->nullable());
 }
 public function down(): void {
  foreach (['email', 'kode_pos'] as $col)
   if (Schema::hasColumn('village_configs', $col))
    Schema::table('village_configs', fn(Blueprint $t) => $t->dropColumn($col));
 }
};
