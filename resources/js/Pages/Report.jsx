import Layout, { rp } from '../Layout'
import { Head, router } from '@inertiajs/react'
import { useState } from 'react'
export default function Report({ summary, perDusun, tahun, filters, dusunList }) {
  const [f, setF] = useState({ tahun, status: filters.status || '', dusun: filters.dusun || '' })
  const qs = new URLSearchParams(Object.entries(f).filter(([, v]) => v !== '')).toString()
  const apply = e => { e.preventDefault(); router.get('/laporan', f, { preserveState: true }) }
  const cards = [['Total WP', summary.total], ['Lunas', summary.lunas], ['Belum Lunas', summary.belum],
    ['Target', rp(summary.target)], ['Terbayar', rp(summary.terbayar)], ['Sisa', rp(summary.sisa)]]
  return <Layout title="Laporan PBB"><Head title="Laporan" />
    <form onSubmit={apply} className="card p-5 mb-5 flex gap-3 flex-wrap items-end">
      <label className="text-sm font-semibold w-full sm:w-auto">Tahun<input type="number" className="input mt-1 sm:!w-28" value={f.tahun} onChange={e => setF({ ...f, tahun: e.target.value })} /></label>
      <label className="text-sm font-semibold w-full sm:w-auto">Status<select className="input mt-1 sm:!w-44" value={f.status} onChange={e => setF({ ...f, status: e.target.value })}>
        <option value="">Semua</option><option value="LUNAS">Lunas</option><option value="BELUM_LUNAS">Belum Lunas</option>
        <option value="TIDAK_TERBIT">Tidak Terbit</option><option value="SUSPEND">Sengketa</option></select></label>
      <label className="text-sm font-semibold w-full sm:w-auto">Dusun<select className="input mt-1 sm:!w-44" value={f.dusun} onChange={e => setF({ ...f, dusun: e.target.value })}>
        <option value="">Semua</option>{dusunList.map(d => <option key={d} value={d}>{d}</option>)}</select></label>
      <button className="btn flex-1 sm:flex-none">Terapkan</button>
      <a className="btn btn-green flex-1 sm:flex-none" href={`/laporan/excel?${qs}`}>Unduh Excel</a>
      <a className="btn flex-1 sm:flex-none" href={`/laporan/pdf?${qs}`}>Unduh PDF</a>
    </form>
    <div className="grid grid-cols-2 lg:grid-cols-6 gap-3 mb-5">
      {cards.map(([k, v]) => <div key={k} className="card p-4"><div className="text-xs uppercase tracking-wide text-slate-500 font-bold">{k}</div>
        <div className="text-lg sm:text-xl font-extrabold mt-1 break-words">{v}</div></div>)}
    </div>
    <div className="card overflow-x-auto"><table className="table w-full"><thead><tr>
      <th>Dusun</th><th>Total</th><th>Lunas</th><th>Belum</th><th>Target</th><th>Terbayar</th><th>Sisa</th></tr></thead>
      <tbody>{perDusun.map(d => <tr key={d.dusun}><td className="font-bold">{d.dusun}</td><td>{d.total}</td><td>{d.lunas}</td>
        <td>{d.belum}</td><td>{rp(d.target)}</td><td>{rp(d.terbayar)}</td><td>{rp(d.sisa)}</td></tr>)}
        {!perDusun.length && <tr><td colSpan="7" className="text-slate-500">Tidak ada data pada filter ini.</td></tr>}</tbody></table></div>
  </Layout>
}
