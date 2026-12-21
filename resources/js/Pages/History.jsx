import Layout, { rp, statusBadge } from '../Layout'
import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'

// Riwayat pembayaran (payment ledger).
// Kontrak props yang diharapkan dari backend:
//   ledger  : paginator Laravel { data: [...], links: [...], total, from, to,
//             current_page, last_page }; array polos juga diterima.
//             Baris: id, nama_wp, nop, tahun, from_status, to_status,
//             amount_before, amount_after, sisa_before, sisa_after,
//             tanggal_bayar, tempat_bayar, source, actor:{name}, created_at.
//   filters : { q, status, tahun, source, dari, sampai } (semua opsional)
//   summary : { total, terbayar } opsional, untuk ringkasan di atas tabel.
// Filter dikirim sebagai GET /riwayat?q=&status=&tahun=&source=&dari=&sampai=
const fmtDate = v => {
  if (!v) return '-'
  const d = new Date(v)
  return Number.isNaN(d.getTime()) ? String(v) : d.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
}
const fmtDay = v => {
  if (!v) return null
  const d = new Date(v + (String(v).length === 10 ? 'T00:00:00' : ''))
  return Number.isNaN(d.getTime()) ? String(v) : d.toLocaleDateString('id-ID', { dateStyle: 'medium' })
}

export default function History({ ledger, filters = {}, summary, tahun }) {
  const rows = Array.isArray(ledger) ? ledger : (ledger?.data || [])
  const links = Array.isArray(ledger) ? [] : (ledger?.links || [])
  const [f, setF] = useState({
    q: filters.q || '',
    status: filters.status || filters.to_status || '',
    tahun: filters.tahun || tahun || '',
    source: filters.source || '',
    dari: filters.dari || filters.from || filters.tanggal_dari || '',
    sampai: filters.sampai || filters.to || filters.tanggal_sampai || '',
  })
  const apply = e => {
    e.preventDefault()
    router.get('/riwayat', Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true })
  }
  const set = k => e => setF({ ...f, [k]: e.target.value })

  return <Layout title="Riwayat Pembayaran"><Head title="Riwayat" />
    {summary && <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
      {[['Total Catatan', summary.total ?? ledger?.total ?? rows.length],
        ['Total Terbayar', rp(summary.terbayar ?? summary.total_terbayar)],
        ['Lunas', summary.lunas ?? '-'], ['Belum Lunas', summary.belum ?? '-']].map(([k, v]) =>
        <div key={k} className="card p-4"><div className="text-xs uppercase tracking-wide text-slate-500 font-bold">{k}</div>
          <div className="text-lg sm:text-xl font-extrabold mt-1 break-words">{v}</div></div>)}
    </div>}
    <form onSubmit={apply} className="card p-4 mb-4 flex flex-wrap gap-3 items-end">
      <label className="text-sm font-semibold flex-1 min-w-48">Cari nama / NOP
        <input aria-label="Cari nama atau NOP" className="input mt-1" placeholder="Cari nama / NOP…" value={f.q} onChange={set('q')} /></label>
      <label className="text-sm font-semibold flex-1 min-w-40">Status
        <select aria-label="Filter status" className="input mt-1" value={f.status} onChange={set('status')}>
          <option value="">Semua status</option><option value="LUNAS">Lunas</option>
          <option value="BELUM_LUNAS">Belum Lunas</option><option value="TIDAK_TERBIT">Tidak Terbit</option>
          <option value="SUSPEND">Sengketa</option></select></label>
      <label className="text-sm font-semibold w-28">Tahun
        <input type="number" aria-label="Filter tahun" className="input mt-1" value={f.tahun} onChange={set('tahun')} /></label>
      <label className="text-sm font-semibold flex-1 min-w-32">Sumber
        <input aria-label="Filter sumber" className="input mt-1" placeholder="Semua" value={f.source} onChange={set('source')} /></label>
      <label className="text-sm font-semibold flex-1 min-w-40">Dari
        <input type="date" aria-label="Tanggal dari" className="input mt-1" value={f.dari} onChange={set('dari')} /></label>
      <label className="text-sm font-semibold flex-1 min-w-40">Sampai
        <input type="date" aria-label="Tanggal sampai" className="input mt-1" value={f.sampai} onChange={set('sampai')} /></label>
      <button className="btn btn-green flex-1 sm:flex-none">Terapkan</button>
      <Link href="/riwayat" className="btn btn-light">Reset</Link>
    </form>

    <div className="card overflow-x-auto"><table className="table w-full"><thead><tr>
      <th>Waktu</th><th>Wajib Pajak</th><th>Perubahan Status</th><th>Terbayar</th><th>Sisa</th><th>Tempat / Sumber</th><th>Petugas</th>
    </tr></thead><tbody>
      {rows.map(l => {
        const delta = Number(l.amount_after || 0) - Number(l.amount_before || 0)
        return <tr key={l.id} className="hover:bg-slate-50">
          <td className="whitespace-nowrap">{fmtDate(l.created_at)}
            {l.tanggal_bayar && <div className="text-xs text-slate-500">Tgl bayar {fmtDay(l.tanggal_bayar)}</div>}</td>
          <td><b className="break-words">{l.nama_wp || '-'}</b>
            <div className="text-xs text-slate-500 break-all">{l.nop || '-'}{l.tahun ? ` · ${l.tahun}` : ''}</div></td>
          <td><div className="flex items-center gap-1.5 flex-wrap">
            {l.from_status ? statusBadge(l.from_status) : <span className="text-slate-600 text-xs">baru</span>}
            <span aria-hidden="true" className="text-slate-600">→</span>{statusBadge(l.to_status)}</div></td>
          <td className="whitespace-nowrap"><b>{rp(l.amount_after)}</b>
            {delta !== 0 && <div className={`text-xs font-bold ${delta > 0 ? 'text-emerald-700' : 'text-rose-700'}`}>
              {delta > 0 ? '+' : '−'}{rp(Math.abs(delta))}</div>}</td>
          <td className="whitespace-nowrap">{rp(l.sisa_after)}
            {Number(l.sisa_before || 0) !== Number(l.sisa_after || 0) &&
              <div className="text-xs text-slate-500">dari {rp(l.sisa_before)}</div>}</td>
          <td>{l.tempat_bayar || '-'}<div className="text-xs text-slate-500">{l.source || '-'}</div></td>
          <td>{l.actor?.name || 'Sistem'}</td>
        </tr>
      })}
      {!rows.length && <tr><td colSpan="7" className="text-center py-10 text-slate-500">
        Belum ada riwayat pembayaran pada filter ini.</td></tr>}
    </tbody></table></div>

    {(ledger?.total !== undefined || links.length > 0) && <div className="flex flex-wrap items-center gap-2 mt-4">
      {ledger?.total !== undefined && <span className="text-sm text-slate-500 mr-auto">
        Menampilkan {ledger.from ?? (rows.length ? 1 : 0)}–{ledger.to ?? rows.length} dari {ledger.total} catatan
        {ledger.last_page > 1 ? ` · halaman ${ledger.current_page}/${ledger.last_page}` : ''}</span>}
      {links.map((l, i) => l.url
        ? <Link key={i} href={l.url} aria-current={l.active ? 'page' : undefined}
            className={`btn ${l.active ? 'btn-green' : 'btn-light'}`} dangerouslySetInnerHTML={{ __html: l.label }} />
        : <span key={i} aria-disabled="true" className="btn btn-light opacity-50"
            dangerouslySetInnerHTML={{ __html: l.label }} />)}
    </div>}
  </Layout>
}
