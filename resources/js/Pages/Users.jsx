import Layout from '../Layout'
import { Head, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
const empty={name:'',username:'',email:'',phone_number:'',role:'PENARIK',dusun:'',rt:'',rw:'',password:''}
export default function Users({users}){
 const {errors}=usePage().props; const [editing,setEditing]=useState(null); const form=useForm(empty)
 const open=u=>{setEditing(u||{});form.setData(u?{...empty,...u,password:''}:empty)}
 const save=e=>{e.preventDefault();editing.id?form.put('/pengguna/'+editing.id,{onSuccess:()=>setEditing(null)}):form.post('/pengguna',{onSuccess:()=>setEditing(null)})}
 return <Layout title="Pengguna"><Head title="Pengguna"/>
 <button className="btn btn-green mb-4" onClick={()=>open(null)}>+ Tambah Pengguna</button>
 <div className="card overflow-x-auto"><table className="w-full min-w-[820px]"><thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Wilayah</th><th>Kontak</th><th>Aksi</th></tr></thead>
 <tbody>{users.map(u=><tr key={u.id}><td><b>{u.name}</b>{u.must_change_password&&<div className="text-xs text-amber-700 font-bold">wajib ganti password</div>}</td>
 <td>{u.username}</td><td><span className="badge bg-[#0A192F] text-white">{u.role}</span></td><td>{u.dusun||'-'} RT {u.rt||'-'} RW {u.rw||'-'}</td>
 <td>{u.phone_number||u.email||'-'}</td><td><div className="flex gap-1">
 <button className="btn btn-light !px-3 text-sm" onClick={()=>open(u)}>Edit</button>
 <button className="btn btn-red !px-3 text-sm" onClick={()=>confirm('Hapus pengguna ini?')&&router.delete('/pengguna/'+u.id)}>Hapus</button></div></td></tr>)}{!users.length&&<tr><td colSpan="6" className="text-center py-10 text-slate-500">Belum ada pengguna.</td></tr>}</tbody></table></div>
 {editing&&<div role="dialog" aria-modal="true" aria-label="Form pengguna" className="fixed inset-0 bg-black/60 z-50 overflow-y-auto p-4" onClick={e=>e.target===e.currentTarget&&setEditing(null)}><form onSubmit={save} className="bg-white rounded-2xl shadow-md max-w-2xl mx-auto p-6 space-y-3">
  <h2 className="text-xl font-black">{editing.id?'Edit':'Tambah'} Pengguna</h2><div className="grid sm:grid-cols-2 gap-3">
  {[['name','Nama'],['username','Username'],['email','Email'],['phone_number','No HP'],['dusun','Dusun'],['rt','RT'],['rw','RW'],['password',editing.id?'Password baru (kosongkan bila tetap)':'Password min 12']].map(([k,l])=>
  <label key={k} className="text-sm font-bold">{l}<input type={k==='password'?'password':'text'} className="input mt-1" value={form.data[k]||''} onChange={e=>form.setData(k,e.target.value)} required={['name','username'].includes(k)||(!editing.id&&k==='password')}/></label>)}
  <label className="text-sm font-bold">Peran<select className="input mt-1" value={form.data.role} onChange={e=>form.setData('role',e.target.value)}>
   <option>ADMIN</option><option>PENARIK</option><option>PENGGUNA</option></select></label></div>
  {Object.values(errors).map((e,i)=><p key={i} className="text-rose-600 text-sm font-semibold">{e}</p>)}
  <div className="flex gap-2 justify-end"><button type="button" className="btn btn-light" onClick={()=>setEditing(null)}>Batal</button><button className="btn btn-green">Simpan</button></div>
 </form></div>}</Layout>
}
