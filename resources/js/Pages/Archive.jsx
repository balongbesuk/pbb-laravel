import Layout from '../Layout'
import { Head, useForm, usePage, router } from '@inertiajs/react'
import { useState } from 'react'

const BADGE = {
  TEXT_EXTRACTED: ['Teks PDF terbaca', 'bg-emerald-100 text-emerald-800'],
  NO_TEXT_LAYER: ['Tanpa lapisan teks', 'bg-amber-100 text-amber-800'],
  // status lama sebelum jalur OCR diganti parse PDF
  OCR_EXTRACTED: ['Teks terbaca', 'bg-emerald-100 text-emerald-800'],
  OCR_UNAVAILABLE: ['Tanpa lapisan teks', 'bg-amber-100 text-amber-800'],
  OCR_EMPTY: ['Tanpa lapisan teks', 'bg-amber-100 text-amber-800'],
  NEEDS_OCR: ['Tanpa lapisan teks', 'bg-amber-100 text-amber-800'],
}

function Preview({ a }) {
  const [nop, setNop] = useState(a.nop || a.detected_nop || '')
  const [tahun, setTahun] = useState(a.tahun || a.detected_tahun || '')
  const [nama, setNama] = useState(a.nama_wp || a.detected_nama || '')
  const [alamat, setAlamat] = useState(a.alamat || a.detected_alamat || '')
  const [nominal, setNominal] = useState(a.nominal ?? a.detected_nominal ?? '')
  const text = a.extracted_text || a.ocr_text
  return <div className="bg-slate-50 border border-slate-200 rounded-xl p-4 my-2">
    <p className="font-bold mb-1">Pratinjau koreksi: hasil deteksi belum tersimpan</p>
    <p className="text-sm text-slate-600 mb-2">Periksa teks terbaca, betulkan NOP/tahun bila salah baca, lalu simpan. Hanya metadata arsip yang berubah, data pajak tidak disentuh.</p>
    {text
      ? <pre className="text-xs whitespace-pre-wrap bg-white border border-slate-200 rounded-lg p-3 max-h-40 overflow-auto mb-3">{text}</pre>
      : <p className="text-sm text-slate-600 mb-3">Tidak ada lapisan teks (foto/hasil pindai). Unggah PDF asli atau isi manual di bawah, tidak ditebak.</p>}
    <form onSubmit={e => { e.preventDefault(); router.post(`/arsip/${a.id}/konfirmasi`, { nop, tahun, nama, alamat, nominal: nominal === '' ? null : Number(nominal) }) }} className="flex gap-3 flex-wrap items-end">
      <label className="block text-sm font-bold w-full sm:w-56">NOP 18 digit<input className="input mt-1" placeholder="18 digit NOP" value={nop} onChange={e => setNop(e.target.value)} required /></label>
      <label className="block text-sm font-bold w-32">Tahun<input className="input mt-1" placeholder="Tahun pajak" type="number" value={tahun} onChange={e => setTahun(e.target.value)} required /></label>
      <label className="block text-sm font-bold w-full sm:w-52">Nama wajib pajak<input className="input mt-1" placeholder="Nama WP" value={nama} onChange={e => setNama(e.target.value)} /></label>
      <label className="block text-sm font-bold flex-1 min-w-48">Alamat objek<input className="input mt-1" placeholder="Alamat objek pajak" value={alamat} onChange={e => setAlamat(e.target.value)} /></label>
      <label className="block text-sm font-bold w-36">Nominal<input className="input mt-1" placeholder="Nominal (Rp)" type="number" value={nominal} onChange={e => setNominal(e.target.value)} /></label>
      <button className="btn btn-green">Simpan Koreksi</button>
    </form>
  </div>
}

