<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  // Semua kolom baru nullable. enable_pbb_mobile sudah ada sejak
  // 000002 (saklar mobile dipakai ulang, tidak ditambah lagi);
  // hasColumn menjaga migration aman bila sebagian sudah terpasang.
  $add = function (string $col, callable $define) {
   if (!Schema::hasColumn('village_configs', $col))
    Schema::table('village_configs', fn(Blueprint $t) => $define($t));
  };
  $add('logo_path', fn(Blueprint $t) => $t->string('logo_path')->nullable());
  $add('map_center_lat', fn(Blueprint $t) => $t->double('map_center_lat')->nullable());
  $add('map_center_lng', fn(Blueprint $t) => $t->double('map_center_lng')->nullable());
  $add('enable_archive', fn(Blueprint $t) => $t->boolean('enable_archive')->nullable()->default(true));
  $add('enable_push', fn(Blueprint $t) => $t->boolean('enable_push')->nullable()->default(true));
  $add('epay_url', fn(Blueprint $t) => $t->string('epay_url')->nullable());
 }
 public function down(): void {
  foreach (['logo_path', 'map_center_lat', 'map_center_lng', 'enable_archive', 'enable_push', 'epay_url'] as $col)
   if (Schema::hasColumn('village_configs', $col))
    Schema::table('village_configs', fn(Blueprint $t) => $t->dropColumn($col));
 }
};
