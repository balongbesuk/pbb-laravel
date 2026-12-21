import Layout from '../Layout'
import { Head, useForm } from '@inertiajs/react'
export default function Backup({files}){
 const form=useForm({file:null})
 return <Layout title="Backup & Restore"><Head title="Backup"/>
 <div className="grid lg:grid-cols-2 gap-6">
  <section className="card p-6"><h2 className="font-extrabold text-lg">Backup Utuh</h2>
   <p className="text-sm text-slate-600 my-3">ZIP berisi snapshot database SQLite konsisten, manifest checksum, dan template env tanpa rahasia.</p>
   <a href="/backup/unduh" className="btn btn-green">Unduh Backup</a>
   <div className="mt-5 space-y-2">{files.map(f=><div key={f.name} className="flex flex-wrap justify-between gap-2 text-sm border-b pb-2"><span className="break-all">{f.name}</span><span className="text-slate-500">{Math.round(f.size/1024)} KB · {f.time}</span></div>)}</div></section>
  <form onSubmit={e=>{e.preventDefault();if(confirm('Restore akan mengganti database sekarang. Lanjut?'))form.post('/backup/restore')}} className="card p-6">
   <h2 className="font-extrabold text-lg">Restore</h2>
   <p className="text-sm text-slate-600 my-3">ZIP Laravel maupun Backup Utuh Next.js (manifest + dev.db) diterima. Checksum dan integritas dicek, backup keselamatan dibuat, lalu data diganti. Sesudah impor Next.js login ulang dengan akun dari backup.</p>
   <input type="file" accept=".zip" onChange={e=>form.setData('file',e.target.files[0])} className="mb-4"/>
   <button className="btn btn-red" disabled={!form.data.file||form.processing}>Restore Database</button></form>
 </div></Layout>
}
