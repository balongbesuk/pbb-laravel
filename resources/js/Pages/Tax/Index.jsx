import Layout,{rp,statusBadge} from '../../Layout'
import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
const empty={nop:'',nama_wp:'',alamat_objek:'',luas_tanah:0,luas_bangunan:0,ketetapan:0,denda:0,tahun:2026,dusun:'',rt:'',rw:'',penarik_id:''}
export default function Index({rows,filters,tahun,dusunList,penarikList}){
 const {auth,errors}=usePage().props; const role=auth.user.role
 const [q,setQ]=useState(filters.q||''); const [status,setStatus]=useState(filters.status||''); const [dusun,setDusun]=useState(filters.dusun||'')
 const [selected,setSelected]=useState([]); const [editing,setEditing]=useState(null)
 const form=useForm(empty); const importForm=useForm({file:null})
 const apply=()=>router.get('/data-pajak',{q,status,dusun,tahun},{preserveState:true})
 const open=t=>{setEditing(t||{});form.setData(t?{...t,penarik_id:t.penarik_id||''}:{...empty,tahun})}
 const save=e=>{e.preventDefault(); editing?.id?form.put('/data-pajak/'+editing.id,{onSuccess:()=>setEditing(null)}):form.post('/data-pajak',{onSuccess:()=>setEditing(null)})}
 const pay=(t,s)=>router.post(`/data-pajak/${t.id}/pembayaran`,{payment_status:s,pembayaran:s==='LUNAS'?Number(t.ketetapan)+Number(t.denda):0,tempat_bayar:'Petugas Desa'},{preserveScroll:true})
 return <Layout title={`Data Pajak ${tahun}`}><Head title="Data Pajak"/>
  <div className="card p-4 mb-4 flex flex-col xl:flex-row xl:flex-wrap gap-3">
   <input aria-label="Cari nama, NOP, atau alamat" className="input flex-1 min-w-0 xl:min-w-64" placeholder="Cari nama, NOP, alamat…" value={q} onChange={e=>setQ(e.target.value)} onKeyDown={e=>e.key==='Enter'&&apply()}/>
   <select aria-label="Filter status" className="input xl:w-48" value={status} onChange={e=>setStatus(e.target.value)}><option value="">Semua status</option><option value="BELUM_LUNAS">Belum Lunas</option><option value="LUNAS">Lunas</option><option value="TIDAK_TERBIT">Tidak Terbit</option><option value="SUSPEND">Sengketa</option></select>
   <select aria-label="Filter dusun" className="input xl:w-48" value={dusun} onChange={e=>setDusun(e.target.value)}><option value="">Semua dusun</option>{dusunList.map(d=><option key={d}>{d}</option>)}</select>
   <button className="btn" onClick={apply}>Filter</button>
   <a className="btn btn-light" href="/data-pajak-export">Export CSV</a><a className="btn btn-light" href="/template-dhkp.xlsx">Template DHKP</a>
   {role==='ADMIN'&&<button className="btn btn-green" onClick={()=>open(null)}>+ Tambah</button>}
  </div>
  {role==='ADMIN'&&<form onSubmit={e=>{e.preventDefault();importForm.post('/data-pajak-import')}} className="card p-4 mb-4 flex flex-col sm:flex-row gap-3 items-center">
   <div className="flex-1 text-sm"><b>Impor DHKP CSV</b><div className="text-slate-500">Kolom nop, nama_wp, alamat_objek, ketetapan, tahun, dusun, payment_status. Data LUNAS tidak diturunkan.</div></div>
   <input type="file" accept=".csv,.xlsx,text/csv" onChange={e=>importForm.setData('file',e.target.files[0])}/>
   <button className="btn btn-light" disabled={!importForm.data.file||importForm.processing}>Impor</button></form>}
  {selected.length>0&&role!=='PENGGUNA'&&<div className="mb-3 flex gap-2 items-center"><b>{selected.length} dipilih</b>
   <button className="btn btn-green" onClick={()=>router.post('/data-pajak-bulk-lunas',{ids:selected},{onSuccess:()=>setSelected([])})}>Tandai Lunas Semua</button></div>}
  <div className="card overflow-x-auto"><table className="w-full min-w-[980px]">
   <thead><tr><th></th><th>Wajib Pajak</th><th>Wilayah</th><th>Ketetapan</th><th>Sisa</th><th>Status</th><th>Petugas</th><th>Aksi</th></tr></thead>
   <tbody>{rows.data.map(t=><tr key={t.id} className="hover:bg-slate-50">
    <td>{role!=='PENGGUNA'&&<input type="checkbox" checked={selected.includes(t.id)} onChange={e=>setSelected(e.target.checked?[...selected,t.id]:selected.filter(x=>x!==t.id))}/>}</td>
    <td><Link href={'/data-pajak/'+t.id} className="font-bold text-emerald-900 hover:underline">{t.nama_wp}</Link><div className="text-xs text-slate-500">{t.nop}<br/>{t.alamat_objek}</div></td>
    <td className="whitespace-nowrap">{t.dusun}<div className="text-xs text-slate-500">RT {t.rt} RW {t.rw}</div></td>
    <td className="font-semibold money">{rp(t.ketetapan)}</td><td className="font-semibold money text-amber-900">{rp(t.sisa_tagihan)}</td>
    <td>{statusBadge(t.payment_status)}{t.tanggal_bayar&&<div className="text-xs mt-1">{t.tanggal_bayar}</div>}</td>
    <td>{t.penarik?.name||'-'}</td>
    <td><div className="flex flex-nowrap gap-1">
     {role!=='PENGGUNA'&&t.payment_status!=='LUNAS'&&<button className="btn btn-green !min-h-10 !px-3 text-sm" onClick={()=>pay(t,'LUNAS')}>Lunas</button>}
     {role!=='PENGGUNA'&&t.payment_status==='LUNAS'&&<><button className="btn btn-light !min-h-10 !px-3 text-sm" onClick={()=>pay(t,'BELUM_LUNAS')}>Batal Lunas</button>
     <a className="btn btn-light !min-h-10 !px-3 text-sm" href={'/kwitansi/'+t.id}>Kwitansi</a></>}
     {role==='ADMIN'&&<><button className="btn btn-light !min-h-10 !px-3 text-sm" onClick={()=>open(t)}>Edit</button>
     <button className="btn btn-red !min-h-10 !px-3 text-sm" onClick={()=>confirm('Hapus data ini?')&&router.delete('/data-pajak/'+t.id)}>Hapus</button></>}
    </div></td></tr>)}
    {!rows.data.length&&<tr><td colSpan="8" className="text-center py-10 text-slate-500">Data tidak ditemukan.</td></tr>}</tbody></table></div>
  <div className="flex gap-2 mt-4 flex-wrap">{rows.links.map((l,i)=><Link key={i} href={l.url||'#'} className={`btn ${l.active?'btn-green':'btn-light'}`} dangerouslySetInnerHTML={{__html:l.label}}/>)}</div>
  {editing&&<div role="dialog" aria-modal="true" aria-label="Form data pajak" className="fixed inset-0 bg-black/60 z-50 overflow-y-auto p-4" onClick={e=>e.target===e.currentTarget&&setEditing(null)}><form onSubmit={save} className="bg-white rounded-xl  max-w-2xl mx-auto p-6 space-y-3">
   <h2 className="text-xl font-extrabold">{editing.id?'Edit':'Tambah'} Data Pajak</h2>
   <div className="grid sm:grid-cols-2 gap-3">
   {[['nop','NOP'],['nama_wp','Nama WP'],['alamat_objek','Alamat Objek'],['tahun','Tahun'],['dusun','Dusun'],['rt','RT'],['rw','RW'],['luas_tanah','Luas Tanah m²'],['luas_bangunan','Luas Bangunan m²'],['ketetapan','Ketetapan'],['denda','Denda']].map(([k,l])=>
    <label key={k} className="text-sm font-bold">{l}<input className="input mt-1" type={['tahun','luas_tanah','luas_bangunan','ketetapan','denda'].includes(k)?'number':'text'} value={form.data[k]??''} onChange={e=>form.setData(k,e.target.value)} required={['nop','nama_wp','alamat_objek','tahun'].includes(k)}/></label>)}
   <label className="text-sm font-bold">Petugas Penarik<select className="input mt-1" value={form.data.penarik_id||''} onChange={e=>form.setData('penarik_id',e.target.value)}>
    <option value="">Belum ada</option>{penarikList.map(u=><option key={u.id} value={u.id}>{u.name} ({u.role})</option>)}</select></label></div>
   {Object.values(errors).map((e,i)=><p key={i} className="text-rose-600 text-sm font-semibold">{e}</p>)}
   <div className="flex gap-2 justify-end"><button type="button" className="btn btn-light" onClick={()=>setEditing(null)}>Batal</button><button className="btn btn-green" disabled={form.processing}>Simpan</button></div>
  </form></div>}
 </Layout>
}
