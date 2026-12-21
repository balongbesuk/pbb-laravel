<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('village_configs', function (Blueprint $t) {
   $t->boolean('enable_pbb_mobile')->default(true);
   $t->string('bapenda_payment_url')->nullable();
   $t->boolean('enable_bapenda_payment')->default(true);
   $t->string('bapenda_region_name')->default('Bapenda');
   $t->boolean('is_jombang_bapenda')->default(false);
  });
  Schema::create('audit_logs', function (Blueprint $t) {
   $t->id(); $t->string('action')->index(); $t->string('entity')->nullable();
   $t->string('entity_label')->nullable(); $t->text('details')->nullable();
   $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamps();
  });
  Schema::create('transfer_requests', function (Blueprint $t) {
   $t->id(); $t->foreignId('tax_data_id')->constrained('tax_data')->cascadeOnDelete();
   $t->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
   $t->foreignId('receiver_id')->constrained('users')->cascadeOnDelete();
   $t->string('type')->default('GIVE'); $t->string('status')->default('PENDING')->index();
   $t->text('message')->nullable(); $t->timestamps();
  });
  Schema::create('submissions', function (Blueprint $t) {
   $t->id(); $t->string('code')->unique(); $t->string('type')->index(); // SPOP|LSPOP|MUTASI
   $t->string('nop')->nullable()->index(); $t->string('nama_pemohon');
   $t->string('alamat')->nullable(); $t->string('telepon')->nullable();
   $t->text('keterangan')->nullable(); $t->json('data')->nullable();
   $t->string('status')->default('DIAJUKAN')->index();
   $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
   $t->text('catatan_admin')->nullable(); $t->timestamps();
  });
  Schema::create('archive_files', function (Blueprint $t) {
   $t->id(); $t->string('nop')->nullable()->index(); $t->integer('tahun')->nullable();
   $t->string('nama_file'); $t->string('path'); $t->string('mime')->nullable();
   $t->unsignedBigInteger('size')->default(0);
   $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamps();
  });
  Schema::create('mobile_tokens', function (Blueprint $t) {
   $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
   $t->string('token_hash')->unique(); $t->timestamp('last_used_at')->nullable();
   $t->timestamp('expires_at')->nullable(); $t->timestamps();
  });
  Schema::create('mobile_sync_operations', function (Blueprint $t) {
   $t->id(); $t->string('client_op_id')->unique();
   $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
   $t->unsignedBigInteger('tax_id'); $t->string('status'); $t->string('outcome');
   $t->timestamps();
  });
 }
 public function down(): void {
  Schema::dropIfExists('mobile_sync_operations'); Schema::dropIfExists('mobile_tokens');
  Schema::dropIfExists('archive_files'); Schema::dropIfExists('submissions');
  Schema::dropIfExists('transfer_requests'); Schema::dropIfExists('audit_logs');
  Schema::table('village_configs', fn(Blueprint $t)=>$t->dropColumn(['enable_pbb_mobile','bapenda_payment_url','enable_bapenda_payment','bapenda_region_name','is_jombang_bapenda']));
 }
};
