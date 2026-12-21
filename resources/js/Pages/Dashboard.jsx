import Layout,{rp,statusBadge} from '../Layout'
import { Head, Link } from '@inertiajs/react'
import { Users, CheckCircle2, Clock, TrendingUp, Target, Wallet, AlertCircle } from 'lucide-react'
export default function Dashboard({stats,perDusun,ledger,tahun}){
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
  <div className="grid lg:grid-cols-2 gap-6">
   <section className="card p-5"><h2 className="font-black text-lg mb-4">Realisasi per Dusun</h2>
    {perDusun.map(d=>{const p=d.total?Math.round(d.lunas/d.total*100):0;return <div key={d.dusun} className="mb-4">
     <div className="flex justify-between text-sm font-bold"><span>{d.dusun}</span><span>{d.lunas}/{d.total} · {p}%</span></div>
     <div className="h-3 bg-slate-200 rounded-full overflow-hidden mt-1"><div className="h-full bg-gradient-to-r from-emerald-600 to-emerald-400" style={{width:p+'%'}}/></div>
     <div className="text-xs text-slate-500 mt-1">Sisa {rp(d.sisa)}</div></div>})}
    {!perDusun.length&&<p className="text-slate-500">Belum ada data.</p>}</section>
   <section className="card p-5"><div className="flex justify-between mb-4"><h2 className="font-black text-lg">Pembayaran Terakhir</h2><Link className="text-emerald-700 font-bold" href="/data-pajak">Data Pajak →</Link></div>
    <div className="space-y-3">{ledger.map(l=><div key={l.id} className="flex justify-between gap-3 border-b border-slate-100 pb-3">
     <div className="min-w-0"><b className="break-words">{l.nama_wp}</b><div className="text-xs text-slate-500 break-all">{l.nop} · {l.actor?.name||'Sistem'} · {l.source}</div></div>
     <div className="text-right shrink-0">{statusBadge(l.to_status)}<div className="font-black mt-1">{rp(l.amount_after)}</div></div></div>)}
    {!ledger.length&&<p className="text-slate-500">Belum ada catatan pembayaran.</p>}</div></section>
  </div></Layout>
}