export default function Archive({ rows }) {
  const { auth } = usePage().props
  const f = useForm({ file: null, nop: '', tahun: '' })
  const bulk = useForm({ files: [] })
  const [open, setOpen] = useState(null)
  const admin = auth.user.role === 'ADMIN'
  return <Layout title="Arsip E-SPPT"><Head title="Arsip" />
    {admin && <form onSubmit={e => { e.preventDefault(); f.post('/arsip') }} className="card p-5 mb-5 flex gap-3 flex-wrap items-end">
      <label className="block text-sm font-bold w-full sm:w-auto">File arsip<input type="file" className="block mt-1 max-w-full" accept=".pdf,.jpg,.jpeg,.png" onChange={e => f.setData('file', e.target.files[0])} /></label>
      <label className="block text-sm font-bold w-full sm:w-56">NOP arsip (opsional)<input className="input mt-1" placeholder="NOP bila diketahui" onChange={e => f.setData('nop', e.target.value)} /></label>
      <label className="block text-sm font-bold w-full sm:w-36">Tahun arsip (opsional)<input className="input mt-1" placeholder="Tahun pajak" type="number" onChange={e => f.setData('tahun', e.target.value)} /></label>
      <button className="btn btn-green" disabled={!f.data.file}>Unggah Arsip</button></form>}
    {admin && <form onSubmit={e => { e.preventDefault(); bulk.post('/arsip-massal') }} className="card p-5 mb-5 flex gap-3 flex-wrap items-end">
      <label className="block text-sm font-bold w-full sm:w-auto">Impor massal (PDF/ZIP)<input type="file" className="block mt-1 max-w-full" multiple accept=".pdf,.zip" onChange={e => bulk.setData('files', [...e.target.files])} /></label>
      <button className="btn btn-green" disabled={!bulk.data.files.length || bulk.processing}>Impor PDF/ZIP</button>
      <span className="text-sm text-slate-500">Banyak PDF SPPT sekaligus atau satu ZIP; duplikat dilewati, hasil parse jadi draf pratinjau.</span></form>}
    <div className="card overflow-x-auto"><table className="table"><thead><tr><th>File</th><th>NOP</th><th>Tahun</th><th>Ukuran</th><th>Parse PDF</th><th></th></tr></thead>
      <tbody>{rows.data.map(a => {
        const [label, cls] = BADGE[a.scan_status] || BADGE.NO_TEXT_LAYER
        return <>
          <tr key={a.id}><td className="break-all">{a.nama_file}</td><td className="whitespace-nowrap">{a.nop || '-'}</td><td>{a.tahun || '-'}</td><td>{Math.round(a.size / 1024)} KB</td>
            <td><span className={`badge ${cls}`}>{label}</span>
              {a.review_status !== 'CONFIRMED' && <span className="badge bg-amber-100 text-amber-800 ml-1">Menunggu koreksi</span>}
              {a.detected_nop && <div className="text-xs text-slate-600 mt-1">Terdeteksi: {a.detected_nop}{a.detected_tahun ? ` · ${a.detected_tahun}` : ''}{a.detected_nama ? ` · ${a.detected_nama}` : ''}{a.detected_nominal ? ` · Rp${Number(a.detected_nominal).toLocaleString('id-ID')}` : ''}</div>}</td>
            <td className="whitespace-nowrap"><a className="action-link text-emerald-700" href={`/arsip/${a.id}/unduh`}>Unduh</a>
              {admin && <button className="action-link text-slate-700" onClick={() => setOpen(open === a.id ? null : a.id)}>Pratinjau</button>}
              {admin && <button className="action-link text-blue-700" onClick={() => router.post(`/arsip/${a.id}/pindai-ulang`)}>Parse Ulang</button>}
              {admin && <button className="action-link text-rose-700" onClick={() => confirm('Hapus arsip?') && router.delete(`/arsip/${a.id}`)}>Hapus</button>}</td></tr>
          {admin && open === a.id && <tr key={`${a.id}-preview`}><td colSpan={6}><Preview a={a} /></td></tr>}
        </>
      })}{!rows.data.length&&<tr><td colSpan="6" className="text-center py-10 text-slate-500">Belum ada arsip E-SPPT.</td></tr>}</tbody></table></div></Layout>
}
