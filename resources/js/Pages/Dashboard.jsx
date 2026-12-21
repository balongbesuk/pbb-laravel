import Layout,{rp,statusBadge} from '../Layout'
import { Head, Link } from '@inertiajs/react'

// Props tambahan (opsional, section hanya tampil bila dikirim backend):
//   trend / trend12 / perBulan : [{ bulan|label|month, terbayar|nominal|amount,
//                                  jumlah|transaksi|total }] maks. 12 bulan terakhir
//   perRt / perRT, perRw / perRW: [{ rt|rw|label, total, lunas, sisa }]
const MONTHS=['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des']
const trendLabel=t=>{
 const v=t.bulan??t.label??t.month??t.periode??''
 const m=String(v).match(/^(\d{4})-(\d{1,2})/)
 return m?`${MONTHS[Number(m[2])-1]||m[2]} ${m[1].slice(2)}`:String(v)
}
const trendValue=t=>Number(t.terbayar??t.nominal??t.amount??t.jumlah_bayar??0)
const trendCount=t=>t.jumlah??t.transaksi??t.total??null

function WilayahSection({title,rows,labelKey,prefix}){
 if(!rows?.length) return null
 return <section className="card p-5"><h2 className="font-extrabold text-lg mb-4">{title}</h2>
  {rows.map((d,i)=>{const p=d.total?Math.round(d.lunas/d.total*100):0
   const label=d[labelKey]??d.label??d.name??'-'
   return <div key={String(label)+i} className="mb-4">
    <div className="flex justify-between text-sm font-bold"><span>{prefix}{label}</span><span>{d.lunas}/{d.total} · {p}%</span></div>
    <div className="h-3 bg-slate-200 rounded-full overflow-hidden mt-1" role="progressbar" aria-valuenow={p} aria-valuemin="0" aria-valuemax="100" aria-label={`${title} ${prefix}${label}`}>
     <div className="h-full bg-[#166534]" style={{width:p+'%'}}/></div>
    <div className="text-xs text-slate-600 mt-1">Sisa {rp(d.sisa)}</div></div>})}
 </section>
}

