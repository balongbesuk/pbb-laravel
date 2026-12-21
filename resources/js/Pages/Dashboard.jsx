import Layout,{rp,statusBadge} from '../Layout'
import { Head, Link } from '@inertiajs/react'

// Dashboard asimetris: kolom utama realisasi + tren + wilayah, rail kanan
// untuk tindakan (sisa tagihan, belum lunas, pembayaran terakhir).
const MONTHS=['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des']
const trendLabel=t=>{
 const v=t.bulan??t.label??t.month??t.periode??''
 const m=String(v).match(/^(\d{4})-(\d{1,2})/)
 return m?`${MONTHS[Number(m[2])-1]||m[2]} ${m[1].slice(2)}`:String(v)
}
const trendValue=t=>Number(t.terbayar??t.nominal??t.amount??t.jumlah_bayar??0)
const trendCount=t=>t.jumlah??t.transaksi??t.total??null

function RegionRows({rows,labelKey,prefix}){
 if(!rows?.length) return <p className="text-slate-600 text-sm">Belum ada data wilayah.</p>
 return <div>{rows.map((d,i)=>{const p=d.total?Math.round(d.lunas/d.total*100):0
  const label=d[labelKey]??d.label??d.name??'-'
  return <div key={String(label)+i} className="region-row">
   <div><b>{prefix}{label}</b><div className="text-xs text-slate-600">Sisa {rp(d.sisa)}</div></div>
   <div className="progress" role="progressbar" aria-valuenow={p} aria-valuemin="0" aria-valuemax="100" aria-label={`${prefix}${label} ${p}% lunas`}>
    <div style={{width:p+'%'}}/></div>
   <div className="text-sm font-bold whitespace-nowrap">{d.lunas}/{d.total} · {p}%</div>
  </div>})}</div>
}

