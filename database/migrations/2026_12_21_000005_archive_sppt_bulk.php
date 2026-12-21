<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('archive_files', function (Blueprint $t) {
   // Draf parse SPPT utuh + hasil koreksi admin (metadata arsip saja).
   $t->string('detected_nama')->nullable(); $t->string('detected_alamat')->nullable();
   $t->unsignedBigInteger('detected_nominal')->nullable();
   $t->string('nama_wp')->nullable(); $t->string('alamat')->nullable();
   $t->unsignedBigInteger('nominal')->nullable();
   $t->string('sha256',64)->nullable()->unique(); // anti duplikat impor massal
  });
 }
 public function down(): void {
  Schema::table('archive_files', function (Blueprint $t) {
   $t->dropUnique(['sha256']);
   $t->dropColumn(['detected_nama','detected_alamat','detected_nominal','nama_wp','alamat','nominal','sha256']);
  });
 }
};
