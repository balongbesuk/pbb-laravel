import { Head, Link, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { FileDown, Landmark, Printer, SearchCheck } from 'lucide-react'

const typeLabel=t=>({BARU:'Pengajuan SPPT Baru',MUTASI:'Mutasi SPPT',PECAH:'Pecah SPPT',SPOP:'SPOP / LSPOP',LSPOP:'SPOP / LSPOP'}[t]||t||'-')
// Tint terang + teks gelap, kontras AA di atas putih.
const statusClass=s=>({
  DIAJUKAN:'bg-amber-100 text-amber-900',
  DIPROSES:'bg-sky-100 text-sky-900',
  SELESAI:'bg-emerald-100 text-emerald-900',
  DITOLAK:'bg-rose-100 text-rose-900',
}[s]||'bg-zinc-200 text-zinc-800')
const statusText=s=>({
  DIAJUKAN:'Pengajuan diterima desa dan menunggu diproses.',
  DIPROSES:'Pengajuan sedang diproses petugas desa.',
  SELESAI:'Pengajuan selesai diproses.',
  DITOLAK:'Pengajuan ditolak. Baca catatan admin di bawah atau hubungi kantor desa.',
}[s]||'')
const fmtDate=v=>{
  if(!v) return '-'
  const d=new Date(String(v).replace(' ','T'))
  return Number.isNaN(d.getTime())?String(v)
    :d.toLocaleString('id-ID',{day:'numeric',month:'long',year:'numeric',hour:'2-digit',minute:'2-digit'})
}

export default function Status(props){
  const page=usePage().props
  const village=props.village||page.village||{}
  const flash=props.flash||page.flash||{}
  const submission=props.submission||props.result||props.data||null
  const initialCode=props.code||submission?.code
    ||new URLSearchParams(window.location.search).get('code')||''
  const [code,setCode]=useState(initialCode)
  const searched=Boolean(initialCode)
  const namaTersensor=submission?.nama_pemohon_tersensor||submission?.nama_tersensor||submission?.nama_pemohon||submission?.nama||''
  const catatan=submission?.catatan_admin||submission?.catatan||''
  const tanggal=submission?.created_at||submission?.tanggal||submission?.updated_at
  const enc=encodeURIComponent(submission?.code||initialCode)

  return <div className="min-h-screen bg-[#f4f6f4]">
    <Head title="Cek Status Pengajuan"/>
    <header className="mx-auto flex w-full max-w-3xl flex-wrap items-center gap-3 px-4 py-5">
      {village.logo_url
        ?<img src={village.logo_url} alt={`Logo Desa ${village.nama_desa||''}`} width={44} height={44} className="h-11 w-11 rounded-lg bg-white object-contain p-1 border border-slate-200"/>
        :<div className="rounded-lg bg-[#14532d] text-white p-2"><Landmark aria-hidden="true"/></div>}
      <div className="min-w-0">
        <div className="font-extrabold">PBB Manager</div>
        <div className="text-xs text-slate-600">Desa {village.nama_desa}{village.kecamatan?` · ${village.kecamatan}`:''}{village.kabupaten?` · ${village.kabupaten}`:''}</div>
      </div>
      <Link href="/" className="btn btn-light ml-auto">Kembali ke Portal</Link>
    </header>

    <main className="mx-auto w-full max-w-3xl px-4 pb-16">
      <section className="card p-6 sm:p-8">
        <h1 className="flex items-center gap-2 text-2xl font-extrabold">
          <SearchCheck className="text-emerald-800" aria-hidden="true"/> Cek Status Pengajuan</h1>
        <p className="mt-1 text-sm text-slate-600">
          Masukkan kode pengajuan yang Anda terima sesudah mengirim formulir ke desa.</p>

        <form method="get" action="/pengajuan/status" className="mt-5 flex flex-col gap-2 sm:flex-row">
          <div className="flex-1">
            <label htmlFor="kode-pengajuan" className="block text-sm font-bold">Kode Pengajuan</label>
            <input id="kode-pengajuan" name="code" className="input mt-1 font-mono uppercase"
              placeholder="Misal: PGJ-2026-0001" autoComplete="off" required
              value={code} onChange={e=>setCode(e.target.value)}/></div>
          <button type="submit" className="btn btn-green sm:self-end">Cek Status</button>
        </form>

        {(props.message||flash.error)&&<div role="alert"
          className="mt-4 rounded-xl border border-rose-300 bg-rose-50 p-3 font-semibold text-rose-800">
          {props.message||flash.error}</div>}

        {searched&&!submission&&!props.message&&!flash.error&&<div role="alert"
          className="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950">
          <p className="font-extrabold">Kode tidak ditemukan.</p>
          <p className="mt-1 text-sm">Periksa kembali kode pengajuan Anda, termasuk huruf dan tanda hubungnya.</p>
        </div>}

        {submission&&<div className="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p className="text-xs font-bold uppercase tracking-wide text-slate-600">Kode Pengajuan</p>
              <p className="break-all font-mono text-2xl font-extrabold">{submission.code||initialCode}</p>
            </div>
            <span className={`badge ${statusClass(submission.status)}`}>{submission.status}</span>
          </div>
          {statusText(submission.status)&&
            <p className="mt-2 text-sm font-semibold text-slate-700">{statusText(submission.status)}</p>}
          <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
            <div><dt className="text-xs font-bold uppercase tracking-wide text-slate-600">Jenis Pengajuan</dt>
              <dd className="font-bold">{typeLabel(submission.type||submission.jenis)}</dd></div>
            <div><dt className="text-xs font-bold uppercase tracking-wide text-slate-600">Tanggal Pengajuan</dt>
              <dd className="font-bold">{fmtDate(tanggal)}</dd></div>
            {namaTersensor&&<div><dt className="text-xs font-bold uppercase tracking-wide text-slate-600">Nama Pemohon</dt>
              <dd className="font-bold">{namaTersensor}</dd></div>}
            {submission.nop&&<div><dt className="text-xs font-bold uppercase tracking-wide text-slate-600">NOP</dt>
              <dd className="font-mono font-bold">{submission.nop}</dd></div>}
          </dl>
          <div className="mt-4 rounded-xl border border-slate-200 bg-white p-4">
            <h2 className="text-sm font-extrabold">Catatan Admin</h2>
            <p className="mt-1 whitespace-pre-wrap text-sm text-slate-700">
              {catatan||'Belum ada catatan dari petugas desa.'}</p>
          </div>
          <div className="mt-5 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
            <a href={`/pengajuan/${enc}/cetak`} target="_blank" rel="noopener noreferrer" className="btn btn-green">
              <Printer size={18}/> Cetak Dokumen</a>
            {submission.type!=='SPOP'&&<a href={`/pengajuan/${enc}/docx`} className="btn">
              <FileDown size={18}/> Unduh DOCX</a>}
            <Link href="/" className="btn btn-light">Kembali ke Portal</Link>
          </div>
        </div>}
      </section>
    </main>
  </div>
}
