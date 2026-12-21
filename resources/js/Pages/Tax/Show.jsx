import Layout,{rp,statusBadge} from '../../Layout'
import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
export default function Show({tax,ledger}){
 const {auth}=usePage().props
 const form=useForm({payment_status:tax.payment_status,pembayaran:tax.pembayaran,tanggal_bayar:tax.tanggal_bayar||'',tempat_bayar:tax.tempat_bayar||''})
 return <Layout title={tax.nama_wp}><Head title={tax.nama_wp}/>
 <Link href="/data-pajak" className="action-link text-emerald-700 font-bold">← Data Pajak</Link>
 <div className="grid lg:grid-cols-3 gap-6 mt-4">
  <section className="card p-6 space-y-3 lg:col-span-1">
   <div className="flex justify-between gap-2"><span className="text-xs font-bold tracking-wide text-slate-600">{tax.nop}</span>{statusBadge(tax.payment_status)}</div>
   {[['Alamat',tax.alamat_objek],['Wilayah',`${tax.dusun||'-'} RT ${tax.rt||'-'} RW ${tax.rw||'-'}`],['Luas',`T ${tax.luas_tanah} m² · B ${tax.luas_bangunan} m²`],
   ['Ketetapan',rp(tax.ketetapan)],['Denda',rp(tax.denda)],['Pembayaran',rp(tax.pembayaran)],['Sisa',rp(tax.sisa_tagihan)],['Petugas',tax.penarik?.name||'-']].map(([k,v])=>
   <div key={k} className="flex justify-between gap-4 border-b border-slate-100 pb-2"><span className="text-slate-500">{k}</span><b className="text-right">{v}</b></div>)}
   {tax.payment_status==='LUNAS'&&<a href={'/kwitansi/'+tax.id} className="btn btn-green w-full">Cetak Kwitansi</a>}
  </section>
  <div className="lg:col-span-2 space-y-6">
   {auth.user.role!=='PENGGUNA'&&<form onSubmit={e=>{e.preventDefault();form.post(`/data-pajak/${tax.id}/pembayaran`)}} className="card p-6">
    <h2 className="font-extrabold text-lg mb-4">Update Pembayaran</h2><div className="grid sm:grid-cols-2 gap-3">
    <label className="font-bold text-sm">Status<select className="input mt-1" value={form.data.payment_status} onChange={e=>form.setData('payment_status',e.target.value)}>
     <option value="LUNAS">Lunas</option><option value="BELUM_LUNAS">Belum Lunas</option><option value="TIDAK_TERBIT">Tidak Terbit</option><option value="SUSPEND">Sengketa</option></select></label>
    <label className="font-bold text-sm">Nominal Bayar<input type="number" className="input mt-1" value={form.data.pembayaran} onChange={e=>form.setData('pembayaran',e.target.value)}/></label>
    <label className="font-bold text-sm">Tanggal Bayar<input type="date" className="input mt-1" value={form.data.tanggal_bayar} onChange={e=>form.setData('tanggal_bayar',e.target.value)}/></label>
    <label className="font-bold text-sm">Tempat Bayar<input className="input mt-1" value={form.data.tempat_bayar} onChange={e=>form.setData('tempat_bayar',e.target.value)}/></label></div>
    <button className="btn btn-green mt-4" disabled={form.processing}>Simpan + Catat Ledger</button></form>}
   <section className="card p-6"><h2 className="font-extrabold text-lg mb-4">Riwayat Pembayaran (Ledger)</h2>
    <div className="space-y-3">{ledger.map(l=><div key={l.id} className="border-b border-slate-100 pb-3 flex justify-between gap-3">
     <div><b>{l.from_status||'-'} → {l.to_status}</b><div className="text-xs text-slate-500">{new Date(l.created_at).toLocaleString('id-ID')} · {l.actor?.name||'Sistem'} · {l.source} · {l.tempat_bayar||'-'}</div></div>
     <div className="text-right"><b>{rp(l.amount_after)}</b><div className="text-xs text-slate-500">sisa {rp(l.sisa_after)}</div></div></div>)}
    {!ledger.length&&<p className="text-slate-500">Belum ada riwayat.</p>}</div></section>
  </div></div></Layout>
}
