import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { Search, MapPin, Ruler, Wallet, User, Printer, Landmark, Info, FileDown, FilePlus2, FileText, Split, CreditCard, History, AlertCircle, SearchCheck, ArrowLeftRight } from 'lucide-react'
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
  return <div className="min-h-screen bg-[#f4f6f4]">
    <Head title="Cek Status PBB"/>
    <header className="bg-[#14532d] text-white"><div className="max-w-5xl mx-auto px-4 py-4 flex flex-wrap gap-3 items-center justify-between">
      <div className="flex items-center gap-3">{village?.logo_url
        ?<img src={village.logo_url} alt={`Logo Desa ${village?.nama_desa||''}`} width={44} height={44} className="h-11 w-11 object-contain rounded-lg bg-white p-1"/>
        :<div className="bg-white/15 rounded-lg p-2"><Landmark/></div>}
      <div><div className="font-extrabold">PBB Manager</div><div className="text-xs text-emerald-100">Desa {village?.nama_desa} · {village?.kecamatan} · {village?.kabupaten}</div></div></div>
      <Link href="/login" className="btn bg-white text-[#14532d] hover:bg-emerald-50">Login Petugas</Link>
    </div></header>
    <main className="max-w-3xl mx-auto px-4 pb-16 pt-6 space-y-5">
      <section className="card border-t-4 border-t-[#166534] p-6 sm:p-8">
        <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight">Cek status PBB</h1>
        <p className="text-base text-slate-700 mt-2 max-w-xl">Masukkan NOP atau Nama Wajib Pajak untuk melihat informasi pembayaran Pajak Bumi dan Bangunan tahun {village?.tahun_pajak}.</p>
        <form onSubmit={submit} className="mt-6 space-y-3">
          <div className="flex flex-col sm:flex-row gap-3">
            <div className="relative flex-1"><Search className="absolute left-3.5 top-3.5 text-slate-500"/>
              <input aria-label="NOP atau nama wajib pajak" className="input pl-11 !h-12" value={form.data.q} onChange={e=>form.setData('q',e.target.value)} placeholder="Misal: 35.17.118... atau NAMA ANDA" maxLength={30} required/></div>
            <button className="btn btn-green !h-12 sm:w-32" disabled={form.processing||(siteKey&&!form.data['cf-turnstile-response'])}>{form.processing?'Mencari…':'Cari Data'}</button>
          </div>
          {siteKey&&<div ref={box} className="flex justify-center min-h-[65px]"/>}
          {siteKey&&turnstileError&&<p className="text-rose-400 text-sm">Verifikasi keamanan gagal dimuat. Periksa koneksi lalu muat ulang halaman.</p>}
          {errors.q&&<p className="text-rose-400 text-sm">{errors.q}</p>}
        </form>
        <div className="mt-5 flex gap-3 text-left text-sm bg-amber-50 border border-amber-300 text-amber-950 rounded-lg p-4"><Info className="shrink-0" size={18}/>
          <p><b>Info:</b> Warga dapat mengecek status pelunasan dari halaman ini. Cetak kwitansi dan unduh E-SPPT memerlukan PIN 4 digit nomor urut NOP dari SPPT.</p></div>
        {epay&&<a href={epay} target="_blank" rel="noopener noreferrer" className="btn btn-green !h-12 w-full mt-4">
          <CreditCard size={18}/>Bayar PBB Online via EPAY</a>}
      </section>
      {lastPaid.length>0&&<section className="card p-5">
        <h2 className="font-extrabold flex items-center gap-2"><History size={18} className="text-emerald-800"/>Pembayaran Terakhir</h2>
        <ul className="mt-3 divide-y divide-slate-200 text-sm">
          {lastPaid.map((p,i)=><li key={p.id??i} className="py-2.5 flex flex-wrap gap-x-3 gap-y-1 items-baseline justify-between">
            <span><b>{p.nama_wp||p.nama||'Wajib Pajak'}</b>
              {(p.wilayah||p.dusun||p.alamat)&&<span className="text-slate-600"> · {p.wilayah||p.dusun||p.alamat}</span>}
              {(p.tanggal_bayar||p.tanggal||p.paid_at)&&<span className="block text-xs text-slate-600">{p.tanggal_bayar||p.tanggal||p.paid_at}</span>}</span>
            {(p.nominal??p.jumlah??p.amount)!=null&&<b className="text-emerald-800 money">{rp(p.nominal??p.jumlah??p.amount)}</b>}
          </li>)}
        </ul></section>}
      {unpaid.length>0&&<section className="card p-5">
        <h2 className="font-extrabold flex items-center gap-2"><AlertCircle size={18} className="text-amber-800"/>Belum Bayar per Wilayah</h2>
        <ul className="mt-3 divide-y divide-slate-200 text-sm">
          {unpaid.map((w,i)=><li key={w.id??i} className="py-2.5 flex flex-wrap gap-x-3 gap-y-1 items-baseline justify-between">
            <span><b>{w.wilayah||w.nama||w.dusun||'Wilayah'}</b>
              {(w.jumlah_objek??w.jumlah??w.count)!=null&&<span className="text-slate-600"> · {w.jumlah_objek??w.jumlah??w.count} objek belum lunas</span>}</span>
            {(w.total_tagihan??w.nominal??w.total)!=null&&<b className="text-amber-900 money">{rp(w.total_tagihan??w.nominal??w.total)}</b>}
          </li>)}
        </ul></section>}
      {message&&<div className="rounded-lg border border-amber-300 bg-amber-50 text-amber-950 p-4 text-center font-semibold">{message}</div>}
      {results?.map(item=><article key={item.id} className="card overflow-hidden">
        <div className="p-5 bg-[#e7f3ec] border-b border-slate-200 flex justify-between gap-4">
          <div><p className="text-sm font-semibold text-slate-600">{item.nop}</p>
          <h2 className="text-xl font-extrabold">{item.nama_wp}</h2></div>{statusBadge(item.status)}</div>
        <div className="p-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
          <div><div className="text-xs font-bold text-slate-600 flex gap-1"><MapPin size={14}/>Alamat Objek</div><b>{item.alamat}</b></div>
          <div><div className="text-xs font-bold text-slate-600 flex gap-1"><Ruler size={14}/>Luas Objek</div><b>T: {item.luas_tanah} m² · B: {item.luas_bangunan} m²</b></div>
          {item.tagihan!==null&&<div><div className="text-xs font-bold text-slate-600 flex gap-1"><Wallet size={14}/>Sisa Tagihan</div><b className="text-amber-900 text-lg money">{rp(item.tagihan)}</b></div>}
          <div><div className="text-xs font-bold text-slate-600 flex gap-1"><User size={14}/>Petugas Penarik</div><b>{item.petugas?.nama||'Belum Ada Petugas'}</b></div>
          <div><div className="text-xs uppercase font-bold text-slate-600">Jatuh Tempo</div><b>{village?.jatuh_tempo} {village?.tahun_pajak}</b></div>
          {item.tanggal_bayar&&<div><div className="text-xs uppercase font-bold text-slate-600">Terbayar</div><b>{item.tanggal_bayar}</b></div>}
        </div>
        <div className="p-4 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:flex-wrap gap-2">
          {village?.show_receipt_public&&item.status==='LUNAS'&&<button className="btn btn-green flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'kwitansi'})}}><Printer size={18}/>Cetak Bukti Lunas</button>}
          {village?.show_receipt_public&&<button className="btn flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'esppt'})}}><FileDown size={18}/>Unduh E-SPPT {item.tahun}</button>}
          <button className="btn flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'mutasi'})}}><ArrowLeftRight size={18}/>Mutasi/Pecah</button>
          <button className="btn flex-1" onClick={()=>{setPinFor(item);pinForm.setData({id:item.id,pin:'',tujuan:'spop'})}}><FileText size={18}/>SPOP/LSPOP</button></div>
      </article>)}
      <section className="space-y-4">
        <div className="flex items-center gap-4"><div className="h-px flex-1 bg-slate-300"/>
        <h2 className="text-lg font-extrabold">Layanan mandiri</h2>
        <div className="h-px flex-1 bg-slate-300"/></div>
        <div className="card divide-y divide-slate-200 overflow-hidden">
          <Link href="/pengajuan" title="Pengajuan SPPT PBB Baru" className="flex items-center gap-4 p-4 hover:bg-[#f2f8f4] transition-colors">
            <FilePlus2 className="text-emerald-800 shrink-0" size={24}/>
            <div><p className="font-bold">Pengajuan Baru</p>
            <p className="text-sm text-slate-600">Daftarkan Objek Pajak Baru</p></div></Link>
          <Link href="/spop" title="Isi Formulir SPOP / LSPOP" className="flex items-center gap-4 p-4 hover:bg-[#f2f8f4] transition-colors">
            <FileText className="text-emerald-800 shrink-0" size={24}/>
            <div><p className="font-bold">SPOP / LSPOP</p>
            <p className="text-sm text-slate-600">Form SPOP / LSPOP Mandiri</p></div></Link>
          <Link href="/pengajuan?type=PECAH" title="Pengajuan Pecah SPPT" className="flex items-center gap-4 p-4 hover:bg-[#f2f8f4] transition-colors">
            <Split className="text-emerald-800 shrink-0" size={24}/>
            <div><p className="font-bold">Pecah SPPT</p>
            <p className="text-sm text-slate-600">Pengajuan Pemecahan Objek Pajak</p></div></Link>
          <Link href="/pengajuan/status" title="Cek Status Pengajuan" className="flex items-center gap-4 p-4 hover:bg-[#f2f8f4] transition-colors">
            <SearchCheck className="text-emerald-800 shrink-0" size={24}/>
            <div><p className="font-bold">Cek Status Pengajuan</p>
            <p className="text-sm text-slate-600">Lihat Proses Pengajuan dengan Kode</p></div></Link>
        </div>
      </section>
      {publicMapEnabled&&<PublicMap/>}
    </main>
    {pinFor&&<div role="dialog" aria-modal="true" aria-label="Verifikasi PIN NOP" className="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50" onClick={e=>e.target===e.currentTarget&&setPinFor(null)}>
      <form onSubmit={e=>{e.preventDefault();pinForm.post('/cek/pin')}} className="bg-white text-slate-900 rounded-xl p-6 w-full max-w-sm space-y-4">
        <h2 className="text-xl font-extrabold">Verifikasi PIN NOP</h2>
        <p className="text-sm font-bold text-emerald-700">{{esppt:'Untuk unduh E-SPPT',mutasi:'Untuk pengajuan Mutasi/Pecah SPPT',spop:'Untuk pengajuan SPOP/LSPOP'}[pinForm.data.tujuan]||'Untuk cetak kwitansi'}</p>
        <p className="text-sm text-slate-600">Masukkan 4 digit nomor urut NOP (sebelum digit paling akhir) dari SPPT fisik.{pinForm.data.tujuan==='mutasi'||pinForm.data.tujuan==='spop'?' Sesudah PIN benar, data objek ini terisi otomatis di formulir pengajuan.':''}</p>
        <input aria-label="PIN 4 digit nomor urut NOP" className="input text-center text-2xl tracking-[.5em]" inputMode="numeric" maxLength={4} value={pinForm.data.pin} onChange={e=>pinForm.setData('pin',e.target.value.replace(/\D/g,''))} autoFocus/>
        {errors.pin&&<p className="text-rose-600 text-sm font-semibold">{errors.pin}</p>}
        <div className="flex gap-2"><button type="button" className="btn btn-light flex-1" onClick={()=>setPinFor(null)}>Batal</button>
        <button className="btn btn-green flex-1" disabled={pinForm.processing}>Verifikasi</button></div>
      </form></div>}
  </div>
}