export default function Dashboard({stats,perDusun,ledger,tahun,trend,trend12,perBulan,perRt,perRT,perRw,perRW}){
 const ledgerRows=Array.isArray(ledger)?ledger:(ledger?.data||[])
 const trendRows=(trend12||trend||perBulan||[]).slice(-12)
 const trendMax=Math.max(0,...trendRows.map(trendValue))
 const rtRows=perRt||perRT, rwRows=perRw||perRW
 const strip=[['Total WP',stats.total],['Lunas',stats.lunas],['Belum lunas',stats.belum],['Target',rp(stats.target)]]
 return <Layout title={`Dashboard PBB ${tahun}`}><Head title="Dashboard"/>
  <section className="card border-t-4 border-t-[#166534] p-5 sm:p-6 mb-6">
   <div className="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
    <div>
     <div className="text-sm font-bold text-slate-600">Realisasi {tahun}</div>
     <div className="flex items-baseline gap-3 mt-1">
      <span className="text-5xl font-extrabold tracking-tight">{stats.persen}%</span>
      <span className="text-slate-700"><b className="money">{rp(stats.terbayar)}</b> dari target <span className="money">{rp(stats.target)}</span></span>
     </div>
    </div>
    <div className="text-left sm:text-right">
     <div className="text-sm font-bold text-slate-600">Sisa tagihan</div>
     <div className="text-2xl font-extrabold text-amber-900 money">{rp(stats.sisa)}</div>
     <Link href="/data-pajak?status=BELUM_LUNAS" className="font-semibold text-emerald-800 underline underline-offset-2">{stats.belum} WP belum lunas</Link>
    </div>
   </div>
   <div className="h-2.5 bg-slate-200 rounded-full overflow-hidden mt-5" role="progressbar" aria-valuenow={stats.persen} aria-valuemin="0" aria-valuemax="100" aria-label={`Realisasi ${stats.persen}%`}>
    <div className="h-full bg-[#166534] rounded-full" style={{width:Math.min(100,stats.persen)+'%'}}/></div>
   <dl className="grid grid-cols-2 lg:grid-cols-4 mt-5 border-t border-slate-200">
    {strip.map(([l,v])=><div key={l} className="pt-4 pr-4">
     <dt className="text-xs font-bold uppercase tracking-wide text-slate-600">{l}</dt>
     <dd className="text-xl font-extrabold mt-0.5 money">{v}</dd></div>)}
   </dl>
  </section>
  {trendRows.length>0&&<section className="card p-5 mb-6" aria-label="Trend pembayaran 12 bulan">
   <div className="flex flex-wrap justify-between gap-2 mb-4"><h2 className="font-extrabold text-lg">Pembayaran per bulan</h2>
    <span className="text-sm font-bold text-emerald-700">Total {rp(trendRows.reduce((s,t)=>s+trendValue(t),0))}</span></div>
   <div className="flex items-end gap-1.5 sm:gap-3 h-44">
    {trendRows.map((t,i)=>{const v=trendValue(t),h=trendMax?Math.max(2,Math.round(v/trendMax*100)):2,n=trendCount(t)
     return <div key={trendLabel(t)+i} className="flex-1 min-w-0 flex flex-col items-center justify-end h-full gap-1"
      title={`${trendLabel(t)}: ${rp(v)}${n!==null?` · ${n} pembayaran`:''}`}>
      
      <div className="w-full max-w-10 rounded-t bg-[#166534]" style={{height:h+'%'}}/>
      <div className="text-xs font-semibold text-slate-600 text-center leading-tight">{trendLabel(t)}</div></div>})}
   </div>
   <p className="text-xs text-slate-600 mt-2">Arahkan kursor atau sentuh batang untuk nominal{trendRows.some(t=>trendCount(t)!==null)?' dan jumlah pembayaran':''}.</p>
  </section>}
  <div className="grid lg:grid-cols-2 gap-6">
   <section className="card p-5"><h2 className="font-extrabold text-lg mb-4">Realisasi per Dusun</h2>
    {perDusun.map(d=>{const p=d.total?Math.round(d.lunas/d.total*100):0;return <div key={d.dusun} className="mb-4">
     <div className="flex justify-between text-sm font-bold"><span>{d.dusun}</span><span>{d.lunas}/{d.total} · {p}%</span></div>
     <div className="h-3 bg-slate-200 rounded-full overflow-hidden mt-1"><div className="h-full bg-[#166534]" style={{width:p+'%'}}/></div>
     <div className="text-xs text-slate-600 mt-1">Sisa {rp(d.sisa)}</div></div>})}
    {!perDusun.length&&<p className="text-slate-600">Belum ada data.</p>}</section>
   <section className="card p-5"><div className="flex justify-between mb-4"><h2 className="font-extrabold text-lg">Pembayaran Terakhir</h2>
    <span className="flex gap-3"><Link className="text-emerald-800 font-semibold" href="/riwayat">Riwayat</Link>
    <Link className="text-emerald-800 font-semibold" href="/data-pajak">Data Pajak</Link></span></div>
    <div className="space-y-3">{ledgerRows.map(l=><div key={l.id} className="flex justify-between gap-3 border-b border-slate-100 pb-3">
     <div className="min-w-0"><b className="break-words">{l.nama_wp}</b><div className="text-xs text-slate-500 break-all">{l.nop} · {l.actor?.name||'Sistem'} · {l.source}</div></div>
     <div className="text-right shrink-0">{statusBadge(l.to_status)}<div className="font-extrabold mt-1">{rp(l.amount_after)}</div></div></div>)}
    {!ledgerRows.length&&<p className="text-slate-500">Belum ada catatan pembayaran.</p>}</div></section>
   <WilayahSection title="Realisasi per RT" rows={rtRows} labelKey="rt" prefix="RT "/>
   <WilayahSection title="Realisasi per RW" rows={rwRows} labelKey="rw" prefix="RW "/>
  </div></Layout>
}
