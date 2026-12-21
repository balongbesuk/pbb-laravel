import Layout from '../Layout'
import { Head, router } from '@inertiajs/react'
export default function Transfers({rows}){
 return <Layout title="Transfer Antarpetugas"><Head title="Transfer"/>
 <div className="card overflow-x-auto"><table className="table"><thead><tr><th>Wajib Pajak</th><th>Dari</th><th>Ke</th><th>Status</th><th>Aksi</th></tr></thead>
 <tbody>{rows.data.map(t=><tr key={t.id}><td>{t.tax?.nama_wp}<div className="text-xs text-slate-500">{t.tax?.nop}</div></td>
 <td>{t.sender?.name}</td><td>{t.receiver?.name}</td><td>{t.status}</td>
 <td>{t.status==='PENDING'&&<span className="flex gap-2">
  <button className="btn btn-green" onClick={()=>router.post(`/transfer/${t.id}/respons`,{status:'ACCEPTED'})}>Terima</button>
  <button className="btn btn-red" onClick={()=>router.post(`/transfer/${t.id}/respons`,{status:'REJECTED'})}>Tolak</button></span>}</td></tr>)}{!rows.data.length&&<tr><td colSpan="5" className="text-center py-10 text-slate-500">Belum ada transfer antarpetugas.</td></tr>}</tbody></table></div></Layout>
}
