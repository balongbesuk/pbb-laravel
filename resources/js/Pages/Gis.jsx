import Layout from '../Layout'
import { Head, Link, useForm, usePage, router } from '@inertiajs/react'
import { useEffect, useRef, useState } from 'react'
import 'leaflet/dist/leaflet.css'
import { addBaseTileLayer, addSatelliteTileLayer } from '../baseTileLayer'
import { useNextLayers, NextLayerPanel, NextMapLegend, buildRegionLayers } from '../MapLayerControl'
import RegionUnpaidDialog from '../RegionUnpaidDialog'

const COLORS = { LUNAS: '#10b981', BELUM_LUNAS: '#ef4444' }
const BORDERS = { LUNAS: '#34d399', BELUM_LUNAS: '#f87171' }
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))
// Bobot heatmap tunggakan sederhana: belum lunas paling "panas".
const HEAT = { BELUM_LUNAS: ['#dc2626', 26, 0.45], SUSPEND: ['#e11d48', 22, 0.4], TIDAK_TERBIT: ['#a1a1aa', 14, 0.3], LUNAS: ['#059669', 12, 0.25] }
const centroid = feature => {
  const ring = feature.geometry?.type === 'Polygon' ? feature.geometry.coordinates[0]
    : feature.geometry?.type === 'MultiPolygon' ? feature.geometry.coordinates[0]?.[0] : null
  if (!ring?.length) return null
  const pts = ring.slice(0, -1).length ? ring.slice(0, -1) : ring
  return [pts.reduce((s, p) => s + p[1], 0) / pts.length, pts.reduce((s, p) => s + p[0], 0) / pts.length]
}

