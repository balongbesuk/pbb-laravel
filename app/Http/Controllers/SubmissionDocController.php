<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Submission};
use App\Services\SubmissionDocx;
use Illuminate\Http\Request;

/** Unduh dokumen DOCX pengajuan (SPOP/LSPOP/MUTASI/PECAH). Admin saja,
 *  sama seperti daftar pengajuan masuk; route didaftarkan terpisah. */
class SubmissionDocController extends Controller {
 public function download(Request $request, Submission $submission) {
  abort_unless($request->user()?->role === 'ADMIN', 403);
  $bin = SubmissionDocx::make($submission);
  AuditLog::record('SUBMISSION_DOCX_DOWNLOAD', 'Submission', $submission->code,
   $submission->type, $request->user()->id);
  return response($bin, 200, [
   'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
   'Content-Disposition' => 'attachment; filename="' . SubmissionDocx::filename($submission) . '"',
   'Content-Length' => strlen($bin),
   'Cache-Control' => 'private, no-store',
  ]);
 }
}
