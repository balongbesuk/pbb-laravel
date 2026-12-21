import Layout from '../Layout'
import { Head, useForm } from '@inertiajs/react'
export default function Settings({config}){
 const form=useForm({...config,show_nominal_pajak:!!config.show_nominal_pajak,show_receipt_public:!!config.show_receipt_public,enable_bapenda_sync:!!config.enable_bapenda_sync,enable_public_gis:!!config.enable_public_gis})
 const field=(k,l,type='text')=><label className="text-sm font-bold">{l}<input type={type} className="input mt-1" value={form.data[k]??''} onChange={e=>form.setData(k,e.target.value)}/></label>
 return <Layout title="Pengaturan Desa"><Head title="Pengaturan"/>
 <form onSubmit={e=>{e.preventDefault();form.post('/pengaturan')}} className="card p-6 max-w-3xl">
  <div className="grid sm:grid-cols-2 gap-4">
   {field('nama_desa','Nama Desa')}{field('kecamatan','Kecamatan')}{field('kabupaten','Kabupaten')}{field('nama_kades','Nama Kepala Desa')}
   {field('alamat_kantor','Alamat Kantor')}{field('tahun_pajak','Tahun Pajak','number')}{field('jatuh_tempo','Jatuh Tempo')}{field('admin_fee','Biaya Admin','number')}
   {field('bapenda_url','URL Bapenda')}
  </div>
  <div className="space-y-2 my-5">
   {[['show_nominal_pajak','Tampilkan nominal di portal warga'],['show_receipt_public','Warga boleh cetak kwitansi dengan PIN'],['enable_bapenda_sync','Sinkron Bapenda'],['enable_public_gis','Tampilkan peta publik di halaman depan (nama tersensor, tanpa NOP penuh)']].map(([k,l])=>
   <label key={k} className="flex gap-2 font-semibold"><input type="checkbox" checked={form.data[k]} onChange={e=>form.setData(k,e.target.checked)}/>{l}</label>)}
  </div><button className="btn btn-green" disabled={form.processing}>Simpan Pengaturan</button>
 </form></Layout>
}
