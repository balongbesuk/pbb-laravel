import { useCallback, useState } from 'react'

// Layer peta persis PBB Next.js (region-map.tsx): poligon batas wilayah dari
// village.json (regionType DESA/DUSUN/RW/RT/BLOK) diwarnai heatmap % lunas,
// bukan pengelompokan bidang WP. Urutan tombol: DS, DN, RW, RT (grup biru),
// lalu Blok (emerald, terpisah), lalu WP (indigo, khusus petugas).
export const ADMIN_LAYERS = [
  ['desa', 'DS', 'Desa'], ['dusun', 'DN', 'Dusun'], ['rw', 'RW', 'RW'], ['rt', 'RT', 'RT'],
]
const TYPE_OF = { desa: 'DESA', dusun: 'DUSUN', blok: 'BLOK', rw: 'RW', rt: 'RT' }
// Urutan render Next.js: desa, dusun, blok, rw, rt, lalu WP di atasnya.
const RENDER_ORDER = ['desa', 'dusun', 'blok', 'rw', 'rt']

// Warna heatmap % lunas, ambang sama persis Next.js.
export const heatColor = percent =>
  percent === 0 ? '#94a3b8' : percent >= 90 ? '#10b981' : percent >= 75 ? '#84cc16'
    : percent >= 50 ? '#eab308' : percent >= 25 ? '#f97316' : '#ef4444'

export const statsKey = p => {
  if (p.regionType === 'RT') return `RT_${parseInt(p.rt ?? '0')}RW_${parseInt(p.rw ?? '0')}`
  if (p.regionType === 'RW') return `RW_${parseInt(p.rw ?? '0')}`
  if (p.regionType === 'DUSUN') return `DUSUN_${(p.dusun ?? '').toUpperCase()}`
  if (p.regionType === 'BLOK') return `BLOK_${p.blok ?? ''}`
  if (p.regionType === 'DESA') return 'DESA_TOTAL'
  return ''
}

const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

export const regionTitle = p =>
  p.regionType === 'RT' ? `RT ${p.rt ?? ''} RW ${p.rw ?? ''}${p.dusun ? ` (${p.dusun})` : ''}`
    : p.regionType === 'RW' ? `RW ${p.rw ?? ''}`
    : p.regionType === 'DUSUN' ? `Dusun ${p.dusun ?? ''}`
    : p.regionType === 'BLOK' ? `Blok ${p.blok ?? ''}`
    : p.regionType === 'DESA' ? 'Batas Desa' : (p.name || 'Wilayah')

// State toggle + perilaku saling-eksklusif sama persis Next.js:
// layer administratif nyala -> Blok & WP mati; Blok nyala -> administratif &
// WP mati; WP nyala -> administratif & Blok mati; WP mati -> digitasi mati.
export function useNextLayers({ isPublic = false, onWpOff } = {}) {
  const [show, setShow] = useState({ desa: false, dusun: false, rw: false, rt: false, blok: false, wp: false, satellite: false })
  const toggle = useCallback(key => {
    setShow(s => {
      const next = !s[key]
      const n = { ...s, [key]: next }
      if (next && ['desa', 'dusun', 'rw', 'rt'].includes(key)) { n.blok = false; n.wp = false }
      if (next && key === 'blok') { n.desa = n.dusun = n.rw = n.rt = n.wp = false }
      if (next && key === 'wp') { n.desa = n.dusun = n.rw = n.rt = n.blok = false }
      if (!next && key === 'wp') onWpOff?.()
      return n
    })
  }, [onWpOff])
  // Next.js: semua layer yang ada di village.json langsung dinyalakan.
  const enablePresent = useCallback(features => {
    setShow(s => {
      const n = { ...s }
      for (const [key, type] of Object.entries(TYPE_OF))
        if ((features || []).some(f => f.properties?.regionType === type)) n[key] = true
      return n
    })
  }, [])
  const setWp = useCallback(on => setShow(s => on
    ? { ...s, wp: true, desa: false, dusun: false, rw: false, rt: false, blok: false }
    : { ...s, wp: false }), [])
  return { show, toggle, enablePresent, setWp, isPublic }
}

// Gaya layer: hanya level paling detail yang aktif yang diisi warna heatmap
// (prioritas RT > RW > Blok > Dusun > Desa); sisanya garis batas saja.
export function regionStyle(feature, show, stats) {
  const p = feature?.properties
  if (!p) return { fillColor: 'transparent', fillOpacity: 0, weight: 1, color: '#94a3b8', dashArray: '3', interactive: false }
  const type = p.regionType
  const primary =
    (type === 'RT' && show.rt) ||
    (type === 'RW' && show.rw && !show.rt) ||
    (type === 'BLOK' && show.blok && !show.rw && !show.rt) ||
    (type === 'DUSUN' && show.dusun && !show.blok && !show.rw && !show.rt) ||
    (type === 'DESA' && show.desa && !show.dusun && !show.blok && !show.rw && !show.rt)
  const s = stats[statsKey(p)] || { total: 0, lunas: 0, percentage: 0 }
  return {
    fillColor: primary ? heatColor(s.percentage) : 'transparent',
    fillOpacity: primary ? 0.7 : 0,
    weight: type === 'DESA' ? 4 : type === 'DUSUN' ? 2.5 : type === 'RW' ? 1.5 : 1,
    color: type === 'DESA' ? '#000' : type === 'DUSUN' ? '#475569' : '#94a3b8',
    dashArray: type === 'DESA' ? '' : '3',
    interactive: !!primary,
  }
}

