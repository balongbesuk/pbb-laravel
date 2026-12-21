<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('archive_files', function (Blueprint $t) {
   // Pratinjau-koreksi: hasil ekstrak/OCR hanya draf sampai admin mengonfirmasi.
   $t->string('review_status')->default('PENDING'); // PENDING|CONFIRMED
   $t->text('ocr_text')->nullable();
   $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamp('reviewed_at')->nullable();
  });
 }
 public function down(): void {
  Schema::table('archive_files', function (Blueprint $t) {
   $t->dropForeign(['reviewed_by']);
   $t->dropColumn(['review_status','ocr_text','reviewed_by','reviewed_at']);
  });
 }
};
