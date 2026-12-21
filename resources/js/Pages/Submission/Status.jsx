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

  return <div className="min-h-screen">
    <Head title="Cek Status Pengajuan"/>
    <div className="gov-strip"><div className="wrap">
      <span><b>Desa {village.nama_desa}</b>{village.kecamatan?` · Kecamatan ${village.kecamatan}`:''}{village.kabupaten?` · ${village.kabupaten}`:''}</span>
      <span className="sm:ml-auto">Layanan pengajuan PBB</span>
    </div></div>
    <header className="masthead"><div className="wrap">
      {village.logo_url
        ?<img src={village.logo_url} alt={`Logo Desa ${village.nama_desa||''}`} width={44} height={44} className="h-11 w-11 object-contain"/>
        :<div className="brand-mark"><Landmark size={24} aria-hidden="true"/></div>}
      <div className="min-w-0 flex-1">
        <div className="brand-name">PBB Manager</div>
        <div className="brand-sub">Status pengajuan Desa {village.nama_desa}</div>
      </div>
      <Link href="/" className="btn btn-light ml-auto">Kembali ke Portal</Link>
    </div></header>

    <main className="wrap py-6 sm:py-8 pb-16">
      <div className="mb-6">
        <div className="crumb">Layanan mandiri · Pengajuan</div>
        <h1 className="page-title mt-1">Cek Status Pengajuan</h1>
        <p className="mt-1 text-slate-700">Masukkan kode pengajuan yang Anda terima sesudah mengirim formulir ke desa.</p>
      </div>
      <div className="grid gap-5 lg:grid-cols-12 items-start">
      <section className="panel lg:col-span-5">
        <div className="panel-head"><h2 className="flex items-center gap-2"><SearchCheck size={19} className="text-emerald-800" aria-hidden="true"/> Kode pengajuan</h2></div>
        <div className="panel-body">

        <form method="get" action="/pengajuan/status" className="flex flex-col gap-3">
          <div className="flex-1">
            <label htmlFor="kode-pengajuan" className="block text-sm font-bold">Kode Pengajuan</label>
            <input id="kode-pengajuan" name="code" className="input mt-1 font-mono uppercase"
              placeholder="Misal: PGJ-2026-0001" autoComplete="off" required
              value={code} onChange={e=>setCode(e.target.value)}/></div>
          <button type="submit" className="btn btn-green w-full">Cek Status</button>
        </form>

        </div>
      </section>
      <section className="lg:col-span-7" aria-label="Hasil status pengajuan">
        {!searched&&<div className="notice"><SearchCheck size={18} className="shrink-0" aria-hidden="true"/>
          <p>Hasil status tampil di sini sesudah kode pengajuan dimasukkan.</p></div>}
        {(props.message||flash.error)&&<div role="alert"
          className="mt-4 rounded-xl border border-rose-300 bg-rose-50 p-3 font-semibold text-rose-800">
          {props.message||flash.error}</div>}

        {searched&&!submission&&!props.message&&!flash.error&&<div role="alert"
          className="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950">
          <p className="font-extrabold">Kode tidak ditemukan.</p>
          <p className="mt-1 text-sm">Periksa kembali kode pengajuan Anda, termasuk huruf dan tanda hubungnya.</p>
        </div>}

        {submission&&<div className="panel p-5">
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
      </div>
    </main>
  </div>
}