function regionPopup(p, stats, onDetail) {
  const s = stats[statsKey(p)] || { total: 0, lunas: 0, percentage: 0 }
  const color = s.percentage >= 90 ? '#10b981' : s.percentage >= 75 ? '#84cc16' : s.percentage >= 50 ? '#eab308' : '#ef4444'
  return `<div style="min-width:180px;font-family:sans-serif">`
    + `<div style="display:flex;align-items:center;gap:8px;margin-bottom:12px">`
    + `<span style="font-size:13px;font-weight:800;color:#0f172a;letter-spacing:-0.02em">${esc(regionTitle(p))}</span></div>`
    + `<div style="background:#f8fafc;border-radius:12px;padding:10px;border:1px solid #f1f5f9">`
    + `<div style="display:flex;align-items:baseline;justify-content:space-between;margin-bottom:8px">`
    + `<span style="font-size:20px;font-weight:900;color:#0f172a">${Math.round(s.percentage)}%</span>`
    + `<span style="font-size:12px;font-weight:700;color:#334155;text-transform:uppercase">Lunas</span></div>`
    + `<div style="width:100%;height:6px;background:#e2e8f0;border-radius:10px;overflow:hidden;margin-bottom:8px">`
    + `<div style="width:${s.percentage}%;height:100%;background:${color};border-radius:10px"></div></div>`
    + `<div style="display:flex;justify-content:space-between;font-size:12px;font-weight:600;color:#475569">`
    + `<span>${s.lunas} Terbayar</span><span>${s.total} Objek</span></div></div>`
    + (onDetail ? `<button type="button" class="detail-wp-btn" style="display:block;width:100%;text-align:center;margin-top:8px;background:#2563eb;color:#fff;border:0;border-radius:8px;padding:10px 8px;font-weight:700;font-size:12px;cursor:pointer">Detail WP Belum Bayar</button>` : '')
    + `</div>`
}

// Bangun layer wilayah Leaflet sesuai state; kembalikan L.layerGroup baru
// (pemanggil membuang group lama). onDetail membuka daftar WP belum bayar
// wilayah/blok itu (petugas lengkap, publik tersensor dari server).
export function buildRegionLayers(L, geo, stats, show, { onDetail = null, isMobile = false } = {}) {
  const group = L.layerGroup()
  for (const key of RENDER_ORDER) {
    if (!show[key]) continue
    const features = (geo?.features || []).filter(f => f.properties?.regionType === TYPE_OF[key])
    if (!features.length) continue
    L.geoJSON({ type: 'FeatureCollection', features }, {
      style: f => regionStyle(f, show, stats),
      onEachFeature: (feature, lyr) => {
        const p = feature.properties || {}
        const html = regionPopup(p, stats, onDetail)
        // Tooltip tanpa tombol: tombol di tooltip tidak bisa diklik dan
        // menutupi popup, jadi klik Detail tidak pernah sampai.
        if (!isMobile) lyr.bindTooltip(regionPopup(p, stats, null), { sticky: true })
        // Popup sebagai elemen DOM + listener langsung di tombol:
        // mengandalkan event popupopen layer tidak terbukti jalan.
        const el = document.createElement('div')
        el.innerHTML = html
        const btn = el.querySelector('.detail-wp-btn')
        if (btn && onDetail) btn.addEventListener('click', ev => {
          ev.preventDefault(); ev.stopPropagation()
          lyr.closePopup(); onDetail({
            type: p.regionType, rt: p.rt || '', rw: p.rw || '',
            dusun: p.dusun || '', blok: p.blok || '', title: regionTitle(p),
          })
        })
        lyr.bindPopup(el, { closeButton: false, minWidth: isMobile ? 220 : 250 })
        lyr.on('popupopen', () => lyr.closeTooltip())
        lyr.on({
          mouseover: e => { if (lyr.options.interactive) e.target.setStyle({ fillOpacity: 0.9, weight: 2 }) },
          mouseout: e => { if (lyr.options.interactive) e.target.setStyle({ fillOpacity: 0.7, weight: 1 }) },
          click: e => { e.originalEvent?.preventDefault(); lyr.openPopup() },
        })
      },
    }).addTo(group)
  }
  return group
}

const btnBase = 'flex flex-col items-center justify-center p-2 sm:p-3 min-h-11 min-w-11 transition-all active:scale-95'
const btnOff = 'bg-white text-slate-600 hover:bg-slate-50'

