<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  // Profil petugas: avatar + tanda tangan (path privat di disk local).
  Schema::table('users', function (Blueprint $t) {
   $t->string('avatar_path')->nullable();
   $t->string('signature_path')->nullable();
  });
  // Notifikasi in-app (bukan Laravel Notification agar tidak bentrok nama).
  Schema::create('app_notifications', function (Blueprint $t) {
   $t->id();
   $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
   $t->string('title');
   $t->text('body')->nullable();
   $t->string('url')->nullable();
   $t->timestamp('read_at')->nullable();
   $t->timestamps();
   $t->index(['user_id','read_at']);
  });
 }
 public function down(): void {
  Schema::dropIfExists('app_notifications');
  Schema::table('users', fn(Blueprint $t)=>$t->dropColumn(['avatar_path','signature_path']));
 }
};
