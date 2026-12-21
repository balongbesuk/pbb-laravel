<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('push_subscriptions', function (Blueprint $t) {
   $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
   $t->string('endpoint',500)->unique(); $t->string('p256dh'); $t->string('auth');
   $t->string('user_agent')->nullable(); $t->timestamps();
  });
  Schema::table('archive_files', function (Blueprint $t) {
   $t->string('scan_status')->default('NEEDS_OCR'); // TEXT_EXTRACTED|NEEDS_OCR
   $t->text('extracted_text')->nullable();
   $t->string('detected_nop')->nullable(); $t->integer('detected_tahun')->nullable();
  });
 }
 public function down(): void {
  Schema::dropIfExists('push_subscriptions');
  Schema::table('archive_files', fn(Blueprint $t)=>$t->dropColumn(['scan_status','extracted_text','detected_nop','detected_tahun']));
 }
};
