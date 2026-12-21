import { Head, useForm, usePage } from '@inertiajs/react'
const bidangKosong=()=>({nama_wp:'',alamat:'',luas_tanah:'',luas_bangunan:''})
export default function Form({village,initialType}){
 const {flash,errors}=usePage().props
 const f=useForm({type:initialType||'SPOP',nop:'',nama_pemohon:'',alamat:'',telepon:'',keterangan:'',data:{nama_baru:'',dasar:'JUAL_BELI',bidang:[bidangKosong(),bidangKosong()]}})
 const setBidang=(i,k,v)=>{const b=f.data.data.bidang.map((x,j)=>j===i?{...x,[k]:v}:x);f.setData('data',{...f.data.data,bidang:b})}
 const totalLuas=f.data.data.bidang.reduce((a,b)=>a+(Number(b.luas_tanah)||0),0)
 return <div className="min-h-screen bg-[#0A192F] p-4"><Head title="Pengajuan SPOP/LSPOP"/>
 <form onSubmit={e=>{e.preventDefault();f.post('/pengajuan')}} className="card max-w-xl mx-auto p-6 space-y-3 mt-8">
  <h1 className="text-2xl font-black">Pengajuan SPOP / LSPOP / Mutasi / Pecah SPPT</h1>
  <p className="text-sm text-slate-600">Desa {village?.nama_desa}. Isi formulir, simpan kode pengajuan yang muncul.</p>
  {flash?.success&&<div className="rounded-xl bg-emerald-50 border border-emerald-200 p-3 font-semibold">{flash.success}</div>}
  {Object.values(errors||{}).map((e,i)=><div key={i} className="rounded-xl bg-rose-50 border border-rose-200 p-3 font-semibold text-rose-700">{e}</div>)}
  <label className="block text-sm font-bold">Jenis pengajuan<select className="input mt-1" value={f.data.type} onChange={e=>f.setData('type',e.target.value)}>
   <option value="SPOP">SPOP (pendaftaran objek baru)</option><option value="LSPOP">LSPOP (lampiran)</option><option value="MUTASI">Mutasi (balik nama)</option><option value="PECAH">Pecah SPPT (pemecahan)</option></select></label>
  <label className="block text-sm font-bold">{f.data.type==='PECAH'?'NOP asal yang dipecah *':'NOP (bila ada)'}<input className="input mt-1" placeholder="Misal: 35.17.118..." required={f.data.type==='PECAH'} value={f.data.nop} onChange={e=>f.setData('nop',e.target.value)}/></label>
  <label className="block text-sm font-bold">Nama pemohon *<input className="input mt-1" placeholder="Nama lengkap pemohon" required value={f.data.nama_pemohon} onChange={e=>f.setData('nama_pemohon',e.target.value)}/></label>
  {f.data.type==='MUTASI'&&<label className="block text-sm font-bold">Nama pemilik baru<input className="input mt-1" placeholder="Nama lengkap pemilik baru" value={f.data.data.nama_baru} onChange={e=>f.setData('data',{...f.data.data,nama_baru:e.target.value})}/></label>}
  {f.data.type==='PECAH'&&<div className="space-y-3">
   <label className="block text-sm font-bold">Dasar pemecahan<select className="input mt-1" value={f.data.data.dasar} onChange={e=>f.setData('data',{...f.data.data,dasar:e.target.value})}>
    <option value="JUAL_BELI">Jual beli</option><option value="HIBAH">Hibah</option><option value="WARIS">Waris</option></select></label>
   {f.data.data.bidang.map((b,i)=><fieldset key={i} className="border rounded-xl p-3 space-y-2">
    <legend className="text-sm font-bold px-1">Bidang hasil pecahan {i+1}</legend>
    <label className="block text-sm font-bold">Nama wajib pajak baru *<input className="input mt-1" placeholder="Nama lengkap wajib pajak" required value={b.nama_wp} onChange={e=>setBidang(i,'nama_wp',e.target.value)}/></label>
    <label className="block text-sm font-bold">Alamat objek<input className="input mt-1" placeholder="Dusun, RT, RW" value={b.alamat} onChange={e=>setBidang(i,'alamat',e.target.value)}/></label>
    <div className="grid grid-cols-2 gap-2">
     <label className="block text-sm font-bold">Luas tanah (m²) *<input className="input mt-1" type="number" min="0" placeholder="0" required value={b.luas_tanah} onChange={e=>setBidang(i,'luas_tanah',e.target.value)}/></label>
     <label className="block text-sm font-bold">Luas bangunan (m²)<input className="input mt-1" type="number" min="0" placeholder="0" value={b.luas_bangunan} onChange={e=>setBidang(i,'luas_bangunan',e.target.value)}/></label>
    </div>
    {f.data.data.bidang.length>2&&<button type="button" className="action-link text-sm text-rose-700" onClick={()=>f.setData('data',{...f.data.data,bidang:f.data.data.bidang.filter((_,j)=>j!==i)})}>Hapus bidang ini</button>}
   </fieldset>)}
   <button type="button" className="btn w-full" onClick={()=>f.setData('data',{...f.data.data,bidang:[...f.data.data.bidang,bidangKosong()]})}>+ Tambah bidang</button>
   <p className="text-sm text-slate-600">Total luas tanah hasil pecahan: <b>{totalLuas} m²</b></p>
  </div>}
  <label className="block text-sm font-bold">Alamat<input className="input mt-1" placeholder="Alamat pemohon" value={f.data.alamat} onChange={e=>f.setData('alamat',e.target.value)}/></label>
  <label className="block text-sm font-bold">No. telepon/WA<input className="input mt-1" placeholder="08xxxxxxxxxx" type="tel" autoComplete="tel" value={f.data.telepon} onChange={e=>f.setData('telepon',e.target.value)}/></label>
  <label className="block text-sm font-bold">Keterangan<textarea className="input mt-1" placeholder="Keterangan tambahan bila ada" value={f.data.keterangan} onChange={e=>f.setData('keterangan',e.target.value)}/></label>
  <button className="btn btn-green w-full" disabled={f.processing}>Kirim Pengajuan</button>
  <a href="/" className="block text-center text-sm font-semibold">← Kembali ke portal</a>
 </form></div>
}
