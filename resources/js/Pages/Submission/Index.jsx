import Layout from '../../Layout'
import { Head, router } from '@inertiajs/react'
export default function Index({rows}){
 return <Layout title="Pengajuan Masuk"><Head title="Pengajuan"/>
 <div className="card overflow-x-auto"><table className="table"><thead><tr><th>Kode</th><th>Jenis</th><th>Pemohon</th><th>NOP</th><th>Status</th><th>Aksi</th></tr></thead>
 <tbody>{rows.data.map(s=><tr key={s.id}><td>{s.code}</td><td>{s.type}</td><td>{s.nama_pemohon}<div className="text-xs text-slate-500">{s.keterangan}</div>
 {s.type==='PECAH'&&s.data?.bidang&&<div className="text-xs mt-1">Dasar: {s.data.dasar}<ul className="list-disc ml-4">{s.data.bidang.map((b,i)=><li key={i}>{b.nama_wp} — tanah {b.luas_tanah} m²{b.luas_bangunan?`, bangunan ${b.luas_bangunan} m²`:''}{b.alamat?` (${b.alamat})`:''}</li>)}</ul></div>}</td><td>{s.nop}</td><td>{s.status}</td>
 <td><select aria-label="Ubah status pengajuan" className="input !w-40" defaultValue={s.status} onChange={e=>router.post(`/pengajuan-masuk/${s.id}`,{status:e.target.value})}>
  {['DIAJUKAN','DIPROSES','SELESAI','DITOLAK'].map(x=><option key={x}>{x}</option>)}</select> <a className="btn btn-light" href={`/pengajuan-masuk/${s.id}/docx`}>DOCX</a></td></tr>)}{!rows.data.length&&<tr><td colSpan="6" className="text-center py-10 text-slate-500">Belum ada pengajuan masuk.</td></tr>}</tbody></table></div></Layout>
}
