<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('village_configs', function (Blueprint $t) {
   $t->id(); $t->string('nama_desa')->default(''); $t->string('kecamatan')->default('');
   $t->string('kabupaten')->default(''); $t->string('alamat_kantor')->nullable();
   $t->string('nama_kades')->nullable(); $t->integer('tahun_pajak')->default(2026);
   $t->string('jatuh_tempo')->default('31 Agustus'); $t->boolean('show_nominal_pajak')->default(false);
   $t->boolean('show_receipt_public')->default(true); $t->integer('admin_fee')->default(2000);
   $t->string('bapenda_url')->nullable(); $t->boolean('enable_bapenda_sync')->default(false);
   $t->timestamps();
  });
  Schema::create('tax_data', function (Blueprint $t) {
   $t->id(); $t->string('nop')->index(); $t->string('nama_wp'); $t->string('alamat_objek');
   $t->double('luas_tanah')->default(0); $t->double('luas_bangunan')->default(0);
   $t->double('ketetapan')->default(0); $t->double('tagihan_denda')->default(0);
   $t->double('pembayaran')->default(0); $t->double('pokok')->default(0); $t->double('denda')->default(0);
   $t->double('lebih_bayar')->default(0); $t->date('tanggal_bayar')->nullable();
   $t->double('sisa_tagihan')->default(0); $t->string('tempat_bayar')->nullable();
   $t->integer('tahun')->index(); $t->string('dusun')->nullable(); $t->string('rt')->nullable(); $t->string('rw')->nullable();
   $t->string('status')->default('UNMATCHED'); $t->string('payment_status')->default('BELUM_LUNAS')->index();
   $t->foreignId('penarik_id')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamps(); $t->index(['tahun','payment_status']); $t->index(['tahun','dusun']); $t->unique(['nop','tahun']);
  });
  Schema::create('payment_ledgers', function (Blueprint $t) {
   $t->id(); $t->foreignId('tax_data_id')->nullable()->constrained('tax_data')->nullOnDelete();
   $t->string('nop')->index(); $t->integer('tahun'); $t->string('nama_wp')->nullable();
   $t->string('from_status')->nullable(); $t->string('to_status');
   $t->double('amount_before')->default(0); $t->double('amount_after')->default(0);
   $t->double('sisa_before')->default(0); $t->double('sisa_after')->default(0);
   $t->date('tanggal_bayar')->nullable(); $t->string('tempat_bayar')->nullable();
   $t->string('source'); $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('payment_ledgers'); Schema::dropIfExists('tax_data'); Schema::dropIfExists('village_configs'); }
};
