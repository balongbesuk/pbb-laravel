import Layout, { rp } from '../Layout'
import { Head, Link } from '@inertiajs/react'
import { useMemo, useState } from 'react'

// Laporan GIS: statistik bidang/pembayaran per dusun, RT, RW, dan blok.
// Kontrak props yang diharapkan dari backend (semua opsional, alias diterima):
//   perDusun / perRt / perRw / perBlok : array baris, atau stats: { perDusun, ... }
//   / stats: { dusun, rt, rw, blok }.
//   Baris: { dusun|rt|rw|blok|label|name, total, lunas, belum, target,
//            terbayar, sisa, terpetakan|mapped|bidang (opsional) }
//   tahun, filters: { tahun, dusun } opsional.
//   exportUrls / exports: { excel, pdf, gpx, geojson, csv }; bila tidak
//   dikirim dipakai route bawaan di bawah (dengan ?tahun= bila ada).
const DIMS = [
  ['dusun', 'Dusun', ['perDusun', 'dusun']],
  ['rt', 'RT', ['perRt', 'perRT', 'rt']],
  ['rw', 'RW', ['perRw', 'perRW', 'rw']],
  ['blok', 'Blok', ['perBlok', 'blok']],
]
const pick = (props, keys) => {
  for (const src of [props, props.stats || {}])
    for (const k of keys) if (Array.isArray(src[k])) return src[k]
  return []
}
const labelOf = (row, dim) => {
  const v = row[dim] ?? row.label ?? row.name ?? row.nama ?? '-'
  return dim === 'rt' ? `RT ${v}` : dim === 'rw' ? `RW ${v}` : dim === 'blok' ? `Blok ${v}` : String(v)
}
const num = v => Number(v || 0)

