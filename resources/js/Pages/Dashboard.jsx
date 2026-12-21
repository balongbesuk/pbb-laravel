import Layout,{rp,statusBadge} from '../Layout'
import { Head, Link } from '@inertiajs/react'
export default function Dashboard({stats,perDusun,ledger,tahun}){
 const cards=[['Total WP',stats.total,'text-slate-900'],['Lunas',stats.lunas,'text-emerald-600'],['Belum Lunas',stats.belum,'text-amber-600'],['Realisasi',stats.persen+'%','text-blue-700'],['Target',rp(stats.target),'text-slate-900'],['Terbayar',rp(stats.terbayar),'text-emerald-600'],['Sisa Tagihan',rp(stats.sisa),'text-rose-600']]
 return <Layout title={`Dashboard PBB ${tahun}`}><Head title="Dashboard"/>
  <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">{cards.map(([l,v,c])=>
   <div key={l} className="card p-5"><div className="text-[11px] font-black uppercase tracking-wider text-slate-500">{l}</div>
   <div className={`text-2xl font-black mt-1 ${c}`}>{v}</div></div>)}</div>
  <div className="grid lg:grid-cols-2 gap-6">
   <section className="card p-5"><h2 className="font-black text-lg mb-4">Realisasi per Dusun</h2>
    {perDusun.map(d=>{const p=d.total?Math.round(d.lunas/d.total*100):0;return <div key={d.dusun} className="mb-4">
     <div className="flex justify-between text-sm font-bold"><span>{d.dusun}</span><span>{d.lunas}/{d.total} · {p}%</span></div>
     <div className="h-3 bg-slate-200 rounded-full overflow-hidden mt-1"><div className="h-full bg-emerald-500" style={{width:p+'%'}}/></div>
     <div className="text-xs text-slate-500 mt-1">Sisa {rp(d.sisa)}</div></div>})}
    {!perDusun.length&&<p className="text-slate-500">Belum ada data.</p>}</section>
   <section className="card p-5"><div className="flex justify-between mb-4"><h2 className="font-black text-lg">Pembayaran Terakhir</h2><Link className="text-emerald-700 font-bold" href="/data-pajak">Data Pajak →</Link></div>
    <div className="space-y-3">{ledger.map(l=><div key={l.id} className="flex justify-between gap-3 border-b border-slate-100 pb-3">
     <div><b>{l.nama_wp}</b><div className="text-xs text-slate-500">{l.nop} · {l.actor?.name||'Sistem'} · {l.source}</div></div>
     <div className="text-right">{statusBadge(l.to_status)}<div className="font-black mt-1">{rp(l.amount_after)}</div></div></div>)}
    {!ledger.length&&<p className="text-slate-500">Belum ada catatan pembayaran.</p>}</div></section>
  </div></Layout>
}