export default function Gis() {
  const { auth } = usePage().props
  const isAdmin = auth.user.role === 'ADMIN'
  const [info, setInfo] = useState('Memuat peta…')
  const [query, setQuery] = useState('')
  const [editing, setEditing] = useState(null) // {index, nop, name}
  const [heatmap, setHeatmap] = useState(false)
  const [digitizing, setDigitizing] = useState(false)
  const [digitizeCount, setDigitizeCount] = useState(0)
  const [digitizeForm, setDigitizeForm] = useState({ nama: '', nop: '' })
  const [savingDigitize, setSavingDigitize] = useState(false)
  const mapRef = useRef(null), layerRef = useRef(null), leafletRef = useRef(null)
  const mapObjRef = useRef(null), baseRef = useRef(null), satRef = useRef(null), heatRef = useRef(null)
  const editRef = useRef(null) // {markers:[], layer}
  const digitizeRef = useRef(null) // {points:[[lng,lat]], markers:[], preview}
  const digitizingRef = useRef(false)
  const f = useForm({ file: null })
  const [features, setFeatures] = useState([])
  const [region, setRegion] = useState(null)
  const [detail, setDetail] = useState(null) // wilayah/blok untuk daftar WP belum bayar
  const [wpLoaded, setWpLoaded] = useState(false)
  const regionRef = useRef(null)
  const layers = useNextLayers({ onWpOff: () => {
    digitizingRef.current = false; setDigitizing(false)
    digitizeRef.current?.markers.forEach(m => m.remove()); digitizeRef.current?.preview?.remove(); digitizeRef.current = null
  } })
  const { show } = layers

  useEffect(() => {
    let cancelled = false, map
    Promise.all([import('leaflet'), fetch('/api-peta/wilayah-petugas').then(r => { if (!r.ok) throw new Error(r.status); return r.json() })])
      .then(([mod, data]) => {
        if (cancelled) return
        const L = mod.default; leafletRef.current = L
        map = L.map(mapRef.current, { zoomControl: false, minZoom: 14, maxZoom: 21 }).setView([-7.5744, 112.235], 15)
        mapObjRef.current = map
        baseRef.current = addBaseTileLayer(L, map)
        map.on('click', e => { if (digitizingRef.current) addDigitizePoint(e.latlng) })
        setRegion(data)
        layers.enablePresent(data.geojson?.features)
        const n = data.geojson?.features?.length || 0
        setInfo(n ? `Peta Wilayah tahun ${data.tahun}: heatmap % lunas per Desa/Dusun/RW/RT/Blok. Nyalakan WP untuk bidang per wajib pajak.`
          : 'Batas wilayah (village.json) belum ada. Admin dapat mengunggah GeoJSON batas wilayah.')
      })
      .catch(() => setInfo('Peta belum tersedia atau akses ditolak.'))
    return () => { cancelled = true; map?.remove(); mapObjRef.current = null }
  }, [])

  // Render layer wilayah tiap toggle berubah (urutan & gaya Next.js).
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

  // Bidang WP dimuat saat toggle WP pertama kali dinyalakan (seperti Next.js).
  useEffect(() => {
    const L = leafletRef.current, map = mapObjRef.current
    if (!show.wp) { layerRef.current?.remove(); return }
    if (!L || !map) return
    if (layerRef.current) { layerRef.current.addTo(map); return }
    let cancelled = false
    setInfo('Memuat Bidang WP…')
    fetch('/api-peta/wp').then(r => { if (!r.ok) throw new Error(r.status); return r.json() })
      .then(geo => {
        if (cancelled) return
        geo.features?.forEach((ft, i) => { ft.properties = { ...(ft.properties || {}), _index: i } })
        const layer = L.geoJSON(geo, {
          style: feature => {
            const st = feature.properties?.payment_status
            return { color: BORDERS[st] || '#cbd5e1', weight: 1, fillColor: COLORS[st] || '#94a3b8', fillOpacity: 0.65 }
          },
          onEachFeature: (feature, lyr) => {
            const p = feature.properties || {}
            const canEdit = auth.user.role === 'ADMIN' && feature.geometry?.type === 'Polygon'
            lyr.bindPopup(`<b>${esc(p.name || p.nama_wp || 'Bidang')}</b><br/>NOP: ${esc(p.fullNop || p.nop || '-')}`
              + `<br/>${esc([p.desa && 'Desa ' + p.desa, p.dusun && 'Dusun ' + p.dusun, p.rw && 'RW ' + p.rw, p.rt && 'RT ' + p.rt, p.blok && 'Blok ' + p.blok].filter(Boolean).join(' · ') || '-')}`
              + `<br/>Status: ${esc(p.payment_status || 'TIDAK ADA DATA')}`
              + (canEdit ? `<br/><button data-edit-polygon="${p._index}" class="font-bold text-emerald-700 mt-1">Edit titik poligon</button>` : ''))
            lyr.on('popupopen', e => {
              const btn = e.popup.getElement()?.querySelector('[data-edit-polygon]')
              if (btn) btn.onclick = () => startEdit(lyr)
            })
            lyr.on({
              mouseover: e => e.target.setStyle({ fillOpacity: 0.9, weight: 2 }),
              mouseout: e => e.target.setStyle({ fillOpacity: 0.65, weight: 1 }),
            })
          },
        }).addTo(map)
        layerRef.current = layer; setFeatures(geo.features || []); setWpLoaded(true)
        const n = geo.features?.length || 0
        setInfo(n ? `${n} bidang terpetakan (data privat, hanya petugas).` : 'Belum ada poligon WP. Admin dapat mengunggah GeoJSON.')
      })
      .catch(() => setInfo('Bidang WP belum tersedia atau akses ditolak.'))
    return () => { cancelled = true }
  }, [show.wp, region])

  // Toggle satelit dari panel layer (seperti Next.js).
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

  // Heatmap sederhana: lingkaran lunak di centroid tiap bidang, warna/ukuran
  // menurut status bayar. Layer terpisah, tidak mengubah layer bidang.
  useEffect(() => {
    const L = leafletRef.current, map = mapObjRef.current
    heatRef.current?.remove(); heatRef.current = null
    if (!heatmap || !L || !map || !features.length) return
    const group = L.layerGroup()
    for (const ft of features) {
      const c = centroid(ft); if (!c) continue
      const [color, radius, opacity] = HEAT[ft.properties?.payment_status] || ['#2563eb', 14, 0.3]
      L.circleMarker(c, { radius, color, weight: 0, fillColor: color, fillOpacity: opacity, interactive: false }).addTo(group)
    }
    group.addTo(map); heatRef.current = group
    return () => { group.remove(); if (heatRef.current === group) heatRef.current = null }
  }, [heatmap, features])

  // Edit titik cincin luar Polygon: penanda bisa digeser, simpan ke server (ADMIN).
  const startEdit = lyr => {
    const L = leafletRef.current; if (!L) return
    cancelEdit(); cancelDigitize()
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

  // Digitasi poligon baru (ADMIN): klik peta menambah titik, simpan ke
  // POST /peta/digitasi { nama, name, nama_wp, nop, geometry, coordinates }.
  const redrawDigitize = () => {
    const L = leafletRef.current, map = mapObjRef.current, d = digitizeRef.current
    if (!L || !map || !d) return
    d.preview?.remove()
    const latlngs = d.points.map(([lng, lat]) => [lat, lng])
    d.preview = (latlngs.length >= 3
      ? L.polygon(latlngs, { color: '#2563eb', weight: 2, dashArray: '6 4', fillColor: '#2563eb', fillOpacity: 0.2 })
      : L.polyline(latlngs, { color: '#2563eb', weight: 2, dashArray: '6 4' })).addTo(map)
    setDigitizeCount(d.points.length)
  }
  const addDigitizePoint = latlng => {
    const L = leafletRef.current, map = mapObjRef.current
    if (!L || !map || !digitizeRef.current) return
    digitizeRef.current.points.push([latlng.lng, latlng.lat])
    digitizeRef.current.markers.push(L.marker(latlng, {
      icon: L.divIcon({ className: '', html: '<div style="width:14px;height:14px;border-radius:50%;background:#2563eb;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4)"></div>', iconSize: [14, 14], iconAnchor: [7, 7] }),
    }).addTo(map))
    redrawDigitize()
  }
  const startDigitize = () => {
    if (!mapObjRef.current) { setInfo('Peta belum siap untuk digitasi.'); return }
    cancelEdit(); cancelDigitize()
    digitizeRef.current = { points: [], markers: [], preview: null }
    digitizingRef.current = true; setDigitizing(true); setDigitizeCount(0)
    mapObjRef.current.closePopup()
    setInfo('Mode digitasi: klik peta untuk menambah titik poligon baru (minimal 3 titik).')
  }
  const cancelDigitize = () => {
    digitizeRef.current?.markers.forEach(m => m.remove())
    digitizeRef.current?.preview?.remove()
    digitizeRef.current = null; digitizingRef.current = false
    setDigitizing(false); setDigitizeCount(0)
  }
  const undoDigitizePoint = () => {
    const d = digitizeRef.current; if (!d?.points.length) return
    d.points.pop(); d.markers.pop()?.remove(); redrawDigitize()
  }
  const saveDigitize = () => {
    const pts = digitizeRef.current?.points || []
    if (pts.length < 3) { setInfo('Poligon baru minimal 3 titik.'); return }
    const ring = [...pts, pts[0]]
    const nama = digitizeForm.nama.trim()
    setSavingDigitize(true)
    router.post('/peta/digitasi', {
      nama, name: nama, nama_wp: nama, nop: digitizeForm.nop.trim(),
      geometry: { type: 'Polygon', coordinates: [ring] }, coordinates: [ring],
    }, {
      preserveScroll: true,
      onSuccess: () => { cancelDigitize(); setDigitizeForm({ nama: '', nop: '' }); router.get('/peta', {}, { preserveState: false }) },
      onError: errors => setInfo('Digitasi gagal disimpan: ' + (Object.values(errors)[0] || 'periksa isian.')),
      onFinish: () => setSavingDigitize(false),
    })
  }

  const search = e => {
    e.preventDefault()
    const q = query.trim().toLowerCase(); if (!q) return
    if (!layerRef.current) { layers.setWp(true); setInfo('Memuat Bidang WP… klik Cari lagi setelah bidang tampil.'); return }
    let found = null
    ;(layerRef.current._allLayers || []).forEach(lyr => {
      const p = lyr.feature?.properties || {}
      const hay = `${p.name || ''} ${p.nama_wp || ''} ${p.fullNop || ''} ${p.nop || ''}`.toLowerCase()
      if (!found && hay.includes(q)) found = lyr
    })
    if (found) { if (!layerRef.current.hasLayer(found)) layerRef.current.addLayer(found); found._map?.fitBounds(found.getBounds(), { maxZoom: 18 }); found.openPopup() }
    else setInfo(`Tidak ketemu: ${query}`)
  }

  const chip = on => `min-h-11 px-3 py-1.5 rounded-full text-xs font-semibold border transition ${on
    ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-white text-slate-600 border-slate-400'}`

  return <Layout title="Peta GIS (Privat)"><Head title="GIS" />
    <div className="card p-4 sm:p-6">
      <div className="flex flex-wrap items-center gap-3 mb-3">
        <p className="font-semibold w-full sm:w-auto sm:mr-auto">{info}</p>
        <form onSubmit={search} className="flex gap-2 w-full sm:w-auto min-w-0">
          <input aria-label="Cari nama atau NOP di peta" className="input flex-1 min-w-0 sm:!w-56" placeholder="Cari nama / NOP" value={query} onChange={e => setQuery(e.target.value)} />
          <button className="btn">Cari</button>
        </form>
      </div>
      <div className="flex flex-wrap items-center gap-2 mb-3" aria-label="Tampilan peta">
        <button className={chip(heatmap)} aria-pressed={heatmap} onClick={() => setHeatmap(v => !v)}>Heatmap tunggakan</button>
        <span className="flex flex-wrap gap-2 sm:ml-auto">
          <a className="btn btn-light !min-h-11" href="/peta/export-gpx">Export GPX</a>
          <Link className="btn btn-light !min-h-11" href="/laporan-gis">Laporan GIS</Link>
        </span>
      </div>
      {show.wp && <div className="flex flex-wrap gap-4 text-sm mb-3">
        {Object.entries(COLORS).map(([k, c]) => <span key={k} className="flex items-center gap-1.5">
          <span className="inline-block w-3.5 h-3.5 rounded" style={{ background: c }} />{k.replace('_', ' ')}</span>)}
        <span className="flex items-center gap-1.5"><span className="inline-block w-3.5 h-3.5 rounded" style={{ background: '#94a3b8' }} />Tidak ada data</span>
        {heatmap && <span className="text-slate-500">Heatmap: lingkaran merah besar = belum lunas, hijau kecil = lunas.</span>}
      </div>}
      {editing && <div className="flex flex-wrap items-center gap-3 mb-3 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">
        <span className="font-semibold mr-auto">Mengedit: {editing.name} ({editing.nop || '-'})</span>
        <button className="btn btn-green" onClick={saveEdit}>Simpan Poligon</button>
        <button className="btn" onClick={() => { cancelEdit(); setInfo('Edit dibatalkan; muat ulang halaman untuk bentuk semula.') }}>Batal</button>
      </div>}
      {digitizing && <div className="flex flex-wrap items-end gap-3 mb-3 bg-blue-50 border border-blue-200 rounded-xl px-4 py-3">
        <span className="font-semibold w-full sm:w-auto sm:mr-auto">Digitasi poligon baru: {digitizeCount} titik
          <span className="block text-xs font-normal text-slate-600">Klik peta untuk menambah titik. Isi nama/NOP bila sudah diketahui.</span></span>
        <label className="text-sm font-semibold flex-1 min-w-40">Nama WP
          <input aria-label="Nama WP poligon baru" className="input mt-1" value={digitizeForm.nama}
            onChange={e => setDigitizeForm({ ...digitizeForm, nama: e.target.value })} placeholder="Nama pemilik" /></label>
        <label className="text-sm font-semibold flex-1 min-w-40">NOP
          <input aria-label="NOP poligon baru" className="input mt-1" value={digitizeForm.nop}
            onChange={e => setDigitizeForm({ ...digitizeForm, nop: e.target.value })} placeholder="NOP (opsional)" /></label>
        <button className="btn btn-light" onClick={undoDigitizePoint} disabled={!digitizeCount}>Hapus Titik Terakhir</button>
        <button className="btn btn-green" onClick={saveDigitize} disabled={digitizeCount < 3 || savingDigitize}>
          {savingDigitize ? 'Menyimpan…' : 'Simpan Poligon Baru'}</button>
        <button className="btn" onClick={() => { cancelDigitize(); setInfo('Digitasi dibatalkan.') }}>Batal</button>
      </div>}
      <div className="relative w-full rounded-xl border border-slate-200 overflow-hidden" style={{ height: 'min(62dvh, 620px)', minHeight: 340 }}>
        <div ref={mapRef} className="absolute inset-0 z-0" />
        <NextLayerPanel layers={layers}
          onZoom={d => d > 0 ? mapObjRef.current?.zoomIn() : mapObjRef.current?.zoomOut()}
          digitize={isAdmin ? { active: digitizing, onToggle: () => digitizing ? cancelDigitize() : startDigitize() } : null} />
        <NextMapLegend />
      </div>
      {detail && <RegionUnpaidDialog region={detail} endpoint="/api-peta/belum-bayar-petugas" onClose={() => setDetail(null)} />}
      <p className="text-sm text-slate-600 mt-3">DS Desa · DN Dusun · RW · RT · ikon peta = Blok PBB · WP = bidang per wajib pajak (petugas saja). Peta dasar OpenStreetMap, satelit Esri World Imagery.</p>
      {isAdmin && <form onSubmit={e => { e.preventDefault(); f.post('/peta/upload') }} className="flex gap-3 flex-wrap items-center mt-3">
        <input type="file" accept=".json,.geojson" onChange={e => f.setData('file', e.target.files[0])} />
        <button className="btn btn-green" disabled={!f.data.file}>Unggah GeoJSON (bidang WP / batas wilayah)</button></form>}
    </div></Layout>
}