// Panel kontrol vertikal kiri-atas seperti Next.js: satelit, grup DS/DN/RW/RT,
// Blok, WP (petugas saja), digitasi (petugas + WP aktif).
export function NextLayerPanel({ layers, digitize = null, onZoom = null }) {
  const { show, toggle, isPublic } = layers
  return <div className="absolute top-3 left-3 z-[450] flex flex-col gap-2 sm:gap-3" aria-label="Layer peta">
    {onZoom && <div className="flex flex-col bg-white rounded-xl shadow-sm overflow-hidden">
      <button onClick={() => onZoom(1)} title="Zoom In" aria-label="Zoom In" className="p-2.5 min-h-11 min-w-11 text-slate-600 hover:bg-slate-50 transition-colors border-b border-slate-100">
        <svg className="w-5 h-5 mx-auto" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="M5 12h14" /><path d="M12 5v14" /></svg></button>
      <button onClick={() => onZoom(-1)} title="Zoom Out" aria-label="Zoom Out" className="p-2.5 min-h-11 min-w-11 text-slate-600 hover:bg-slate-50 transition-colors">
        <svg className="w-5 h-5 mx-auto" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="M5 12h14" /></svg></button>
    </div>}
    <button onClick={() => toggle('satellite')} aria-pressed={show.satellite}
      title={show.satellite ? 'Tampilan Peta' : 'Tampilan Satelit'} aria-label={show.satellite ? 'Tampilan Peta' : 'Tampilan Satelit'}
      className={`${btnBase} rounded-xl shadow-sm ${show.satellite ? 'bg-blue-600 text-white hover:bg-blue-700' : btnOff}`}>
      <svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z" /><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65" /><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65" /></svg>
    </button>
    <div className="flex flex-col bg-white rounded-xl shadow-sm overflow-hidden mt-1">
      {ADMIN_LAYERS.map(([key, label, full], i) => <button key={key} onClick={() => toggle(key)}
        aria-pressed={show[key]} title={`Toggle ${full}`} aria-label={`Toggle ${full}`}
        className={`${btnBase} ${show[key] ? 'bg-blue-600 text-white' : 'hover:bg-slate-50 text-slate-600'} ${i !== 3 ? (show[key] ? 'border-b border-blue-500/20' : 'border-b border-slate-100') : ''}`}>
        <span className="text-xs font-extrabold tracking-wide">{label}</span>
      </button>)}
    </div>
    <button onClick={() => toggle('blok')} aria-pressed={show.blok}
      title="Toggle Peta Blok PBB" aria-label="Toggle Peta Blok PBB"
      className={`${btnBase} rounded-xl shadow-sm mt-1 ${show.blok ? 'bg-emerald-700 text-white' : btnOff}`}>
      <svg className={`w-5 h-5 transition-transform duration-300 ${show.blok ? 'scale-110' : ''}`} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M14.106 5.553a2 2 0 0 0 1.788 0l3.659-1.83A1 1 0 0 1 21 4.619v12.764a1 1 0 0 1-.553.894l-4.553 2.277a2 2 0 0 1-1.788 0l-4.212-2.106a2 2 0 0 0-1.788 0l-3.659 1.83A1 1 0 0 1 3 19.381V6.618a1 1 0 0 1 .553-.894l4.553-2.277a2 2 0 0 1 1.788 0z" /><path d="M15 5.764v15" /><path d="M9 3.236v15" /></svg>
    </button>
    {!isPublic && <button onClick={() => toggle('wp')} aria-pressed={show.wp}
      title="Toggle Peta Bidang WP" aria-label="Toggle Peta Bidang WP"
      className={`${btnBase} rounded-xl shadow-sm mt-1 ${show.wp ? 'bg-indigo-600 text-white' : btnOff}`}>
      <span className="text-xs font-extrabold tracking-wide uppercase">WP</span>
    </button>}
    {!isPublic && show.wp && digitize && <button onClick={digitize.onToggle} aria-pressed={digitize.active}
      title={digitize.active ? 'Keluar Mode Digitasi' : 'Mode Digitasi: Tambah Bidang'}
      aria-label={digitize.active ? 'Keluar Mode Digitasi' : 'Mode Digitasi: Tambah Bidang'}
      className={`${btnBase} rounded-xl shadow-sm mt-1 ${digitize.active ? 'bg-amber-200 text-amber-900' : btnOff}`}>
      <svg className="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z" /><path d="m15 5 4 4" /></svg>
    </button>}
  </div>
}

// Legenda Status Bayar kanan-atas, sama persis Next.js.
export function NextMapLegend() {
  return <div className="absolute top-3 right-3 z-[450] bg-white p-3 sm:p-5 rounded-xl shadow-sm border border-slate-200 min-w-[120px] sm:min-w-[160px]">
    <div className="text-xs font-bold text-slate-600 uppercase tracking-wide mb-3 text-center">Status Bayar</div>
    <div className="flex flex-col gap-2">
      {[['Sangat Baik', '#10b981'], ['Cukup', '#eab308'], ['Buruk', '#ef4444']].map(([label, c]) =>
        <div key={label} className="flex items-center justify-between">
          <span className="text-xs font-bold text-slate-700">{label}</span>
          <div className="w-4 h-1 rounded-full" style={{ background: c }} />
        </div>)}
    </div>
  </div>
}
