import Layout from '../Layout'
import { Head, useForm, usePage } from '@inertiajs/react'
export default function ChangePassword(){
 const {errors}=usePage().props
 const form=useForm({current_password:'',password:'',password_confirmation:''})
 return <Layout title="Ganti Password"><Head title="Ganti Password"/>
 <form onSubmit={e=>{e.preventDefault();form.post('/ganti-password')}} className="card p-6 max-w-lg space-y-4">
  <p className="text-sm text-slate-600">Password awal wajib diganti. Minimal 12 karakter.</p>
  {[['current_password','Password lama'],['password','Password baru'],['password_confirmation','Ulangi password baru']].map(([k,l])=>
   <label key={k} className="block font-bold text-sm">{l}<input type="password" className="input mt-1" value={form.data[k]} onChange={e=>form.setData(k,e.target.value)} required/></label>)}
  {Object.values(errors).map((e,i)=><p key={i} className="text-rose-600 text-sm font-semibold">{e}</p>)}
  <button className="btn btn-green" disabled={form.processing}>Simpan Password</button>
 </form></Layout>
}
