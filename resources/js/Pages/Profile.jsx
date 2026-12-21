import Layout from '../Layout'
import { Head, router, useForm, usePage } from '@inertiajs/react'
function UploadGambar({judul,keterangan,url,ada,src,hapusUrl,accept}){
 const form=useForm({file:null})
 const {errors}=usePage().props
 return <div className="card p-5 space-y-3">
  <h2 className="font-extrabold">{judul}</h2><p className="text-sm text-slate-600">{keterangan}</p>
  {ada&&<img src={src} alt={judul} width={256} height={128} className="max-h-32 w-auto rounded-xl border border-slate-300 bg-white p-1"/>}
  <form onSubmit={e=>{e.preventDefault();form.post(url,{forceFormData:true,onSuccess:()=>form.reset()})}}
   className="flex flex-wrap gap-3 items-center">
   <label className="text-sm font-bold">Pilih file<input type="file" className="block mt-1 font-normal" accept={accept} onChange={e=>form.setData('file',e.target.files[0])}/></label>
   <button className="btn btn-green" disabled={!form.data.file||form.processing}>Unggah</button>
   {ada&&<button type="button" className="btn btn-red"
     onClick={()=>confirm(`Hapus ${judul.toLowerCase()}?`)&&router.delete(hapusUrl)}>Hapus</button>}
  </form>
  {errors.file&&<p className="text-rose-600 text-sm font-semibold">{errors.file}</p>}
 </div>
}
export default function Profile({profile}){
 const {errors}=usePage().props
 const form=useForm({name:profile.name||'',phone_number:profile.phone_number||''})
 const pw=useForm({current_password:'',password:'',password_confirmation:''})
 return <Layout title="Profil Saya"><Head title="Profil"/>
  <div className="grid lg:grid-cols-2 gap-4 items-start">
   <form onSubmit={e=>{e.preventDefault();form.put('/profil',{preserveScroll:true})}} className="card p-5 space-y-3">
    <h2 className="font-extrabold">Data Diri</h2>
    <p className="text-sm text-slate-600">Username <b>{profile.username}</b> · {profile.role}
     {[profile.dusun,profile.rt&&'RT '+profile.rt,profile.rw&&'RW '+profile.rw].filter(Boolean).length
       ?' · '+[profile.dusun,profile.rt&&'RT '+profile.rt,profile.rw&&'RW '+profile.rw].filter(Boolean).join(' '):''}</p>
    <label className="text-sm font-bold block">Nama<input className="input mt-1" value={form.data.name}
      onChange={e=>form.setData('name',e.target.value)} required/></label>
    <label className="text-sm font-bold block">Nomor Telepon / WA<input className="input mt-1" value={form.data.phone_number}
      onChange={e=>form.setData('phone_number',e.target.value)} placeholder="08…"/></label>
    {errors.name&&<p className="text-rose-600 text-sm font-semibold">{errors.name}</p>}
    <button className="btn btn-green" disabled={form.processing}>Simpan Profil</button>
   </form>
   <form onSubmit={e=>{e.preventDefault();pw.post('/profil/password',{preserveScroll:true,onSuccess:()=>pw.reset()})}} className="card p-5 space-y-3">
    <h2 className="font-extrabold">Ganti Password</h2>
    {[['current_password','Password Lama'],['password','Password Baru (min 12)'],['password_confirmation','Ulangi Password Baru']].map(([k,l])=>
     <label key={k} className="text-sm font-bold block">{l}<input className="input mt-1" type="password"
       value={pw.data[k]} onChange={e=>pw.setData(k,e.target.value)} required/></label>)}
    {errors.password&&<p className="text-rose-600 text-sm font-semibold">{errors.password}</p>}
    <button className="btn" disabled={pw.processing}>Ganti Password</button>
   </form>
   <UploadGambar judul="Avatar" keterangan="Foto profil (JPG/PNG/WebP, maks 2 MB). Tersimpan privat, hanya tampil untuk pengguna login."
     url="/profil/avatar" hapusUrl="/profil/avatar" ada={profile.has_avatar} src={`/avatar/${profile.id}`}
     accept="image/jpeg,image/png,image/webp"/>
   <UploadGambar judul="Tanda Tangan" keterangan="Gambar tanda tangan (PNG/JPG/WebP, maks 1 MB; PNG transparan paling bagus). Tersimpan privat dan tampil di kwitansi pembayaran wilayah Anda."
     url="/profil/tanda-tangan" hapusUrl="/profil/tanda-tangan" ada={profile.has_signature} src={`/tanda-tangan/${profile.id}`}
     accept="image/png,image/jpeg,image/webp"/>
  </div>
 </Layout>
}