export default function Dashboard({stats,perDusun,ledger,tahun,trend,trend12,perBulan,perRt,perRT,perRw,perRW}){
 const ledgerRows=Array.isArray(ledger)?ledger:(ledger?.data||[])
 const trendRows=(trend12||trend||perBulan||[]).slice(-12)
 const trendMax=Math.max(0,...trendRows.map(trendValue))
 const rtRows=perRt||perRT, rwRows=perRw||perRW
 const strip=[['Total objek',stats.total],['Lunas',stats.lunas],['Belum lunas',stats.belum],['Target',rp(stats.target)]]
 return <Layout title={`Dashboard PBB ${tahun}`} subtitle="Realisasi penerimaan, wilayah yang tertinggal, dan pembayaran terakhir dalam satu layar.">
  <Head title="Dashboard"/>
  <div className="dash-grid">
   <div className="space-y-5 min-w-0">
    <section className="panel" aria-label={`Realisasi ${tahun}`}>
     <div className="panel-body !pb-0">
      <div className="flex flex-wrap items-end justify-between gap-x-8 gap-y-3">
       <div>
        <div className="text-sm font-bold text-slate-600">Realisasi {tahun}</div>
        <div className="flex flex-wrap items-baseline gap-3 mt-1">
         <span className="text-6xl font-extrabold tracking-tight leading-none">{stats.persen}%</span>
         <span className="text-slate-700"><b className="money">{rp(stats.terbayar)}</b> terkumpul dari target <span className="money">{rp(stats.target)}</span></span>
        </div>
       </div>
      </div>
      <div className="progress !h-3 mt-5" role="progressbar" aria-valuenow={stats.persen} aria-valuemin="0" aria-valuemax="100" aria-label={`Realisasi ${stats.persen}%`}>
       <div style={{width:Math.min(100,stats.persen)+'%'}}/></div>
     </div>
     <dl className="stat-strip mt-5 px-4">
      {strip.map(([l,v])=><div key={l}><dt>{l}</dt><dd className="money">{v}</dd></div>)}
     </dl>
    </section>

    {trendRows.length>0&&<section className="panel" aria-label="Pembayaran per bulan">
     <div className="panel-head"><h2>Pembayaran per bulan</h2>
      <span className="ml-auto text-sm font-bold text-emerald-800">Total {rp(trendRows.reduce((s,t)=>s+trendValue(t),0))}</span></div>
     <div className="panel-body">
      <div className="flex items-end gap-1.5 sm:gap-3 h-44">
       {trendRows.map((t,i)=>{const v=trendValue(t),h=trendMax?Math.max(2,Math.round(v/trendMax*100)):2,n=trendCount(t)
        return <div key={trendLabel(t)+i} className="flex-1 min-w-0 flex flex-col items-center justify-end h-full gap-1"
         title={`${trendLabel(t)}: ${rp(v)}${n!==null?` · ${n} pembayaran`:''}`}>
         <div className="w-full max-w-10 rounded-t bg-[#166534]" style={{height:h+'%'}}/>
         <div className="text-xs font-semibold text-slate-600 text-center leading-tight">{trendLabel(t)}</div></div>})}
      </div>
      <p className="text-xs text-slate-600 mt-2">Arahkan kursor atau sentuh batang untuk nominal{trendRows.some(t=>trendCount(t)!==null)?' dan jumlah pembayaran':''}.</p>
     </div>
    </section>}

    <section className="panel" aria-label="Realisasi per dusun">
     <div className="panel-head"><h2>Realisasi per dusun</h2>
      <Link className="action-link ml-auto font-semibold text-emerald-800" href="/laporan-gis">Laporan GIS</Link></div>
     <div className="panel-body !py-2">
      <RegionRows rows={perDusun} labelKey="dusun" prefix=""/>
     </div>
    </section>

    {(rtRows?.length>0||rwRows?.length>0)&&<div className="grid md:grid-cols-2 gap-5">
     {rwRows?.length>0&&<section className="panel"><div className="panel-head"><h2>Per RW</h2></div>
      <div className="panel-body !py-2"><RegionRows rows={rwRows} labelKey="rw" prefix="RW "/></div></section>}
     {rtRows?.length>0&&<section className="panel"><div className="panel-head"><h2>Per RT</h2></div>
      <div className="panel-body !py-2"><RegionRows rows={rtRows} labelKey="rt" prefix="RT "/></div></section>}
    </div>}
   </div>

   <aside className="space-y-5 min-w-0">
    <section className="action-rail" aria-label="Perlu ditindaklanjuti">
     <div className="rail-label">Perlu ditindaklanjuti</div>
     <div className="mt-3 text-sm text-emerald-100">Sisa tagihan {tahun}</div>
     <div className="text-3xl font-extrabold money leading-tight">{rp(stats.sisa)}</div>
     <p className="mt-2 text-sm text-emerald-100">{stats.belum} objek belum lunas dari {stats.total} objek.</p>
     <div className="mt-4 grid gap-2">
      <Link href="/data-pajak?status=BELUM_LUNAS" className="btn bg-white text-[#0f3d24] hover:bg-emerald-50 w-full">Daftar belum lunas</Link>
      <Link href="/peta" className="btn border border-white/40 text-white hover:bg-white/10 w-full">Lihat di peta GIS</Link>
     </div>
    </section>

    <section className="panel" aria-label="Pembayaran terakhir">
     <div className="panel-head"><h2>Pembayaran terakhir</h2>
      <Link className="action-link ml-auto font-semibold text-emerald-800" href="/riwayat">Riwayat</Link></div>
     <ul className="divide-y divide-slate-200">
      {ledgerRows.map(l=><li key={l.id} className="px-4 py-3 flex justify-between gap-3">
       <div className="min-w-0"><b className="break-words">{l.nama_wp}</b>
        <div className="text-xs text-slate-600 break-all">{l.nop} · {l.actor?.name||'Sistem'} · {l.source}</div></div>
       <div className="text-right shrink-0">{statusBadge(l.to_status)}
        <div className="font-extrabold mt-1 money">{rp(l.amount_after)}</div></div>
      </li>)}
      {!ledgerRows.length&&<li className="px-4 py-6 text-slate-600 text-sm">Belum ada catatan pembayaran. Pembayaran yang dicatat petugas akan tampil di sini.</li>}
     </ul>
    </section>
   </aside>
  </div>
 </Layout>
}
