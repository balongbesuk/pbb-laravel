import Layout,{rp,statusBadge} from '../../Layout'
import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
const empty={nop:'',nama_wp:'',alamat_objek:'',luas_tanah:0,luas_bangunan:0,ketetapan:0,denda:0,tahun:2026,dusun:'',rt:'',rw:'',penarik_id:''}
const STATUS=[['','Semua'],['BELUM_LUNAS','Belum Lunas'],['LUNAS','Lunas'],['TIDAK_TERBIT','Tidak Terbit'],['SUSPEND','Sengketa']]
export default function Index({rows,filters,tahun,dusunList,penarikList}){
 const {auth,errors}=usePage().props; const role=auth.user.role
 const [q,setQ]=useState(filters.q||''); const [status,setStatus]=useState(filters.status||''); const [dusun,setDusun]=useState(filters.dusun||'')
 const [selected,setSelected]=useState([]); const [editing,setEditing]=useState(null)
 const form=useForm(empty); const importForm=useForm({file:null})
 const apply=(next={})=>router.get('/data-pajak',{q,status,dusun,tahun,...next},{preserveState:true})
 const open=t=>{setEditing(t||{});form.setData(t?{...t,penarik_id:t.penarik_id||''}:{...empty,tahun})}
 const save=e=>{e.preventDefault(); editing?.id?form.put('/data-pajak/'+editing.id,{onSuccess:()=>setEditing(null)}):form.post('/data-pajak',{onSuccess:()=>setEditing(null)})}
 const pay=(t,s)=>router.post(`/data-pajak/${t.id}/pembayaran`,{payment_status:s,pembayaran:s==='LUNAS'?Number(t.ketetapan)+Number(t.denda):0,tempat_bayar:'Petugas Desa'},{preserveScroll:true})
 const shownKetetapan=rows.data.reduce((s,t)=>s+Number(t.ketetapan||0),0)
 const shownSisa=rows.data.reduce((s,t)=>s+Number(t.sisa_tagihan||0),0)
 return <Layout title={`Data Pajak ${tahun}`}
   subtitle="Cari objek, saring per status dan dusun, lalu catat pembayaran dari barisnya."
   actions={role==='ADMIN'&&<button className="btn btn-green" onClick={()=>open(null)}>+ Tambah Data</button>}>
  <Head title="Data Pajak"/>
  <div className="toolbar">
   <div className="toolbar-row">
    <input aria-label="Cari nama, NOP, atau alamat" className="input flex-1 min-w-0 sm:min-w-64" placeholder="Cari nama, NOP, alamat…" value={q} onChange={e=>setQ(e.target.value)} onKeyDown={e=>e.key==='Enter'&&apply()}/>
    <select aria-label="Filter dusun" className="input sm:w-48" value={dusun} onChange={e=>{setDusun(e.target.value);apply({dusun:e.target.value})}}>
     <option value="">Semua dusun</option>{dusunList.map(d=><option key={d}>{d}</option>)}</select>
    <button className="btn" onClick={()=>apply()}>Cari</button>
    <span className="flex gap-2 sm:ml-auto">
     <a className="btn btn-light" href="/data-pajak-export">Export CSV</a>
     <a className="btn btn-light" href="/template-dhkp.xlsx">Template DHKP</a>
    </span>
   </div>
   <div className="toolbar-row mt-3">
    <div className="segmented" role="group" aria-label="Filter status pembayaran">
     {STATUS.map(([v,l])=><button key={v} type="button" aria-pressed={status===v}
       onClick={()=>{setStatus(v);apply({status:v})}}>{l}</button>)}
    </div>
    {(q||status||dusun)&&<button type="button" className="action-link text-emerald-800"
      onClick={()=>{setQ('');setStatus('');setDusun('');router.get('/data-pajak',{tahun},{preserveState:true})}}>Bersihkan filter</button>}
   </div>
  </div>

  {role==='ADMIN'&&<form onSubmit={e=>{e.preventDefault();importForm.post('/data-pajak-import')}} className="panel mb-4">
   <div className="panel-body flex flex-col sm:flex-row gap-3 sm:items-center">
    <div className="flex-1 text-sm"><b>Impor DHKP CSV / XLSX</b>
     <div className="text-slate-600">Kolom nop, nama_wp, alamat_objek, ketetapan, tahun, dusun, payment_status. Data LUNAS tidak diturunkan.</div></div>
    <input type="file" accept=".csv,.xlsx,text/csv" aria-label="Berkas DHKP" onChange={e=>importForm.setData('file',e.target.files[0])}/>
    <button className="btn btn-light" disabled={!importForm.data.file||importForm.processing}>Impor</button>
   </div></form>}

  {selected.length>0&&role!=='PENGGUNA'&&<div className="mb-3 flex flex-wrap gap-2 items-center panel px-4 py-2">
   <b>{selected.length} dipilih</b>
   <button className="btn btn-green" onClick={()=>router.post('/data-pajak-bulk-lunas',{ids:selected},{onSuccess:()=>setSelected([])})}>Tandai Lunas Semua</button>
   <button className="btn btn-light" onClick={()=>setSelected([])}>Batal pilih</button></div>}

  <div className="summary-strip" aria-label="Ringkasan halaman ini">
   <span>Menampilkan <b>{rows.from||0}–{rows.to||0}</b> dari <b>{rows.total??rows.data.length}</b> objek</span>
   <span>Ketetapan halaman ini <b className="money">{rp(shownKetetapan)}</b></span>
   <span>Sisa halaman ini <b className="money text-amber-900">{rp(shownSisa)}</b></span>
  </div>
  <div className="table-wrap"><table className="table table-wide">
   <thead><tr><th><span className="sr-only">Pilih</span></th><th>Wajib Pajak</th><th>Wilayah</th><th className="!text-right">Ketetapan</th><th className="!text-right">Sisa</th><th>Status</th><th>Petugas</th><th>Aksi</th></tr></thead>
   <tbody>{rows.data.map(t=><tr key={t.id}>
    <td>{role!=='PENGGUNA'&&<label className="check-cell"><input type="checkbox" aria-label={`Pilih ${t.nama_wp}`} checked={selected.includes(t.id)} onChange={e=>setSelected(e.target.checked?[...selected,t.id]:selected.filter(x=>x!==t.id))}/></label>}</td>
    <td><Link href={'/data-pajak/'+t.id} className="font-bold text-emerald-900 hover:underline">{t.nama_wp}</Link>
     <div className="text-xs text-slate-600"><span className="whitespace-nowrap">{t.nop}</span><br/>{t.alamat_objek}</div></td>
    <td className="whitespace-nowrap">{t.dusun}<div className="text-xs text-slate-600">RT {t.rt} RW {t.rw}</div></td>
    <td className="font-semibold money text-right">{rp(t.ketetapan)}</td>
    <td className="font-semibold money text-right text-amber-900">{rp(t.sisa_tagihan)}</td>
    <td>{statusBadge(t.payment_status)}{t.tanggal_bayar&&<div className="text-xs mt-1">{t.tanggal_bayar}</div>}</td>
    <td>{t.penarik?.name||'-'}</td>
    <td><div className="flex flex-nowrap gap-1">
     {role!=='PENGGUNA'&&t.payment_status!=='LUNAS'&&<button className="btn btn-green !min-h-11 !px-3 text-sm" onClick={()=>pay(t,'LUNAS')}>Lunas</button>}
     {role!=='PENGGUNA'&&t.payment_status==='LUNAS'&&<><button className="btn btn-light !min-h-11 !px-3 text-sm" onClick={()=>pay(t,'BELUM_LUNAS')}>Batal Lunas</button>
     <a className="btn btn-light !min-h-11 !px-3 text-sm" href={'/kwitansi/'+t.id}>Kwitansi</a></>}
     {role==='ADMIN'&&<><button className="btn btn-light !min-h-11 !px-3 text-sm" onClick={()=>open(t)}>Edit</button>
     <button className="btn btn-red !min-h-11 !px-3 text-sm" onClick={()=>confirm('Hapus data ini?')&&router.delete('/data-pajak/'+t.id)}>Hapus</button></>}
    </div></td></tr>)}
    {!rows.data.length&&<tr><td colSpan="8" className="text-center py-12">
     <b className="block text-base">Data tidak ditemukan</b>
     <span className="text-slate-600">Coba longgarkan kata kunci atau bersihkan filter status dan dusun.</span></td></tr>}
   </tbody></table></div>

  <div className="pager">
   <span className="text-sm text-slate-600 mr-2">Halaman {rows.current_page} dari {rows.last_page}</span>
   {rows.links.map((l,i)=><Link key={i} href={l.url||'#'} aria-current={l.active?'page':undefined}
     className={`btn ${l.active?'btn-green':'btn-light'}`} dangerouslySetInnerHTML={{__html:l.label}}/>)}
  </div>

  {editing&&<div role="dialog" aria-modal="true" aria-label="Form data pajak" className="fixed inset-0 bg-black/60 z-50 overflow-y-auto p-4" onClick={e=>e.target===e.currentTarget&&setEditing(null)}>
   <form onSubmit={save} className="bg-white rounded-md max-w-2xl mx-auto overflow-hidden">
    <div className="panel-head"><h2 className="text-lg">{editing.id?'Edit':'Tambah'} Data Pajak</h2></div>
    <div className="panel-body">
     <div className="form-section"><h3>Objek pajak</h3>
      <div className="grid sm:grid-cols-2 gap-3">
       {[['nop','NOP'],['nama_wp','Nama WP'],['alamat_objek','Alamat Objek'],['tahun','Tahun']].map(([k,l])=>
        <label key={k} className="text-sm font-bold">{l}<input className="input mt-1" type={k==='tahun'?'number':'text'} value={form.data[k]??''} onChange={e=>form.setData(k,e.target.value)} required/></label>)}
      </div></div>
     <div className="form-section"><h3>Wilayah dan luas</h3>
      <div className="grid sm:grid-cols-2 gap-3">
       {[['dusun','Dusun','text'],['rt','RT','text'],['rw','RW','text'],['luas_tanah','Luas Tanah m²','number'],['luas_bangunan','Luas Bangunan m²','number']].map(([k,l,ty])=>
        <label key={k} className="text-sm font-bold">{l}<input className="input mt-1" type={ty} value={form.data[k]??''} onChange={e=>form.setData(k,e.target.value)}/></label>)}
      </div></div>
     <div className="form-section"><h3>Ketetapan dan petugas</h3>
      <div className="grid sm:grid-cols-2 gap-3">
       {[['ketetapan','Ketetapan'],['denda','Denda']].map(([k,l])=>
        <label key={k} className="text-sm font-bold">{l}<input className="input mt-1" type="number" value={form.data[k]??''} onChange={e=>form.setData(k,e.target.value)}/></label>)}
       <label className="text-sm font-bold">Petugas Penarik<select className="input mt-1" value={form.data.penarik_id||''} onChange={e=>form.setData('penarik_id',e.target.value)}>
        <option value="">Belum ada</option>{penarikList.map(u=><option key={u.id} value={u.id}>{u.name} ({u.role})</option>)}</select></label>
      </div></div>
     {Object.values(errors).map((e,i)=><p key={i} className="text-rose-700 text-sm font-semibold mt-3">{e}</p>)}
     <div className="action-bar !static justify-end">
      <button type="button" className="btn btn-light" onClick={()=>setEditing(null)}>Batal</button>
      <button className="btn btn-green" disabled={form.processing}>Simpan</button></div>
    </div>
   </form></div>}
 </Layout>
}
