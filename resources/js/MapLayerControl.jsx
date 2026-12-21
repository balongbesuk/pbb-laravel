import { useMemo, useState } from 'react'

// Layer wilayah peta: bidang dikelompokkan per desa/dusun/RW/RT/blok
// (tidak ada poligon batas wilayah di data, jadi layer = kelompok bidang).
export const LEVELS = [
  ['status', 'Status Bayar'], ['desa', 'Desa'], ['dusun', 'Dusun'],
  ['rw', 'RW'], ['rt', 'RT'], ['blok', 'Blok'],
]
const PALETTE = ['#059669', '#2563eb', '#d97706', '#e11d48', '#7c3aed', '#0891b2', '#65a30d', '#db2777', '#4f46e5', '#b45309', '#0f766e', '#9333ea']
export const groupValue = (p, level) => {
  const v = p?.[level]
  return v === null || v === undefined || v === '' ? 'Tanpa data' : String(v)
}
export const groupLabel = (level, v) =>
  v === 'Tanpa data' ? v : level === 'rw' ? `RW ${v}` : level === 'rt' ? `RT ${v}` : level === 'blok' ? `Blok ${v}` : v

// State layer + panel kontrol. onChange(level, hiddenSet, colorOf) dipanggil
// halaman untuk menerapkan tampil/sembunyi + warna ke layer Leaflet-nya.
export function useMapLayers(features) {
  const [level, setLevelState] = useState('status')
  const [hidden, setHidden] = useState(() => new Set())
  const groups = useMemo(() => {
    const m = new Map()
    if (level !== 'status') for (const f of features || []) {
      const v = groupValue(f.properties, level)
      m.set(v, (m.get(v) || 0) + 1)
    }
    return [...m.entries()].sort((a, b) => a[0].localeCompare(b[0], 'id', { numeric: true }))
  }, [features, level])
  const colorOf = useMemo(() => {
    const m = new Map(groups.map(([v], i) => [v, PALETTE[i % PALETTE.length]]))
    return v => m.get(v) || '#2563eb'
  }, [groups])
  const setLevel = l => { setLevelState(l); setHidden(new Set()) }
  const toggle = v => setHidden(s => { const n = new Set(s); n.has(v) ? n.delete(v) : n.add(v); return n })
  const visible = p => level === 'status' || !hidden.has(groupValue(p, level))
  return { level, setLevel, groups, hidden, toggle, colorOf, visible,
    showAll: () => setHidden(new Set()), hideAll: () => setHidden(new Set(groups.map(([v]) => v))) }
}

export function MapLayerPanel({ layers, dark = false }) {
  const { level, setLevel, groups, hidden, toggle, colorOf, showAll, hideAll } = layers
  const chip = on => `min-h-11 px-3 py-1.5 rounded-full text-xs font-semibold border transition ${on
    ? (dark ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-emerald-600 text-white border-emerald-600')
    : (dark ? 'bg-white/5 text-blue-200/60 border-white/15 line-through' : 'bg-white text-slate-500 border-slate-300 line-through')}`
  return <div className="mb-3" aria-label="Layer peta">
    <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label="Pilih layer wilayah">
      <span className={`text-xs font-bold uppercase tracking-wide ${dark ? 'text-blue-200/70' : 'text-slate-500'}`}>Layer:</span>
      {LEVELS.map(([k, label]) => <button key={k} role="tab" aria-selected={level === k}
        className={chip(level === k)} onClick={() => setLevel(k)}>{label}</button>)}
    </div>
    {level !== 'status' && <div className="flex flex-wrap items-center gap-2 mt-2">
      {groups.length === 0 && <span className={`text-xs ${dark ? 'text-blue-200/70' : 'text-slate-500'}`}>Belum ada data {level}.</span>}
      {groups.map(([v, n]) => <button key={v} aria-pressed={!hidden.has(v)} className={chip(!hidden.has(v))}
        onClick={() => toggle(v)} title={hidden.has(v) ? 'Tampilkan layer ini' : 'Sembunyikan layer ini'}>
        <span className="inline-block w-2.5 h-2.5 rounded-full mr-1.5 align-middle" style={{ background: colorOf(v) }} />
        {groupLabel(level, v)} ({n})</button>)}
      {groups.length > 1 && <>
        <button className={`min-h-11 px-2 text-xs font-semibold underline ${dark ? 'text-blue-200' : 'text-emerald-700'}`} onClick={showAll}>Tampilkan semua</button>
        <button className={`min-h-11 px-2 text-xs font-semibold underline ${dark ? 'text-blue-200' : 'text-emerald-700'}`} onClick={hideAll}>Sembunyikan semua</button>
      </>}
    </div>}
  </div>
}

// Terapkan state layer ke L.geoJSON: sembunyikan kelompok mati, warnai per kelompok.
export function applyLayers(geoLayer, layers, statusColors) {
  if (!geoLayer) return
  const { level, visible, colorOf } = layers
  const all = geoLayer._allLayers || (geoLayer._allLayers = [])
  if (!all.length) geoLayer.eachLayer(lyr => all.push(lyr))
  for (const lyr of all) {
    const p = lyr.feature?.properties || {}
    if (!visible(p)) { geoLayer.removeLayer(lyr); continue }
    if (!geoLayer.hasLayer(lyr)) geoLayer.addLayer(lyr)
    const c = level === 'status' ? (statusColors[p.payment_status] || '#2563eb') : colorOf(groupValue(p, level))
    lyr.setStyle({ color: c, weight: 1.5, fillColor: c, fillOpacity: 0.35 })
  }
}
