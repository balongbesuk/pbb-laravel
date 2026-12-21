import { Head, useForm, usePage } from '@inertiajs/react'
export default function Form({village}){
 const {flash}=usePage().props
 const f=useForm({type:'SPOP',nop:'',nama_pemohon:'',alamat:'',telepon:'',keterangan:'',data:{nama_baru:''}})
 return <div className="min-h-screen bg-[#0A192F] p-4"><Head title="Pengajuan SPOP/LSPOP"/>
 <form onSubmit={e=>{e.preventDefault();f.post('/pengajuan')}} className="card max-w-xl mx-auto p-6 space-y-3 mt-8">
  <h1 className="text-2xl font-black">Pengajuan SPOP / LSPOP / Mutasi</h1>
  <p className="text-sm text-slate-600">Desa {village?.nama_desa}. Isi formulir, simpan kode pengajuan yang muncul.</p>
  {flash?.success&&<div className="rounded-xl bg-emerald-50 border border-emerald-200 p-3 font-semibold">{flash.success}</div>}
  <select className="input" value={f.data.type} onChange={e=>f.setData('type',e.target.value)}>
   <option value="SPOP">SPOP (pendaftaran objek baru)</option><option value="LSPOP">LSPOP (lampiran)</option><option value="MUTASI">Mutasi (balik nama)</option></select>
  <input className="input" placeholder="NOP (bila ada)" value={f.data.nop} onChange={e=>f.setData('nop',e.target.value)}/>
  <input className="input" placeholder="Nama pemohon *" required value={f.data.nama_pemohon} onChange={e=>f.setData('nama_pemohon',e.target.value)}/>
  {f.data.type==='MUTASI'&&<input className="input" placeholder="Nama pemilik baru" value={f.data.data.nama_baru} onChange={e=>f.setData('data',{nama_baru:e.target.value})}/>}
  <input className="input" placeholder="Alamat" value={f.data.alamat} onChange={e=>f.setData('alamat',e.target.value)}/>
  <input className="input" placeholder="No. telepon/WA" value={f.data.telepon} onChange={e=>f.setData('telepon',e.target.value)}/>
  <textarea className="input" placeholder="Keterangan" value={f.data.keterangan} onChange={e=>f.setData('keterangan',e.target.value)}/>
  <button className="btn btn-green w-full" disabled={f.processing}>Kirim Pengajuan</button>
  <a href="/" className="block text-center text-sm font-semibold">← Kembali ke portal</a>
 </form></div>
}
