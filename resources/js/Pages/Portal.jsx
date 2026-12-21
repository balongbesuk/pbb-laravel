import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { Search, MapPin, Ruler, Wallet, User, Printer, Landmark, Info, FileDown, FilePlus2, FileText, Split, CreditCard, History, AlertCircle } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { rp, statusBadge } from '../Layout'
import PublicMap from './PublicMap'
export default function Portal({siteKey,turnstileEnabled,results,message,publicMapEnabled,
  pembayaranTerakhir,lastPayments,recentPayments,belumBayarPerWilayah,unpaidByRegion,wilayahBelumBayar,epay_url,epayUrl}) {
  const {village,errors}=usePage().props
  // Prop opsional dari server; beberapa nama alias diterima. Kosong = tidak tampil.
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
  return <div className="min-h-screen bg-[#050B14] text-white">
    <Head title="Cek Status PBB"/>
    <header className="max-w-5xl mx-auto px-4 py-5 flex flex-wrap gap-3 items-center justify-between">
      <div className="flex items-center gap-3">{village?.logo_url
        ?<img src={village.logo_url} alt={`Logo Desa ${village?.nama_desa||''}`} className="h-11 w-11 object-contain rounded-xl bg-white/10 p-1"/>
        :<div className="bg-emerald-500 rounded-xl p-2"><Landmark/></div>}
      <div><div className="font-black">PBB Manager</div><div className="text-xs text-blue-200/70">Desa {village?.nama_desa} · {village?.kecamatan} · {village?.kabupaten}</div></div></div>
      <Link href="/login" className="btn bg-white text-[#0A192F]">Login Petugas</Link>
    </header>
    <main className="max-w-3xl mx-auto px-4 pb-16 pt-6 space-y-5">
      <section className="rounded-3xl bg-[#0A192F] border border-white/10 p-6 text-center shadow-2xl">
        <h1 className="text-2xl font-black uppercase tracking-tight">Cek Status PBB</h1>
        <p className="text-sm text-blue-200/70 mt-2">Masukkan NOP atau Nama Wajib Pajak untuk melihat informasi pembayaran Pajak Bumi dan Bangunan tahun {village?.tahun_pajak}.</p>
        <form onSubmit={submit} className="mt-6 space-y-3">
          <div className="flex flex-col sm:flex-row gap-3">
            <div className="relative flex-1"><Search className="absolute left-3.5 top-3.5 text-slate-500"/>
              <input aria-label="NOP atau nama wajib pajak" className="input pl-11 !h-12 !rounded-2xl text-slate-900" value={form.data.q} onChange={e=>form.setData('q',e.target.value)} placeholder="Misal: 35.17.118... atau NAMA ANDA" maxLength={30} required/></div>
            <button className="btn btn-green !h-12 sm:w-32 !rounded-2xl" disabled={form.processing||(siteKey&&!form.data['cf-turnstile-response'])}>{form.processing?'Mencari…':'Cari Data'}</button>
          </div>
          {siteKey&&<div ref={box} className="flex justify-center min-h-[65px]"/>}
          {siteKey&&turnstileError&&<p className="text-rose-400 text-sm">Verifikasi keamanan gagal dimuat. Periksa koneksi lalu muat ulang halaman.</p>}
          {errors.q&&<p className="text-rose-400 text-sm">{errors.q}</p>}
        </form>
        <div className="mt-5 flex gap-3 text-left text-xs bg-amber-50/10 border border-amber-500/30 text-amber-200 rounded-2xl p-4"><Info className="shrink-0" size={18}/>
          <p><b>Info:</b> Warga dapat mengecek status pelunasan dari halaman ini. Cetak kwitansi dan unduh E-SPPT memerlukan PIN 4 digit nomor urut NOP dari SPPT.</p></div>
        {epay&&<a href={epay} target="_blank" rel="noopener noreferrer" className="btn btn-green !h-12 w-full mt-4 !rounded-2xl">
          <CreditCard size={18}/>Bayar PBB Online via EPAY</a>}
      </section>
      {lastPaid.length>0&&<section className="rounded-3xl bg-[#0A192F] border border-white/10 p-5">
        <h2 className="font-black flex items-center gap-2"><History size={18} className="text-emerald-400"/>Pembayaran Terakhir</h2>
        <ul className="mt-3 divide-y divide-white/5 text-sm">
          {lastPaid.map((p,i)=><li key={p.id??i} className="py-2.5 flex flex-wrap gap-x-3 gap-y-1 items-baseline justify-between">
            <span><b>{p.nama_wp||p.nama||'Wajib Pajak'}</b>
              {(p.wilayah||p.dusun||p.alamat)&&<span className="text-blue-200/70"> · {p.wilayah||p.dusun||p.alamat}</span>}
              {(p.tanggal_bayar||p.tanggal||p.paid_at)&&<span className="block text-xs text-blue-200/60">{p.tanggal_bayar||p.tanggal||p.paid_at}</span>}</span>
            {(p.nominal??p.jumlah??p.amount)!=null&&<b className="text-emerald-400">{rp(p.nominal??p.jumlah??p.amount)}</b>}
          </li>)}
        </ul></section>}
      {unpaid.length>0&&<section className="rounded-3xl bg-[#0A192F] border border-white/10 p-5">
        <h2 className="font-black flex items-center gap-2"><AlertCircle size={18} className="text-amber-400"/>Belum Bayar per Wilayah</h2>
        <ul className="mt-3 divide-y divide-white/5 text-sm">
          {unpaid.map((w,i)=><li key={w.id??i} className="py-2.5 flex flex-wrap gap-x-3 gap-y-1 items-baseline justify-between">
            <span><b>{w.wilayah||w.nama||w.dusun||'Wilayah'}</b>
              {(w.jumlah_objek??w.jumlah??w.count)!=null&&<span className="text-blue-200/70"> · {w.jumlah_objek??w.jumlah??w.count} objek belum lunas</span>}</span>
            {(w.total_tagihan??w.nominal??w.total)!=null&&<b className="text-amber-300">{rp(w.total_tagihan??w.nominal??w.total)}</b>}
          </li>)}
        </ul></section>}
      {message&&<div className="rounded-2xl border border-orange-500/30 bg-orange-950/40 text-orange-300 p-4 text-center font-semibold">{message}</div>}
      {results?.map(item=><article key={item.id} className="rounded-3xl bg-[#0A192F] border border-white/10 overflow-hidden">
        <div className="p-5 bg-gradient-to-r from-[#0F203B] to-[#0A192F]/50 border-b border-white/5 flex justify-between gap-4">
          <div><p className="text-xs font-black uppercase tracking-widest text-blue-300/80">{item.nop}</p>
          <h2 className="text-xl font-black">{item.nama_wp}</h2></div>{statusBadge(item.status)}</div>
        <div className="p-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm text-blue-100">
          <div><div className="text-xs uppercase font-bold text-blue-200/80 flex gap-1"><MapPin size={14}/>Alamat Objek</div><b>{item.alamat}</b></div>
          <div><div className="text-xs uppercase font-bold text-blue-200/80 flex gap-1"><Ruler size={14}/>Luas Objek</div><b>T: {item.luas_tanah} m² · B: {item.luas_bangunan} m²</b></div>
          {item.tagihan!==null&&<div><div className="text-xs uppercase font-bold text-blue-200/80 flex gap-1"><Wallet size={14}/>Sisa Tagihan</div><b className="text-emerald-400 text-lg">{rp(item.tagihan)}</b></div>}
          <div><div className="text-xs uppercase font-bold text-blue-200/80 flex gap-1"><User size={14}/>Petugas Penarik</div><b>{item.petugas?.nama||'Belum Ada Petugas'}</b></div>
          <div><div className="text-xs uppercase font-bold text-blue-200/80">Jatuh Tempo</div><b>{village?.jatuh_tempo} {village?.tahun_pajak}</b></div>
          {item.tanggal_bayar&&<div><div className="text-xs uppercase font-bold text-blue-200/80">Terbayar</div><b>{item.tanggal_bayar}</b></div>}
        </div>
        {village?.show_receipt_public&&<div className="p-4 bg-[#050B14]/40 border-t border-white/5 flex flex-col sm:flex-row gap-2">
          {item.status==='LUNAS'&&<button className="btn btn-green flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'kwitansi'})}}><Printer size={18}/>Cetak Bukti Lunas</button>}
          <button className="btn flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'esppt'})}}><FileDown size={18}/>Unduh E-SPPT {item.tahun}</button></div>}
      </article>)}
      <section className="space-y-4">
        <div className="flex items-center gap-4"><div className="h-px flex-1 bg-gradient-to-r from-transparent via-emerald-500/30 to-transparent"/>
        <span className="text-xs font-black uppercase tracking-[.3em] text-blue-200/80">Layanan Mandiri</span>
        <div className="h-px flex-1 bg-gradient-to-r from-emerald-500/30 via-emerald-500/30 to-transparent"/></div>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <Link href="/pengajuan" title="Pengajuan SPPT PBB Baru" className="flex items-center gap-4 p-4 rounded-3xl bg-white/5 hover:bg-white/10 border border-white/5 hover:border-emerald-500/30 transition-all active:scale-[.98]">
            <div className="w-12 h-12 rounded-2xl bg-emerald-500/10 flex items-center justify-center shrink-0"><FilePlus2 className="text-emerald-400"/></div>
            <div><p className="text-xs font-black uppercase tracking-widest text-emerald-400">Pengajuan Baru</p>
            <p className="text-xs font-medium text-blue-200/80">Daftarkan Objek Pajak Baru</p></div></Link>
          <Link href="/spop" title="Isi Formulir SPOP / LSPOP" className="flex items-center gap-4 p-4 rounded-3xl bg-white/5 hover:bg-white/10 border border-white/5 hover:border-amber-500/30 transition-all active:scale-[.98]">
            <div className="w-12 h-12 rounded-2xl bg-amber-500/10 flex items-center justify-center shrink-0"><FileText className="text-amber-500"/></div>
            <div><p className="text-xs font-black uppercase tracking-widest text-amber-500">SPOP / LSPOP</p>
            <p className="text-xs font-medium text-blue-200/80">Form SPOP / LSPOP Mandiri</p></div></Link>
          <Link href="/pengajuan?type=PECAH" title="Pengajuan Pecah SPPT" className="flex items-center gap-4 p-4 rounded-3xl bg-white/5 hover:bg-white/10 border border-white/5 hover:border-sky-500/30 transition-all active:scale-[.98]">
            <div className="w-12 h-12 rounded-2xl bg-sky-500/10 flex items-center justify-center shrink-0"><Split className="text-sky-400"/></div>
            <div><p className="text-xs font-black uppercase tracking-widest text-sky-400">Pecah SPPT</p>
            <p className="text-xs font-medium text-blue-200/80">Pengajuan Pemecahan Objek Pajak</p></div></Link>
        </div>
      </section>
      {publicMapEnabled&&<PublicMap/>}
    </main>
    {pinFor&&<div role="dialog" aria-modal="true" aria-label="Verifikasi PIN NOP" className="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50" onClick={e=>e.target===e.currentTarget&&setPinFor(null)}>
      <form onSubmit={e=>{e.preventDefault();pinForm.post('/cek/pin')}} className="bg-white text-slate-900 rounded-3xl p-6 w-full max-w-sm space-y-4">
        <h2 className="text-xl font-black">Verifikasi PIN NOP</h2>
        <p className="text-sm font-bold text-emerald-700">{pinForm.data.tujuan==='esppt'?'Untuk unduh E-SPPT':'Untuk cetak kwitansi'}</p>
        <p className="text-sm text-slate-600">Masukkan 4 digit nomor urut NOP (sebelum digit paling akhir) dari SPPT fisik.</p>
        <input aria-label="PIN 4 digit nomor urut NOP" className="input text-center text-2xl tracking-[.5em]" inputMode="numeric" maxLength={4} value={pinForm.data.pin} onChange={e=>pinForm.setData('pin',e.target.value.replace(/\D/g,''))} autoFocus/>
        {errors.pin&&<p className="text-rose-600 text-sm font-semibold">{errors.pin}</p>}
        <div className="flex gap-2"><button type="button" className="btn btn-light flex-1" onClick={()=>setPinFor(null)}>Batal</button>
        <button className="btn btn-green flex-1" disabled={pinForm.processing}>Verifikasi</button></div>
      </form></div>}
  </div>
}
