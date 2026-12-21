import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { Search, Landmark, Info, FileDown, Printer, CreditCard, History, AlertCircle, ChevronRight, ArrowLeftRight, FileText } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { rp, statusBadge } from '../Layout'
import PublicMap from './PublicMap'

// Portal warga modern government: strip identitas, masthead, pita pencarian
// penuh (judul kiri, panel cari kanan), lalu grid layanan + informasi.
export default function Portal({siteKey,turnstileEnabled,results,message,publicMapEnabled,
  pembayaranTerakhir,lastPayments,recentPayments,belumBayarPerWilayah,unpaidByRegion,wilayahBelumBayar,epay_url,epayUrl}) {
  const {village,errors}=usePage().props
  const lastPaid=[pembayaranTerakhir,lastPayments,recentPayments].find(Array.isArray)||[]
  const unpaid=[belumBayarPerWilayah,unpaidByRegion,wilayahBelumBayar].find(Array.isArray)||[]
  const epay=[epay_url,epayUrl,village?.epay_url].find(u=>typeof u==='string'&&u.startsWith('https://'))
  const form=useForm({q:'','cf-turnstile-response':''})
  const [pinFor,setPinFor]=useState(null); const pinForm=useForm({id:'',pin:'',tujuan:'kwitansi'})
  const box=useRef(null); const widget=useRef(null)
  const [turnstileError,setTurnstileError]=useState(false)
  // Token Turnstile sekali pakai + kedaluwarsa ~5 menit: kosongkan dan reset
  // widget sesudah tiap pencarian, kalau tidak pencarian kedua selalu ditolak.
  const resetTurnstile=()=>{ form.setData('cf-turnstile-response','')
    if(widget.current!==null) window.turnstile?.reset(widget.current) }
  useEffect(()=>{ if(!siteKey) return
    const s=document.createElement('script'); s.src='https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'; s.async=true
    s.onload=()=>{ widget.current=window.turnstile?.render(box.current,{sitekey:siteKey,appearance:'always',
      callback:t=>{setTurnstileError(false); form.setData('cf-turnstile-response',t)},
      'expired-callback':()=>form.setData('cf-turnstile-response',''),
      'error-callback':()=>{setTurnstileError(true); form.setData('cf-turnstile-response','')}}) }
    s.onerror=()=>setTurnstileError(true)
    document.head.appendChild(s)
    return ()=>{ if(widget.current!==null) window.turnstile?.remove(widget.current); widget.current=null; s.remove() }
  },[siteKey])
  const submit=e=>{e.preventDefault(); form.post('/cek',{preserveScroll:true,onFinish:resetTurnstile})}
  const desa=`Desa ${village?.nama_desa||''}`
  const wilayah=[village?.kecamatan&&`Kecamatan ${village.kecamatan}`,village?.kabupaten].filter(Boolean).join(' · ')
  const layanan=[
    ['/pengajuan','Pengajuan Baru','Daftarkan objek pajak baru'],
    ['/spop','SPOP / LSPOP','Formulir SPOP / LSPOP mandiri'],
    ['/pengajuan?type=PECAH','Pecah SPPT','Pengajuan pemecahan objek pajak'],
    ['/pengajuan/status','Cek Status Pengajuan','Lihat proses pengajuan dengan kode'],
  ]
  return <div className="min-h-screen flex flex-col">
    <Head title="Cek Status PBB"/>
    <div className="gov-strip"><div className="wrap">
      <span><b>{desa}</b>{wilayah?` · ${wilayah}`:''}</span>
      <span className="sm:ml-auto">Pajak Bumi dan Bangunan tahun {village?.tahun_pajak}</span>
    </div></div>
    <header className="masthead"><div className="wrap">
      {village?.logo_url
        ?<img src={village.logo_url} alt={`Logo ${desa}`} width={44} height={44} className="h-11 w-11 object-contain"/>
        :<div className="brand-mark"><Landmark size={24} aria-hidden="true"/></div>}
      <div className="min-w-0 flex-1">
        <div className="brand-name">PBB Manager</div>
        <div className="brand-sub">Layanan PBB {desa}{wilayah?`, ${wilayah}`:''}</div>
      </div>
      <Link href="/login" className="btn btn-light ml-auto">Login Petugas</Link>
    </div></header>

    <section className="hero-band"><div className="wrap">
      <div>
        <h1 className="hero-title">Cek status PBB Anda</h1>
        <p className="hero-lead">Lihat status pelunasan Pajak Bumi dan Bangunan tahun {village?.tahun_pajak} dengan NOP atau nama wajib pajak, tanpa perlu datang ke kantor desa.</p>
        <dl className="hero-facts">
          <div><dt>Tahun pajak</dt><dd>{village?.tahun_pajak||'-'}</dd></div>
          <div><dt>Jatuh tempo</dt><dd>{village?.jatuh_tempo||'-'}</dd></div>
          <div><dt>Layanan</dt><dd>{layanan.length} mandiri</dd></div>
        </dl>
      </div>
      <div className="search-panel">
        <h2>Pencarian data pajak</h2>
        <form onSubmit={submit} className="mt-3 space-y-3">
          <label className="block text-sm font-bold" htmlFor="portal-q">NOP atau nama wajib pajak</label>
          <div className="relative">
            <Search className="absolute left-3.5 top-3.5 text-slate-500" size={20} aria-hidden="true"/>
            <input id="portal-q" className="input pl-11 !h-12" value={form.data.q}
              onChange={e=>form.setData('q',e.target.value)}
              placeholder="Misal: 35.17.118... atau NAMA ANDA" maxLength={30} required/>
          </div>
          {siteKey&&<div ref={box} className="flex justify-center min-h-[65px]"/>}
          {siteKey&&turnstileError&&<p className="text-rose-700 text-sm font-semibold">Verifikasi keamanan gagal dimuat. Periksa koneksi lalu muat ulang halaman.</p>}
          {errors.q&&<p className="text-rose-700 text-sm font-semibold">{errors.q}</p>}
          <button className="btn btn-green !h-12 w-full" disabled={form.processing||(siteKey&&!form.data['cf-turnstile-response'])}>
            {form.processing?'Mencari…':'Cari Data'}</button>
        </form>
        {epay&&<a href={epay} target="_blank" rel="noopener noreferrer" className="btn w-full mt-3">
          <CreditCard size={18}/>Bayar PBB Online via EPAY</a>}
        <p className="mt-3 flex gap-2 text-[13px] text-slate-600"><Info size={16} className="shrink-0 mt-0.5" aria-hidden="true"/>
          Cetak kwitansi dan unduh E-SPPT memerlukan PIN 4 digit nomor urut NOP dari SPPT.</p>
      </div>
    </div></section>

    <main className="wrap flex-1 py-8 sm:py-10">
      {(message||results?.length>0)&&<section className="mb-10" aria-label="Hasil pencarian">
        <div className="section-head"><h2>Hasil pencarian</h2></div>
        {message&&<div className="notice" role="status"><Info size={18} className="shrink-0" aria-hidden="true"/><p>{message}</p></div>}
        <div className="space-y-4">
        {results?.map(item=><article key={item.id} className="panel overflow-hidden">
          <div className="result-head">
            <div><p className="text-sm font-semibold text-slate-600">{item.nop}</p>
            <h3 className="text-xl font-extrabold">{item.nama_wp}</h3></div>{statusBadge(item.status)}</div>
          <dl className="spec-grid">
            <div className="spec"><dt>Alamat objek</dt><dd>{item.alamat}</dd></div>
            <div className="spec"><dt>Luas objek</dt><dd>Tanah {item.luas_tanah} m² · Bangunan {item.luas_bangunan} m²</dd></div>
            {item.tagihan!==null&&<div className="spec"><dt>Sisa tagihan</dt><dd className="text-amber-900 text-lg money">{rp(item.tagihan)}</dd></div>}
            <div className="spec"><dt>Petugas penarik</dt><dd>{item.petugas?.nama||'Belum ada petugas'}</dd></div>
            <div className="spec"><dt>Jatuh tempo</dt><dd>{village?.jatuh_tempo} {village?.tahun_pajak}</dd></div>
            {item.tanggal_bayar&&<div className="spec"><dt>Terbayar</dt><dd>{item.tanggal_bayar}</dd></div>}
          </dl>
          <div className="px-4 py-3 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:flex-wrap gap-2">
            {village?.show_receipt_public&&item.status==='LUNAS'&&<button className="btn btn-green flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'kwitansi'})}}><Printer size={18}/>Cetak Bukti Lunas</button>}
            {village?.show_receipt_public&&<button className="btn flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'esppt'})}}><FileDown size={18}/>Unduh E-SPPT {item.tahun}</button>}
            <button className="btn btn-light flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'mutasi'})}}><ArrowLeftRight size={18}/>Mutasi/Pecah</button>
            <button className="btn btn-light flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'spop'})}}><FileText size={18}/>SPOP/LSPOP</button>
          </div>
        </article>)}
        </div>
      </section>}

      <div className="grid gap-10 lg:grid-cols-12">
        <section className="lg:col-span-5" aria-label="Layanan mandiri">
          <div className="section-head"><h2>Layanan mandiri</h2></div>
          <nav className="service-list" aria-label="Layanan mandiri">
            {layanan.map(([href,nama,desc],i)=><Link key={href} href={href}>
              <span className="service-no">{String(i+1).padStart(2,'0')}</span>
              <span><span className="service-name">{nama}</span><span className="service-desc">{desc}</span></span>
              <ChevronRight size={20} className="text-slate-400" aria-hidden="true"/>
            </Link>)}
          </nav>
          <p className="mt-4 text-sm text-slate-600">Pengajuan yang terkirim tercatat di desa dan dapat dipantau dengan kode pengajuan. Dokumen hasil pengajuan dicetak untuk dibawa ke kantor desa.</p>
        </section>

        <div className="lg:col-span-7 space-y-10">
          {lastPaid.length>0&&<section aria-label="Pembayaran terakhir">
            <div className="section-head"><h2>Pembayaran terakhir</h2></div>
            <div className="panel"><ul className="divide-y divide-slate-200">
              {lastPaid.map((p,i)=><li key={p.id??i} className="px-4 py-3 flex flex-wrap gap-x-3 gap-y-1 items-baseline justify-between">
                <span><b>{p.nama_wp||p.nama||'Wajib Pajak'}</b>
                  {(p.wilayah||p.dusun||p.alamat)&&<span className="text-slate-600"> · {p.wilayah||p.dusun||p.alamat}</span>}
                  {(p.tanggal_bayar||p.tanggal||p.paid_at)&&<span className="block text-xs text-slate-600">{p.tanggal_bayar||p.tanggal||p.paid_at}</span>}</span>
                {(p.nominal??p.jumlah??p.amount)!=null&&<b className="text-emerald-800 money">{rp(p.nominal??p.jumlah??p.amount)}</b>}
              </li>)}
            </ul></div>
          </section>}
          {unpaid.length>0&&<section aria-label="Belum bayar per wilayah">
            <div className="section-head"><h2>Belum bayar per wilayah</h2></div>
            <div className="panel"><ul className="divide-y divide-slate-200">
              {unpaid.map((w,i)=><li key={w.id??i} className="px-4 py-3 flex flex-wrap gap-x-3 gap-y-1 items-baseline justify-between">
                <span><b>{w.wilayah||w.nama||w.dusun||'Wilayah'}</b>
                  {(w.jumlah_objek??w.jumlah??w.count)!=null&&<span className="text-slate-600"> · {w.jumlah_objek??w.jumlah??w.count} objek belum lunas</span>}</span>
                {(w.total_tagihan??w.nominal??w.total)!=null&&<b className="text-amber-900 money">{rp(w.total_tagihan??w.nominal??w.total)}</b>}
              </li>)}
            </ul></div>
          </section>}
          {!lastPaid.length&&!unpaid.length&&<section aria-label="Informasi pembayaran">
            <div className="section-head"><h2>Informasi pembayaran</h2></div>
            <div className="notice"><AlertCircle size={18} className="shrink-0" aria-hidden="true"/>
              <p>Belum ada ringkasan pembayaran yang ditampilkan. Gunakan pencarian di atas untuk melihat status objek pajak Anda.</p></div>
          </section>}
        </div>
      </div>

      {publicMapEnabled&&<section className="mt-12" aria-label="Peta wilayah">
        <div className="section-head"><h2>Peta wilayah</h2></div>
        <PublicMap/>
      </section>}
    </main>

    <footer className="gov-footer"><div className="wrap">
      <span><b>PBB Manager</b> · {desa}{wilayah?`, ${wilayah}`:''}</span>
      <span className="inline-flex items-center gap-2"><History size={15} aria-hidden="true"/>Tahun pajak {village?.tahun_pajak} · Jatuh tempo {village?.jatuh_tempo}</span>
    </div></footer>

    {pinFor&&<div role="dialog" aria-modal="true" aria-label="Verifikasi PIN NOP" className="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50" onClick={e=>e.target===e.currentTarget&&setPinFor(null)}>
      <form onSubmit={e=>{e.preventDefault();pinForm.post('/cek/pin')}} className="bg-white text-slate-900 rounded-md p-6 w-full max-w-sm space-y-4">
        <h2 className="text-xl font-extrabold">Verifikasi PIN NOP</h2>
        <p className="text-sm font-bold text-emerald-800">{{esppt:'Untuk unduh E-SPPT',mutasi:'Untuk pengajuan Mutasi/Pecah SPPT',spop:'Untuk pengajuan SPOP/LSPOP'}[pinForm.data.tujuan]||'Untuk cetak kwitansi'}</p>
        <p className="text-sm text-slate-600">Masukkan 4 digit nomor urut NOP (sebelum digit paling akhir) dari SPPT fisik.{pinForm.data.tujuan==='mutasi'||pinForm.data.tujuan==='spop'?' Sesudah PIN benar, data objek ini terisi otomatis di formulir pengajuan.':''}</p>
        <input aria-label="PIN 4 digit nomor urut NOP" className="input text-center text-2xl tracking-[.5em]" inputMode="numeric" maxLength={4} value={pinForm.data.pin} onChange={e=>pinForm.setData('pin',e.target.value.replace(/\D/g,''))} autoFocus/>
        {errors.pin&&<p className="text-rose-700 text-sm font-semibold">{errors.pin}</p>}
        <div className="flex gap-2"><button type="button" className="btn btn-light flex-1" onClick={()=>setPinFor(null)}>Batal</button>
        <button className="btn btn-green flex-1" disabled={pinForm.processing}>Verifikasi</button></div>
      </form></div>}
  </div>
}
