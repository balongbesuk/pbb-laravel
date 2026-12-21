import { useCallback, useEffect, useRef, useState } from 'react'

// Detail WP belum bayar per wilayah/blok, seperti RegionUnpaidDialog Next.js:
// judul wilayah, total piutang, cari nama/NOP (min 3 karakter), daftar kartu
// 20 per halaman dengan muat-otomatis saat scroll. Petugas melihat data
// lengkap; publik menerima nama/NOP tersensor dari server.
const rp = n => n === null || n === undefined ? '—'
  : 'Rp' + Number(n).toLocaleString('id-ID', { maximumFractionDigits: 0 })

export default function RegionUnpaidDialog({ region, endpoint, onClose }) {
  const [data, setData] = useState([])
  const [loading, setLoading] = useState(true)
  const [loadingMore, setLoadingMore] = useState(false)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [hasMore, setHasMore] = useState(false)
  const [totalPiutang, setTotalPiutang] = useState(null)
  const [totalCount, setTotalCount] = useState(0)
  const [search, setSearch] = useState('')
  const [dbSearch, setDbSearch] = useState('')
  const [copiedId, setCopiedId] = useState(null)
  const reqRef = useRef(0)

  const fetchPage = useCallback(async (p, initial) => {
    const req = ++reqRef.current
    if (initial) { setLoading(true); setData([]) } else setLoadingMore(true)
    setError('')
    try {
      const params = new URLSearchParams({
        tahun: String(region.tahun || new Date().getFullYear()),
        type: region.type || 'DESA', page: String(p), limit: '20',
        ...(region.rt ? { rt: region.rt } : {}),
        ...(region.rw ? { rw: region.rw } : {}),
        ...(region.dusun ? { dusun: region.dusun } : {}),
        ...(region.blok ? { blok: region.blok } : {}),
        ...(dbSearch ? { search: dbSearch } : {}),
      })
      const res = await fetch(`${endpoint}?${params}`)
      if (!res.ok) throw new Error(res.status === 429
        ? 'Terlalu banyak permintaan. Coba lagi nanti.' : 'Gagal memuat data Wajib Pajak.')
      const json = await res.json()
      if (req !== reqRef.current) return
      setData(prev => initial ? (json.data || []) : [...prev, ...(json.data || [])])
      if (initial) { setTotalPiutang(json.totalPiutang); setTotalCount(json.totalCount || 0) }
      setHasMore(!!json.hasMore); setPage(p)
    } catch (e) {
      if (req === reqRef.current) setError(e.message || 'Gagal memuat data Wajib Pajak.')
    } finally {
      if (req === reqRef.current) { setLoading(false); setLoadingMore(false) }
    }
  }, [region, endpoint, dbSearch])

  useEffect(() => { fetchPage(1, true) }, [fetchPage])

  // Debounce pencarian seperti Next.js: hanya jalan bila >= 3 karakter.
  useEffect(() => {
    const t = setTimeout(() => setDbSearch(search.length >= 3 ? search : ''), 500)
    return () => clearTimeout(t)
  }, [search])

  useEffect(() => {
    const onKey = e => { if (e.key === 'Escape') onClose() }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [onClose])

  const onScroll = e => {
    const el = e.currentTarget
    if (el.scrollHeight - el.scrollTop <= el.clientHeight * 1.5 && hasMore && !loadingMore && !loading)
      fetchPage(page + 1, false)
  }

  const copy = wp => {
    navigator.clipboard?.writeText(String(wp.nop || '').replace(/\D/g, '') || wp.nop || '')
    setCopiedId(wp.id); setTimeout(() => setCopiedId(null), 2000)
  }

  return <div className="fixed inset-0 z-[1000] flex items-end sm:items-center justify-center bg-black/60 p-0 sm:p-4"
    role="dialog" aria-modal="true" aria-label={`Detail WP belum bayar ${region.title || ''}`}
    onClick={e => { if (e.target === e.currentTarget) onClose() }}>
    <div className="bg-white text-slate-950 w-full sm:max-w-4xl max-h-[92vh] sm:max-h-[85vh] rounded-t-[2rem] sm:rounded-[2rem] shadow-2xl overflow-hidden flex flex-col">
      <div className="p-5 sm:p-8 pb-4 bg-slate-50">
        <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
          <div className="min-w-0">
            <h3 className="text-xl sm:text-2xl font-black tracking-tight uppercase leading-tight">{region.title}</h3>
            <p className="text-xs sm:text-sm font-medium text-slate-500 mt-1">
              {dbSearch
                ? <>Hasil pencarian untuk &quot;<span className="text-emerald-700 font-bold">{dbSearch}</span>&quot;</>
                : <>Menampilkan {data.length} dari {totalCount} Wajib Pajak yang belum melunasi PBB tahun {region.tahun}</>}
            </p>
          </div>
          <div className="flex sm:flex-col items-center sm:items-end justify-between gap-3 shrink-0">
            <div className="text-left sm:text-right">
              <p className="text-xs font-black uppercase tracking-widest text-slate-400 mb-1">Total Piutang</p>
              <p className="text-xl sm:text-2xl font-black tracking-tighter text-rose-600">{rp(totalPiutang)}</p>
            </div>
            <button onClick={onClose} aria-label="Tutup detail WP belum bayar"
              className="min-h-11 min-w-11 rounded-full bg-white border border-slate-200 text-slate-600 font-black">✕</button>
          </div>
        </div>
        <div className="relative mt-4">
          <input aria-label="Cari nama atau NOP WP belum bayar"
            placeholder="Cari Nama atau NOP (Min. 3 karakter)..."
            value={search} maxLength={30}
            onChange={e => setSearch(e.target.value.replace(/[^a-zA-Z0-9\s./-]/g, ''))}
            className="w-full h-12 rounded-2xl border border-slate-200 bg-white pl-4 pr-11 text-slate-900 placeholder:text-slate-400 outline-none focus:border-emerald-500" />
          {search && <button onClick={() => setSearch('')} aria-label="Bersihkan pencarian"
            className="absolute right-2 top-1/2 -translate-y-1/2 min-h-11 min-w-11 text-slate-400 font-black">✕</button>}
        </div>
      </div>

      <div className="px-5 sm:px-8 pb-8 overflow-y-auto" onScroll={onScroll}>
        {loading && !data.length ? <div className="py-20 text-center">
            <p className="text-sm font-bold text-slate-500 animate-pulse uppercase tracking-widest">Memuat data…</p>
          </div>
        : error ? <div className="text-center py-16 rounded-3xl border border-dashed border-rose-200 bg-rose-50 mt-4 px-4">
            <p className="text-rose-600 font-black uppercase tracking-widest text-xs">Gagal Memuat</p>
            <p className="text-slate-600 text-sm mt-1">{error}</p>
            <button onClick={() => fetchPage(1, true)} className="mt-4 min-h-11 px-5 rounded-full bg-rose-600 text-white text-xs font-black uppercase tracking-widest">Coba Lagi</button>
          </div>
        : !data.length ? <div className="text-center py-20 rounded-3xl border border-dashed border-slate-200 bg-slate-50 mt-4 px-4">
            {dbSearch ? <>
              <p className="text-slate-600 font-black uppercase tracking-widest text-xs">Pencarian Tidak Ditemukan</p>
              <p className="text-slate-500 text-sm mt-1">Tidak ada NOP atau Nama &quot;{dbSearch}&quot; di wilayah ini.</p>
            </> : <>
              <p className="text-emerald-600 font-black uppercase tracking-widest text-xs">Semua Terbayar Lunas!</p>
              <p className="text-slate-500 text-sm mt-1">Tidak ada tunggakan pajak di wilayah ini.</p>
            </>}
          </div>
        : <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
            {data.map(wp => <div key={wp.id}
              className="border border-slate-100 p-4 rounded-2xl bg-white hover:shadow-xl hover:border-emerald-200 transition-all">
              <div className="flex items-start justify-between gap-4">
                <div className="flex-1 min-w-0">
                  <h4 className="text-sm font-black uppercase tracking-tight text-slate-900 mb-1 break-words">{wp.nama_wp}</h4>
                  <div className="flex flex-wrap items-center gap-2 mb-2">
                    {(wp.rt || wp.rw) && <span className="inline-flex text-xs font-bold uppercase bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200 text-slate-500 whitespace-nowrap">
                      RT {wp.rt || '-'} / RW {wp.rw || '-'}</span>}
                    {wp.dusun && <span className="inline-flex text-xs font-bold uppercase bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200 text-slate-500 whitespace-nowrap">{wp.dusun}</span>}
                  </div>
                  {wp.alamat_objek && <p className="text-xs text-slate-500 mb-2 break-words">{wp.alamat_objek}</p>}
                  <button onClick={() => copy(wp)} title="Salin NOP"
                    className="min-h-11 flex items-center gap-1.5 text-xs font-mono font-bold text-slate-500 hover:text-emerald-700">
                    {wp.nop}<span aria-hidden="true">{copiedId === wp.id ? '✓' : '⧉'}</span>
                  </button>
                </div>
                <div className="text-right shrink-0">
                  <p className="text-sm font-black text-rose-500 tracking-tighter">{rp(wp.ketetapan)}</p>
                  {wp.sisa_tagihan !== null && wp.sisa_tagihan !== undefined
                    && Number(wp.sisa_tagihan) !== Number(wp.ketetapan)
                    && <p className="text-xs font-bold text-slate-500 mt-1">Sisa {rp(wp.sisa_tagihan)}</p>}
                  <span className="inline-block mt-2 text-xs font-black uppercase tracking-widest text-rose-600 bg-rose-50 border border-rose-100 rounded-full px-2.5 py-1">Belum Lunas</span>
                </div>
              </div>
            </div>)}
          </div>}
        {loadingMore && <p className="text-center py-6 text-xs font-black uppercase tracking-widest text-slate-400 animate-pulse">Memuat data lainnya…</p>}
        {!loading && hasMore && !loadingMore && <div className="text-center py-5">
          <button onClick={() => fetchPage(page + 1, false)}
            className="min-h-11 px-6 rounded-full bg-emerald-600 text-white text-xs font-black uppercase tracking-widest">Muat Lagi</button>
        </div>}
      </div>
    </div>
  </div>
}
