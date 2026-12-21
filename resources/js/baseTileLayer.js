// Peta dasar OpenStreetMap sesuai kebijakan tile OSMF: atribusi terlihat dan
// browser wajib mengirim Referer. Header global aplikasi
// `Referrer-Policy: same-origin` menahan Referer ke situs lain, jadi tile
// kena 403 "Referer is required". Opsi referrerPolicy di sini menimpa
// kebijakan halaman khusus request tile saja: yang terkirim hanya origin
// (mis. https://pbb-laravel.galaxynet.my.id/), tanpa path/query.
export function addBaseTileLayer(L, map) {
  return L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    referrerPolicy: 'strict-origin-when-cross-origin',
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
  }).addTo(map)
}

// Citra satelit Esri World Imagery (toggle satelit seperti Next.js).
export function addSatelliteTileLayer(L, map) {
  return L.tileLayer(
    'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    { maxZoom: 19, referrerPolicy: 'strict-origin-when-cross-origin',
      attribution: 'Tiles &copy; Esri — Source: Esri, Maxar, Earthstar Geographics' }).addTo(map)
}