export default function GisReport(props) {
  const { tahun, filters = {} } = props
  const data = useMemo(() => Object.fromEntries(DIMS.map(([dim, , keys]) => [dim, pick(props, keys)])), [props])
  const available = DIMS.filter(([dim]) => data[dim].length)
  const [dim, setDim] = useState(available[0]?.[0] || 'dusun')
  const rows = data[dim] || []
  const hasMapped = rows.some(r => r.terpetakan !== undefined || r.mapped !== undefined || r.bidang !== undefined)
  const totals = rows.reduce((t, r) => ({
    total: t.total + num(r.total), lunas: t.lunas + num(r.lunas),
    belum: t.belum + num(r.belum ?? (num(r.total) - num(r.lunas))),
    target: t.target + num(r.target), terbayar: t.terbayar + num(r.terbayar),
    sisa: t.sisa + num(r.sisa), terpetakan: t.terpetakan + num(r.terpetakan ?? r.mapped ?? r.bidang),
  }), { total: 0, lunas: 0, belum: 0, target: 0, terbayar: 0, sisa: 0, terpetakan: 0 })
  const persen = totals.total ? Math.round(totals.lunas / totals.total * 1000) / 10 : 0

  const qs = new URLSearchParams(Object.entries({ tahun: filters.tahun || tahun, dusun: filters.dusun })
    .filter(([, v]) => v)).toString()
  const given = props.exportUrls || props.exports || {}
  const exports_ = [
    ['Unduh Excel', given.excel || `/laporan-gis/excel${qs ? '?' + qs : ''}`],
    ['Unduh PDF', given.pdf || `/laporan-gis/pdf${qs ? '?' + qs : ''}`],
    ['Export GPX', given.gpx || '/peta/export-gpx'],
    ['Export GeoJSON', given.geojson || '/peta/export-geojson'],
    ...(given.csv ? [['Unduh CSV', given.csv]] : []),
  ]

  return <Layout title={`Laporan GIS${tahun ? ' ' + tahun : ''}`}><Head title="Laporan GIS" />
    <div className="card p-5 mb-5 flex flex-wrap items-center gap-3">
      <div className="mr-auto w-full sm:w-auto sm:min-w-48">
        <div className="text-xs font-bold uppercase tracking-wide text-slate-600">Realisasi bidang terpetakan</div>
        <div className="text-3xl font-extrabold mt-1">{persen}% <span className="text-base text-slate-600 font-bold">
          ({totals.lunas}/{totals.total} WP lunas)</span></div>
        <div className="text-sm text-slate-600 mt-1">Terbayar {rp(totals.terbayar)} dari target {rp(totals.target)} · sisa {rp(totals.sisa)}</div>
      </div>
      <Link href="/peta" className="btn btn-light flex-1 sm:flex-none">Buka Peta GIS</Link>
      {exports_.map(([label, href]) => <a key={label} className="btn btn-green flex-1 sm:flex-none" href={href}>{label}</a>)}
    </div>

    <div className="flex flex-wrap gap-2 mb-4" role="tablist" aria-label="Kelompok laporan GIS">
      {DIMS.map(([k, label]) => <button key={k} role="tab" aria-selected={dim === k} onClick={() => setDim(k)}
        className={`min-h-11 px-4 py-1.5 rounded-full text-sm font-bold border transition ${dim === k
          ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-white text-slate-600 border-slate-400'}`}>
        Per {label}{data[k].length ? ` (${data[k].length})` : ''}</button>)}
    </div>

    <div className="card overflow-x-auto"><table className="table w-full"><thead><tr>
      <th>{DIMS.find(([k]) => k === dim)[1]}</th><th>Total WP</th>{hasMapped && <th>Terpetakan</th>}
      <th>Lunas</th><th>Belum</th><th>Realisasi</th><th>Target</th><th>Terbayar</th><th>Sisa</th>
    </tr></thead><tbody>
      {rows.map((r, i) => {
        const total = num(r.total), lunas = num(r.lunas)
        const p = total ? Math.round(lunas / total * 100) : 0
        return <tr key={labelOf(r, dim) + i} className="hover:bg-slate-50">
          <td className="font-bold whitespace-nowrap">{labelOf(r, dim)}</td>
          <td>{total}</td>
          {hasMapped && <td>{num(r.terpetakan ?? r.mapped ?? r.bidang)}</td>}
          <td className="text-emerald-700 font-bold">{lunas}</td>
          <td className="text-amber-700 font-bold">{num(r.belum ?? (total - lunas))}</td>
          <td className="min-w-36"><div className="flex items-center gap-2">
            <div className="h-2.5 flex-1 bg-slate-200 rounded-full overflow-hidden" role="progressbar"
              aria-valuenow={p} aria-valuemin="0" aria-valuemax="100" aria-label={`Realisasi ${labelOf(r, dim)}`}>
              <div className="h-full bg-emerald-700" style={{ width: p + '%' }} /></div>
            <span className="text-sm font-bold w-11 text-right">{p}%</span></div></td>
          <td className="whitespace-nowrap">{rp(r.target)}</td>
          <td className="whitespace-nowrap">{rp(r.terbayar)}</td>
          <td className="whitespace-nowrap font-bold text-rose-700">{rp(r.sisa)}</td>
        </tr>
      })}
      {!rows.length && <tr><td colSpan={hasMapped ? 9 : 8} className="text-center py-10 text-slate-500">
        Belum ada statistik per {DIMS.find(([k]) => k === dim)[1]}.</td></tr>}
    </tbody>
    {!!rows.length && <tfoot><tr className="font-extrabold bg-slate-50">
      <td>Total</td><td>{totals.total}</td>{hasMapped && <td>{totals.terpetakan}</td>}
      <td>{totals.lunas}</td><td>{totals.belum}</td><td>{persen}%</td>
      <td className="whitespace-nowrap">{rp(totals.target)}</td>
      <td className="whitespace-nowrap">{rp(totals.terbayar)}</td>
      <td className="whitespace-nowrap text-rose-700">{rp(totals.sisa)}</td></tr></tfoot>}
    </table></div>
    <p className="text-sm text-slate-500 mt-3">Export GPX/GeoJSON berisi poligon bidang untuk dibuka di aplikasi peta/GPS.
      Data per RT/RW/blok mengikuti isian wilayah pada data pajak dan poligon.</p>
  </Layout>
}
