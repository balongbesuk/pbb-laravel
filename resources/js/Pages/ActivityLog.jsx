import Layout from '../Layout'
import { Head } from '@inertiajs/react'
export default function ActivityLog({rows}){
 return <Layout title="Log Aktivitas"><Head title="Log"/>
 <div className="card overflow-x-auto"><table className="table"><thead><tr><th>Waktu</th><th>Aksi</th><th>Objek</th><th>Keterangan</th><th>Petugas</th></tr></thead>
 <tbody>{rows.data.map(l=><tr key={l.id}><td className="whitespace-nowrap">{new Date(l.created_at).toLocaleString('id-ID')}</td>
 <td>{l.action}</td><td>{l.entity_label}</td><td>{l.details}</td><td>{l.actor?.name}</td></tr>)}{!rows.data.length&&<tr><td colSpan="5" className="text-center py-10 text-slate-500">Belum ada aktivitas tercatat.</td></tr>}</tbody></table></div></Layout>
}
