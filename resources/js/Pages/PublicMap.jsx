import { useEffect, useRef, useState } from 'react'
import 'leaflet/dist/leaflet.css'
import { rp } from '../Layout'
import { addBaseTileLayer } from '../baseTileLayer'
import { useMapLayers, MapLayerPanel, applyLayers } from '../MapLayerControl'

const COLORS = { LUNAS: '#059669', BELUM_LUNAS: '#d97706', TIDAK_TERBIT: '#71717a', SUSPEND: '#e11d48' }
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

export default function PublicMap() {
  const mapRef = useRef(null), layerRef = useRef(null)
  const [info, setInfo] = useState('Memuat peta publik…')
  const [features, setFeatures] = useState([])
  const layers = useMapLayers(features)
  useEffect(() => { applyLayers(layerRef.current, layers, COLORS) }, [layers.level, layers.hidden, features])
  useEffect(() => {
    let cancelled = false, map
    Promise.all([import('leaflet'), fetch('/api-peta/publik').then(r => { if (!r.ok) throw new Error(r.status); return r.json() })])
      .then(([mod, geo]) => {
        if (cancelled) return
        const L = mod.default
        map = L.map(mapRef.current, { scrollWheelZoom: false }).setView([-7.55, 112.23], 14)
        addBaseTileLayer(L, map)
        const layer = L.geoJSON(geo, {
          style: feature => {
            const c = COLORS[feature.properties?.payment_status] || '#2563eb'
            return { color: c, weight: 1.5, fillColor: c, fillOpacity: 0.35 }
          },
          onEachFeature: (feature, lyr) => {
            const p = feature.properties || {}
            lyr.bindPopup(`<b>${esc(p.nama || 'Bidang')}</b>`
              + (p.nop ? `<br/>NOP: ${esc(p.nop)}` : '')
              + (p.blok ? `<br/>Blok: ${esc(p.blok)}` : '')
              + (p.wilayah ? `<br/>${esc(p.wilayah)}` : '')
              + `<br/>Status: ${esc((p.payment_status || 'tidak ada data tahun ini').replace('_', ' '))}`
              + (p.nominal !== null && p.nominal !== undefined ? `<br/>Sisa tagihan: ${esc(rp(p.nominal))}` : ''))
          },
        }).addTo(map)
        layerRef.current = layer; setFeatures(geo.features || [])
        const n = geo.features?.length || 0
        requestAnimationFrame(() => { map.invalidateSize(); if (n && layer.getBounds().isValid()) map.fitBounds(layer.getBounds(), { padding: [20, 20] }) })
        setInfo(n ? `${n} bidang terpetakan. Nama dan NOP disensor untuk privasi warga.` : 'Belum ada poligon peta.')
      })
      .catch(() => setInfo('Peta publik belum tersedia.'))
    return () => { cancelled = true; map?.remove() }
  }, [])
  return <section className="rounded-3xl bg-[#0A192F] border border-white/10 p-5 shadow-2xl">
    <h2 className="text-xl font-black">Peta Publik PBB</h2>
    <p className="text-sm text-blue-200/70 mt-1 mb-3">{info}</p>
    <div className="flex flex-wrap gap-4 text-xs mb-3">
      {Object.entries(COLORS).map(([k, c]) => <span key={k} className="flex items-center gap-1.5">
        <span className="inline-block w-3.5 h-3.5 rounded" style={{ background: c }} />{k.replace('_', ' ')}</span>)}
      <span className="flex items-center gap-1.5"><span className="inline-block w-3.5 h-3.5 rounded bg-blue-600" />Tanpa data</span>
    </div>
    <MapLayerPanel layers={layers} dark />
    <div ref={mapRef} className="w-full rounded-2xl border border-white/10 z-0" style={{ height: '55vh', minHeight: 340 }} />
  </section>
}
