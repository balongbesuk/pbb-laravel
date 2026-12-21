import Layout from '../Layout'
import { Head, useForm } from '@inertiajs/react'
export default function Settings({config}){
 const form=useForm({...config,logo:null,remove_logo:false,
  show_nominal_pajak:!!config.show_nominal_pajak,show_receipt_public:!!config.show_receipt_public,
  enable_bapenda_sync:!!config.enable_bapenda_sync,enable_public_gis:!!config.enable_public_gis,
  // Saklar baru: belum diatur (null) dianggap aktif, sama seperti default migration.
  enable_archive:config.enable_archive!==false,enable_push:config.enable_push!==false,
  enable_pbb_mobile:config.enable_pbb_mobile!==false,
  map_center_lat:config.map_center_lat??'',map_center_lng:config.map_center_lng??'',epay_url:config.epay_url??'',email:config.email??'',kode_pos:config.kode_pos??''})
 const field=(k,l,type='text',extra={})=><label className="text-sm font-bold">{l}
  <input type={type} className="input mt-1" value={form.data[k]??''} onChange={e=>form.setData(k,e.target.value)} {...extra}/>
  {form.errors[k]&&<span className="block text-rose-600 text-xs font-semibold mt-1">{form.errors[k]}</span>}</label>
 return <Layout title="Pengaturan Desa" subtitle="Identitas desa, tahun pajak, layanan warga, dan saklar fitur."><Head title="Pengaturan"/>
 <form onSubmit={e=>{e.preventDefault();form.post('/pengaturan')}} className="panel">
  <div className="panel-body">
  <div className="form-section"><h3>Identitas desa</h3>
  <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
   {field('nama_desa','Nama Desa')}{field('kecamatan','Kecamatan')}{field('kabupaten','Kabupaten')}{field('nama_kades','Nama Kepala Desa')}
   {field('alamat_kantor','Alamat Kantor')}{field('email','Email Desa','email',{placeholder:'desa@contoh.id',autoComplete:'email'})}{field('kode_pos','Kode Pos','text',{placeholder:'61471',inputMode:'numeric',maxLength:5})}
  </div></div>
  <div className="form-section"><h3>Pajak dan layanan</h3>
  <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
   {field('tahun_pajak','Tahun Pajak','number')}{field('jatuh_tempo','Jatuh Tempo')}{field('admin_fee','Biaya Admin','number')}
   {field('bapenda_url','URL Bapenda')}{field('epay_url','URL EPAY (pembayaran online warga)','url',{placeholder:'https://…',inputMode:'url'})}
   {field('map_center_lat','Pusat Peta: Latitude','number',{step:'any',min:'-90',max:'90',placeholder:'mis. -7.600000',inputMode:'decimal'})}
   {field('map_center_lng','Pusat Peta: Longitude','number',{step:'any',min:'-180',max:'180',placeholder:'mis. 112.200000',inputMode:'decimal'})}
  </div></div>
  <div className="form-section"><h3>Logo desa</h3>
  <div className="space-y-2 max-w-xl">
   <label className="block text-sm font-bold">Logo Desa
    <input type="file" accept="image/jpeg,image/png,image/webp" className="input mt-1"
     onChange={e=>form.setData('logo',e.target.files[0]||null)}/>
    {form.errors.logo&&<span className="block text-rose-600 text-xs font-semibold mt-1">{form.errors.logo}</span>}</label>
   {config.logo_url&&<div className="flex items-center gap-3">
    <img src={config.logo_url} alt="Logo desa saat ini" width={64} height={64} className="h-16 w-16 object-contain rounded-xl border"/>
    <label className="flex gap-2 font-semibold text-sm"><input type="checkbox" checked={form.data.remove_logo}
     onChange={e=>form.setData('remove_logo',e.target.checked)}/>Hapus logo saat ini</label></div>}
   <p className="text-xs text-slate-600">JPG/PNG/WebP, maks 2 MB. Logo tampil publik di portal warga.</p>
  </div></div>
  <div className="form-section"><h3>Saklar fitur</h3>
  <div className="grid sm:grid-cols-2 gap-x-8 gap-y-1">
   {[['show_nominal_pajak','Tampilkan nominal di portal warga'],['show_receipt_public','Warga boleh cetak kwitansi dengan PIN'],['enable_bapenda_sync','Sinkron Bapenda'],['enable_public_gis','Tampilkan peta publik di halaman depan (nama tersensor, tanpa NOP penuh)'],['enable_archive','Arsip E-SPPT aktif'],['enable_push','Notifikasi push aktif'],['enable_pbb_mobile','PBB Mobile (aplikasi petugas) aktif']].map(([k,l])=>
   <label key={k} className="flex items-center gap-2 font-semibold min-h-11"><input type="checkbox" checked={form.data[k]} onChange={e=>form.setData(k,e.target.checked)}/>{l}</label>)}
  </div></div>
  <div className="action-bar justify-end">
   <button className="btn btn-green" disabled={form.processing}>Simpan Pengaturan</button>
  </div>
  </div>
 </form></Layout>
}
