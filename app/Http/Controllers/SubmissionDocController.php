<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Submission,VillageConfig};
use App\Services\{SpopPrint,SubmissionDocx,SubmissionLetter};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumen pengajuan: cetak HTML dan unduh DOCX.
 * Admin lewat id, publik lewat kode pengajuan (DOCX hanya non-SPOP).
 */
class SubmissionDocController extends Controller {
 public function download(Request $request, Submission $submission) {
  abort_unless($request->user()?->role === 'ADMIN', 403);
  return $this->docxResponse($submission, $request->user()->id);
 }

 public function printAdmin(Request $request, Submission $submission) {
  abort_unless($request->user()?->role === 'ADMIN', 403);
  AuditLog::record('SUBMISSION_PRINT', 'Submission', $submission->code,
   $submission->type, $request->user()->id);
  return $this->htmlResponse($submission);
 }

 public function printPublic(string $code) {
  return $this->htmlResponse($this->byCode($code));
 }

 public function docxPublic(string $code) {
  $submission = $this->byCode($code);
  abort_if($submission->type === 'SPOP' || $submission->type === 'LSPOP', 404);
  return $this->docxResponse($submission, null);
 }

 private function byCode(string $code): Submission {
  $submission = Submission::where('code', strtoupper(trim($code)))->first();
  abort_unless($submission, 404);
  return $submission;
 }

 private function htmlResponse(Submission $submission) {
  $cfg = VillageConfig::current();
  if ($submission->type === 'SPOP' || $submission->type === 'LSPOP') {
   $data = is_array($submission->data) ? $submission->data : [];
   $spop = is_array($data['spop'] ?? null) ? $data['spop']
    : ModuleController::legacySpop(['nama_pemohon' => $submission->nama_pemohon,
      'nop' => $submission->nop]);
   $html = SpopPrint::html($spop, $cfg, $this->sketDataUri($data));
  } else {
   $html = SubmissionLetter::html(SubmissionLetter::fromSubmission($submission), $cfg);
  }
  return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8',
   'Cache-Control' => 'private, no-store']);
 }

 private function docxResponse(Submission $submission, ?int $actorId) {
  $bin = SubmissionDocx::make($submission);
  AuditLog::record('SUBMISSION_DOCX_DOWNLOAD', 'Submission', $submission->code,
   $submission->type, $actorId);
  return response($bin, 200, [
   'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
   'Content-Disposition' => 'attachment; filename="' . SubmissionDocx::filename($submission) . '"',
   'Content-Length' => strlen($bin),
   'Cache-Control' => 'private, no-store',
  ]);
 }

 /** Sket tersimpan privat disematkan sebagai data URI di dokumen cetak. */
 private function sketDataUri(array $data): ?string {
  $path = $data['sket_path'] ?? null;
  if (!is_string($path) || !str_starts_with($path, 'pengajuan/sket/')
   || str_contains($path, '..')) return null;
  try {
   if (!Storage::disk('local')->exists($path)) return null;
   $bin = Storage::disk('local')->get($path);
  } catch (\Throwable) {
   return null;
  }
  $info = $bin ? @getimagesizefromstring($bin) : false;
  if ($info === false || !in_array($info['mime'],
   ['image/png','image/jpeg','image/gif','image/webp'], true)) return null;
  return 'data:' . $info['mime'] . ';base64,' . base64_encode($bin);
 }
}
