import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { Landmark } from 'lucide-react'
export default function Login(){
 const {village,errors}=usePage().props
 const form=useForm({username:'',password:'',remember:false})
 return <div className="min-h-screen bg-[#050B14] text-white flex items-center justify-center p-4"><Head title="Login"/>
 <form onSubmit={e=>{e.preventDefault();form.post('/login')}} className="w-full max-w-md rounded-3xl bg-[#0A192F] border border-white/10 p-7 space-y-4 shadow-2xl">
  <div className="text-center"><div className="inline-flex bg-emerald-500 rounded-2xl p-3"><Landmark size={30}/></div>
  <h1 className="text-2xl font-black mt-3">PBB Manager</h1><p className="text-sm text-blue-200/70">Desa {village?.nama_desa} · Login Admin / Petugas</p></div>
  <label className="block text-sm font-bold">Username<input className="input mt-1 text-slate-900" value={form.data.username} onChange={e=>form.setData('username',e.target.value)} autoComplete="username" required/></label>
  <label className="block text-sm font-bold">Password<input type="password" className="input mt-1 text-slate-900" value={form.data.password} onChange={e=>form.setData('password',e.target.value)} autoComplete="current-password" required/></label>
  {errors.username&&<p className="text-rose-400 text-sm font-semibold">{errors.username}</p>}
  <label className="flex gap-2 text-sm"><input type="checkbox" checked={form.data.remember} onChange={e=>form.setData('remember',e.target.checked)}/>Ingat saya</label>
  <button className="btn btn-green w-full" disabled={form.processing}>{form.processing?'Masuk…':'Masuk'}</button>
  <Link href="/" className="block text-center text-sm text-blue-300">← Portal warga</Link>
 </form></div>
}
