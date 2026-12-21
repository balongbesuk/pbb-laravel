import Layout,{rp,statusBadge} from '../Layout'
import { Head, Link } from '@inertiajs/react'
import { Users, CheckCircle2, Clock, TrendingUp, Target, Wallet, AlertCircle } from 'lucide-react'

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
 return <section className="card p-5"><h2 className="font-black text-lg mb-4">{title}</h2>
  {rows.map((d,i)=>{const p=d.total?Math.round(d.lunas/d.total*100):0
   const label=d[labelKey]??d.label??d.name??'-'
   return <div key={String(label)+i} className="mb-4">
    <div className="flex justify-between text-sm font-bold"><span>{prefix}{label}</span><span>{d.lunas}/{d.total} · {p}%</span></div>
    <div className="h-3 bg-slate-200 rounded-full overflow-hidden mt-1" role="progressbar" aria-valuenow={p} aria-valuemin="0" aria-valuemax="100" aria-label={`${title} ${prefix}${label}`}>
     <div className="h-full bg-gradient-to-r from-emerald-600 to-emerald-400" style={{width:p+'%'}}/></div>
    <div className="text-xs text-slate-500 mt-1">Sisa {rp(d.sisa)}</div></div>})}
 </section>
}

export default function Dashboard({stats,perDusun,ledger,tahun,trend,trend12,perBulan,perRt,perRT,perRw,perRW}){
 const ledgerRows=Array.isArray(ledger)?ledger:(ledger?.data||[])
 const trendRows=(trend12||trend||perBulan||[]).slice(-12)
 const trendMax=Math.max(0,...trendRows.map(trendValue))
 const rtRows=perRt||perRT, rwRows=perRw||perRW
 const cards=[['Total WP',stats.total,'text-slate-900',Users,'bg-slate-100 text-slate-700'],['Lunas',stats.lunas,'text-emerald-600',CheckCircle2,'bg-emerald-100 text-emerald-700'],['Belum Lunas',stats.belum,'text-amber-600',Clock,'bg-amber-100 text-amber-700'],['Realisasi',stats.persen+'%','text-blue-700',TrendingUp,'bg-blue-100 text-blue-700'],['Target',rp(stats.target),'text-slate-900',Target,'bg-slate-100 text-slate-700'],['Terbayar',rp(stats.terbayar),'text-emerald-600',Wallet,'bg-emerald-100 text-emerald-700'],['Sisa Tagihan',rp(stats.sisa),'text-rose-600',AlertCircle,'bg-rose-100 text-rose-700']]
 return <Layout title={`Dashboard PBB ${tahun}`}><Head title="Dashboard"/>
  <div className="card stat-card p-5 mb-6 bg-gradient-to-r from-[#0A192F] to-[#12325e] !border-0 text-white">
   <div className="flex flex-wrap items-end justify-between gap-3">
    <div><div className="text-xs font-black uppercase tracking-widest text-emerald-300">Realisasi {tahun}</div>
    <div className="text-4xl font-black mt-1">{stats.persen}%</div>
    <div className="text-sm text-blue-200/80 mt-1">{rp(stats.terbayar)} dari target {rp(stats.target)}</div></div>
    <Link href="/data-pajak" className="btn btn-green">Buka Data Pajak →</Link></div>
   <div className="h-3 bg-white/15 rounded-full overflow-hidden mt-4" role="progressbar" aria-valuenow={stats.persen} aria-valuemin="0" aria-valuemax="100">
    <div className="h-full bg-emerald-400 rounded-full transition-all" style={{width:Math.min(100,stats.persen)+'%'}}/></div></div>
  <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">{cards.map(([l,v,c,Icon,chip])=>
   <div key={l} className="card stat-card p-5"><div className="flex items-center justify-between gap-2">
    <div className="text-xs font-black uppercase tracking-wider text-slate-500">{l}</div>
    <span className={`rounded-lg p-1.5 ${chip}`}><Icon size={16}/></span></div>
   <div className={`text-xl sm:text-2xl font-black mt-1 break-words ${c}`}>{v}</div></div>)}</div>
  {trendRows.length>0&&<section className="card p-5 mb-6" aria-label="Trend pembayaran 12 bulan">
   <div className="flex flex-wrap justify-between gap-2 mb-4"><h2 className="font-black text-lg">Trend Pembayaran 12 Bulan</h2>
    <span className="text-sm font-bold text-emerald-700">Total {rp(trendRows.reduce((s,t)=>s+trendValue(t),0))}</span></div>
   <div className="flex items-end gap-1.5 sm:gap-3 h-44">
    {trendRows.map((t,i)=>{const v=trendValue(t),h=trendMax?Math.max(2,Math.round(v/trendMax*100)):2,n=trendCount(t)
     return <div key={trendLabel(t)+i} className="flex-1 min-w-0 flex flex-col items-center justify-end h-full gap-1"
      title={`${trendLabel(t)}: ${rp(v)}${n!==null?` · ${n} pembayaran`:''}`}>
      <div className="text-[10px] sm:text-xs font-bold text-slate-600 whitespace-nowrap">{v?rp(v).replace('Rp',''):''}</div>
      <div className="w-full max-w-12 rounded-t-lg bg-gradient-to-t from-emerald-700 to-emerald-400" style={{height:h+'%'}}/>
      <div className="text-[10px] sm:text-xs font-semibold text-slate-500 whitespace-nowrap">{trendLabel(t)}</div></div>})}
   </div>
   <p className="text-xs text-slate-500 mt-2">Nominal terbayar per bulan{trendRows.some(t=>trendCount(t)!==null)?' — arahkan kursor/sentuh batang untuk jumlah pembayaran':''}.</p>
  </section>}
  <div className="grid lg:grid-cols-2 gap-6">
   <section className="card p-5"><h2 className="font-black text-lg mb-4">Realisasi per Dusun</h2>
    {perDusun.map(d=>{const p=d.total?Math.round(d.lunas/d.total*100):0;return <div key={d.dusun} className="mb-4">
     <div className="flex justify-between text-sm font-bold"><span>{d.dusun}</span><span>{d.lunas}/{d.total} · {p}%</span></div>
     <div className="h-3 bg-slate-200 rounded-full overflow-hidden mt-1"><div className="h-full bg-gradient-to-r from-emerald-600 to-emerald-400" style={{width:p+'%'}}/></div>
     <div className="text-xs text-slate-500 mt-1">Sisa {rp(d.sisa)}</div></div>})}
    {!perDusun.length&&<p className="text-slate-500">Belum ada data.</p>}</section>
   <section className="card p-5"><div className="flex justify-between mb-4"><h2 className="font-black text-lg">Pembayaran Terakhir</h2>
    <span className="flex gap-3"><Link className="text-emerald-700 font-bold" href="/riwayat">Riwayat →</Link>
    <Link className="text-emerald-700 font-bold" href="/data-pajak">Data Pajak →</Link></span></div>
    <div className="space-y-3">{ledgerRows.map(l=><div key={l.id} className="flex justify-between gap-3 border-b border-slate-100 pb-3">
     <div className="min-w-0"><b className="break-words">{l.nama_wp}</b><div className="text-xs text-slate-500 break-all">{l.nop} · {l.actor?.name||'Sistem'} · {l.source}</div></div>
     <div className="text-right shrink-0">{statusBadge(l.to_status)}<div className="font-black mt-1">{rp(l.amount_after)}</div></div></div>)}
    {!ledgerRows.length&&<p className="text-slate-500">Belum ada catatan pembayaran.</p>}</div></section>
   <WilayahSection title="Realisasi per RT" rows={rtRows} labelKey="rt" prefix="RT "/>
   <WilayahSection title="Realisasi per RW" rows={rwRows} labelKey="rw" prefix="RW "/>
  </div></Layout>
}
