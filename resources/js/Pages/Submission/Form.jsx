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
  <input aria-label="NOP" className="input" placeholder={f.data.type==='PECAH'?'NOP asal yang dipecah *':'NOP (bila ada)'} required={f.data.type==='PECAH'} value={f.data.nop} onChange={e=>f.setData('nop',e.target.value)}/>
  <input aria-label="Nama pemohon" className="input" placeholder="Nama pemohon *" required value={f.data.nama_pemohon} onChange={e=>f.setData('nama_pemohon',e.target.value)}/>
  {f.data.type==='MUTASI'&&<input aria-label="Nama pemilik baru" className="input" placeholder="Nama pemilik baru" value={f.data.data.nama_baru} onChange={e=>f.setData('data',{...f.data.data,nama_baru:e.target.value})}/>}
  {f.data.type==='PECAH'&&<div className="space-y-3">
   <label className="block text-sm font-bold">Dasar pemecahan<select className="input mt-1" value={f.data.data.dasar} onChange={e=>f.setData('data',{...f.data.data,dasar:e.target.value})}>
    <option value="JUAL_BELI">Jual beli</option><option value="HIBAH">Hibah</option><option value="WARIS">Waris</option></select></label>
   {f.data.data.bidang.map((b,i)=><fieldset key={i} className="border rounded-xl p-3 space-y-2">
    <legend className="text-sm font-bold px-1">Bidang hasil pecahan {i+1}</legend>
    <input aria-label="Nama wajib pajak baru" className="input" placeholder="Nama wajib pajak baru *" required value={b.nama_wp} onChange={e=>setBidang(i,'nama_wp',e.target.value)}/>
    <input aria-label="Alamat objek" className="input" placeholder="Alamat objek" value={b.alamat} onChange={e=>setBidang(i,'alamat',e.target.value)}/>
    <div className="grid grid-cols-2 gap-2">
     <input className="input" type="number" min="0" placeholder="Luas tanah m² *" required value={b.luas_tanah} onChange={e=>setBidang(i,'luas_tanah',e.target.value)}/>
     <input className="input" type="number" min="0" placeholder="Luas bangunan m²" value={b.luas_bangunan} onChange={e=>setBidang(i,'luas_bangunan',e.target.value)}/>
    </div>
    {f.data.data.bidang.length>2&&<button type="button" className="action-link text-sm text-rose-600" onClick={()=>f.setData('data',{...f.data.data,bidang:f.data.data.bidang.filter((_,j)=>j!==i)})}>Hapus bidang ini</button>}
   </fieldset>)}
   <button type="button" className="btn w-full" onClick={()=>f.setData('data',{...f.data.data,bidang:[...f.data.data.bidang,bidangKosong()]})}>+ Tambah bidang</button>
   <p className="text-sm text-slate-600">Total luas tanah hasil pecahan: <b>{totalLuas} m²</b></p>
  </div>}
  <input aria-label="Alamat" className="input" placeholder="Alamat" value={f.data.alamat} onChange={e=>f.setData('alamat',e.target.value)}/>
  <input aria-label="No. telepon/WA" className="input" placeholder="No. telepon/WA" type="tel" autoComplete="tel" value={f.data.telepon} onChange={e=>f.setData('telepon',e.target.value)}/>
  <textarea aria-label="Keterangan" className="input" placeholder="Keterangan" value={f.data.keterangan} onChange={e=>f.setData('keterangan',e.target.value)}/>
  <button className="btn btn-green w-full" disabled={f.processing}>Kirim Pengajuan</button>
  <a href="/" className="block text-center text-sm font-semibold">← Kembali ke portal</a>
 </form></div>
}
