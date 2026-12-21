import Layout from '../Layout'
import { Head, useForm, usePage, router } from '@inertiajs/react'
import { useEffect, useRef, useState } from 'react'
import 'leaflet/dist/leaflet.css'
import { addBaseTileLayer } from '../baseTileLayer'
import { useMapLayers, MapLayerPanel, applyLayers } from '../MapLayerControl'

const COLORS = { LUNAS: '#059669', BELUM_LUNAS: '#d97706', TIDAK_TERBIT: '#71717a', SUSPEND: '#e11d48' }
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

export default function Gis() {
  const { auth } = usePage().props
  const [info, setInfo] = useState('Memuat peta…')
  const [query, setQuery] = useState('')
  const [editing, setEditing] = useState(null) // {index, nop, name}
  const mapRef = useRef(null), layerRef = useRef(null), leafletRef = useRef(null)
  const editRef = useRef(null) // {markers:[], layer}
  const f = useForm({ file: null })
  const [features, setFeatures] = useState([])
  const layers = useMapLayers(features)
  useEffect(() => { applyLayers(layerRef.current, layers, COLORS) }, [layers.level, layers.hidden, features])

  useEffect(() => {
    let cancelled = false, map
    Promise.all([import('leaflet'), fetch('/api-peta/wp').then(r => { if (!r.ok) throw new Error(r.status); return r.json() })])
      .then(([mod, geo]) => {
        if (cancelled) return
        const L = mod.default; leafletRef.current = L
        map = L.map(mapRef.current).setView([-7.55, 112.23], 14)
        addBaseTileLayer(L, map)
        geo.features?.forEach((ft, i) => { ft.properties = { ...(ft.properties || {}), _index: i } })
        const layer = L.geoJSON(geo, {
          style: feature => {
            const c = COLORS[feature.properties?.payment_status] || '#2563eb'
            return { color: c, weight: 1.5, fillColor: c, fillOpacity: 0.35 }
          },
          onEachFeature: (feature, lyr) => {
            const p = feature.properties || {}
            const canEdit = auth.user.role === 'ADMIN' && feature.geometry?.type === 'Polygon'
            lyr.bindPopup(`<b>${esc(p.name || p.nama_wp || 'Bidang')}</b><br/>NOP: ${esc(p.fullNop || p.nop || '-')}`
              + `<br/>${esc([p.desa && 'Desa ' + p.desa, p.dusun && 'Dusun ' + p.dusun, p.rw && 'RW ' + p.rw, p.rt && 'RT ' + p.rt, p.blok && 'Blok ' + p.blok].filter(Boolean).join(' · ') || '-')}`
              + `<br/>Status: ${esc(p.payment_status || 'tidak ada data tahun ini')}`
              + (canEdit ? `<br/><button data-edit-polygon="${p._index}" class="font-bold text-emerald-700 mt-1">Edit titik poligon</button>` : ''))
            lyr.on('popupopen', e => {
              const btn = e.popup.getElement()?.querySelector('[data-edit-polygon]')
              if (btn) btn.onclick = () => startEdit(lyr)
            })
          },
        }).addTo(map)
        layerRef.current = layer; setFeatures(geo.features || [])
        const n = geo.features?.length || 0
        requestAnimationFrame(() => { map.invalidateSize(); if (n && layer.getBounds().isValid()) map.fitBounds(layer.getBounds(), { padding: [20, 20] }) })
        setInfo(n ? `${n} bidang terpetakan (data privat, hanya petugas).` : 'Belum ada poligon. Admin dapat mengunggah GeoJSON.')
      })
      .catch(() => setInfo('Peta belum tersedia atau akses ditolak.'))
    return () => { cancelled = true; map?.remove() }
  }, [])


  // Edit titik cincin luar Polygon: penanda bisa digeser, simpan ke server (ADMIN).
  const startEdit = lyr => {
    const L = leafletRef.current; if (!L) return
    cancelEdit()
    const feature = lyr.feature
    const ring = feature.geometry.coordinates[0].slice(0, -1) // tanpa titik penutup
    const markers = ring.map(([lng, lat]) => L.marker([lat, lng], {
      draggable: true,
      icon: L.divIcon({ className: '', html: '<div style="width:14px;height:14px;border-radius:50%;background:#059669;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4)"></div>', iconSize: [14, 14], iconAnchor: [7, 7] }),
    }).addTo(lyr._map))
    const redraw = () => lyr.setLatLngs([markers.map(m => m.getLatLng())])
    markers.forEach(m => m.on('drag', redraw))
    editRef.current = { markers, layer: lyr }
    lyr.closePopup()
    setEditing({ index: feature.properties._index, nop: feature.properties.fullNop || feature.properties.nop || '', name: feature.properties.name || feature.properties.nama_wp || 'Bidang' })
    setInfo('Mode edit: geser titik hijau, lalu Simpan Poligon.')
  }
  const cancelEdit = () => {
    editRef.current?.markers.forEach(m => m.remove())
    editRef.current = null; setEditing(null)
  }
  const saveEdit = () => {
    if (!editing || !editRef.current) return
    const pts = editRef.current.markers.map(m => { const ll = m.getLatLng(); return [ll.lng, ll.lat] })
    if (pts.length < 3) { setInfo('Poligon minimal 3 titik.'); return }
    const ring = [...pts, pts[0]]
    router.put('/peta/poligon', {
      index: editing.index, expected_nop: editing.nop,
      geometry: { type: 'Polygon', coordinates: [ring, ...(editRef.current.layer.feature.geometry.coordinates.slice(1))] },
    }, { onSuccess: () => { cancelEdit(); setInfo('Poligon tersimpan.') } })
  }

  const search = e => {
    e.preventDefault()
    const q = query.trim().toLowerCase(); if (!q || !layerRef.current) return
    let found = null
    ;(layerRef.current._allLayers || []).forEach(lyr => {
      const p = lyr.feature?.properties || {}
      const hay = `${p.name || ''} ${p.nama_wp || ''} ${p.fullNop || ''} ${p.nop || ''}`.toLowerCase()
      if (!found && hay.includes(q)) found = lyr
    })
    if (found) { if (!layerRef.current.hasLayer(found)) layerRef.current.addLayer(found); found._map?.fitBounds(found.getBounds(), { maxZoom: 18 }); found.openPopup() }
    else setInfo(`Tidak ketemu: ${query}`)
  }

  return <Layout title="Peta GIS (Privat)"><Head title="GIS" />
    <div className="card p-4 sm:p-6">
      <div className="flex flex-wrap items-center gap-3 mb-3">
        <p className="font-semibold mr-auto">{info}</p>
        <form onSubmit={search} className="flex gap-2 flex-1 sm:flex-none min-w-0">
          <input aria-label="Cari nama atau NOP di peta" className="input flex-1 min-w-0 sm:!w-56" placeholder="Cari nama / NOP" value={query} onChange={e => setQuery(e.target.value)} />
          <button className="btn">Cari</button>
        </form>
      </div>
      <div className="flex flex-wrap gap-4 text-sm mb-3">
        {Object.entries(COLORS).map(([k, c]) => <span key={k} className="flex items-center gap-1.5">
          <span className="inline-block w-3.5 h-3.5 rounded" style={{ background: c }} />{k.replace('_', ' ')}</span>)}
        <span className="flex items-center gap-1.5"><span className="inline-block w-3.5 h-3.5 rounded bg-blue-600" />Tanpa data</span>
      </div>
      <MapLayerPanel layers={layers} />
      {editing && <div className="flex flex-wrap items-center gap-3 mb-3 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">
        <span className="font-semibold mr-auto">Mengedit: {editing.name} ({editing.nop || '-'})</span>
        <button className="btn btn-green" onClick={saveEdit}>Simpan Poligon</button>
        <button className="btn" onClick={() => { cancelEdit(); setInfo('Edit dibatalkan; muat ulang halaman untuk bentuk semula.') }}>Batal</button>
      </div>}
      <div ref={mapRef} className="w-full rounded-xl border border-slate-200 z-0" style={{ height: '65vh', minHeight: 380 }} />
      <p className="text-sm text-slate-600 mt-3">Poligon hanya disajikan ke petugas login, tidak publik. Peta dasar dari OpenStreetMap.</p>
      {auth.user.role === 'ADMIN' && <form onSubmit={e => { e.preventDefault(); f.post('/peta/upload') }} className="flex gap-3 flex-wrap mt-3">
        <input type="file" accept=".json,.geojson" onChange={e => f.setData('file', e.target.files[0])} />
        <button className="btn btn-green" disabled={!f.data.file}>Unggah GeoJSON</button></form>}
    </div></Layout>
}
