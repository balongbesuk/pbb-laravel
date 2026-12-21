<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('village_configs', fn(Blueprint $t)=>$t->boolean('enable_public_gis')->default(true));
 }
 public function down(): void {
  Schema::table('village_configs', fn(Blueprint $t)=>$t->dropColumn('enable_public_gis'));
 }
};
