import { useEffect, useRef, useState } from 'react'
import 'leaflet/dist/leaflet.css'
import { addBaseTileLayer, addSatelliteTileLayer } from '../baseTileLayer'
import { useNextLayers, NextLayerPanel, NextMapLegend, buildRegionLayers } from '../MapLayerControl'
import RegionUnpaidDialog from '../RegionUnpaidDialog'

// Peta publik persis PBB Next.js: layer batas Desa/Dusun/RW/RT/Blok heatmap
// % lunas. Bidang WP tidak ditampilkan ke publik.
export default function PublicMap() {
  const mapRef = useRef(null), leafletRef = useRef(null), mapObjRef = useRef(null)
  const baseRef = useRef(null), satRef = useRef(null), regionRef = useRef(null)
  const [info, setInfo] = useState('Memuat Peta Desa…')
  const [region, setRegion] = useState(null) // {geojson, stats, tahun}
  const [detail, setDetail] = useState(null) // wilayah/blok untuk daftar WP belum bayar
  const layers = useNextLayers({ isPublic: true })
  const { show } = layers

  useEffect(() => {
    let cancelled = false, map
    Promise.all([import('leaflet'), fetch('/api-peta/wilayah').then(r => { if (!r.ok) throw new Error(r.status); return r.json() })])
      .then(([mod, data]) => {
        if (cancelled) return
        const L = mod.default; leafletRef.current = L
        map = L.map(mapRef.current, { scrollWheelZoom: false, zoomControl: false, minZoom: 14, maxZoom: 21 })
          .setView([-7.5744, 112.235], 15)
        mapObjRef.current = map
        baseRef.current = addBaseTileLayer(L, map)
        setRegion(data)
        layers.enablePresent(data.geojson?.features)
        const n = data.geojson?.features?.length || 0
        setInfo(n ? `Heatmap pembayaran PBB per wilayah tahun ${data.tahun}. Klik wilayah untuk melihat persentase lunas dan detail WP belum bayar (tersensor).`
          : 'Batas wilayah belum terkonfigurasi.')
      })
      .catch(() => setInfo('Peta publik belum tersedia.'))
    return () => { cancelled = true; map?.remove(); mapObjRef.current = null }
  }, [])

  // Render ulang layer wilayah tiap toggle berubah (urutan & gaya Next.js).
  useEffect(() => {
    const L = leafletRef.current, map = mapObjRef.current
    if (!L || !map || !region) return
    regionRef.current?.remove()
    const group = buildRegionLayers(L, region.geojson, region.stats || {}, show,
      { isMobile: window.innerWidth < 768,
        onDetail: d => setDetail({ ...d, tahun: region.tahun }) })
    group.addTo(map); regionRef.current = group
    if (!regionRef.current._fitted) {
      regionRef.current._fitted = true
      requestAnimationFrame(() => {
        map.invalidateSize()
        const b = group.getBounds?.()
        if (b?.isValid()) map.fitBounds(b, { padding: [20, 20] })
      })
    }
  }, [region, show.desa, show.dusun, show.rw, show.rt, show.blok])

  useEffect(() => {
    const L = leafletRef.current, map = mapObjRef.current
    if (!L || !map) return
    if (show.satellite) {
      if (!satRef.current) satRef.current = addSatelliteTileLayer(L, map)
      else satRef.current.addTo(map)
      baseRef.current?.remove(); satRef.current.bringToBack()
    } else {
      satRef.current?.remove()
      if (baseRef.current) { baseRef.current.addTo(map); baseRef.current.bringToBack() }
    }
  }, [show.satellite, region])

  return <section className="rounded-2xl bg-[#0A192F] border border-white/10 p-5 shadow-md">
    <h2 className="text-xl font-black">Peta Wilayah</h2>
    <p className="text-sm text-blue-200 mt-1 mb-3" role="status">{info}</p>
    <div className="relative w-full rounded-xl border border-white/10 overflow-hidden" style={{ height: '55vh', minHeight: 340 }}>
      <div ref={mapRef} className="absolute inset-0 z-0" />
      <NextLayerPanel layers={layers} onZoom={d => d > 0 ? mapObjRef.current?.zoomIn() : mapObjRef.current?.zoomOut()} />
      <NextMapLegend />
    </div>
    {detail && <RegionUnpaidDialog region={detail} endpoint="/api-peta/belum-bayar" onClose={() => setDetail(null)} />}
    <p className="text-xs text-blue-200 mt-3">DS Desa · DN Dusun · RW · RT · ikon peta = Blok PBB. Warna wilayah menunjukkan persentase pelunasan.</p>
  </section>
}
