import Layout,{statusBadge} from '../Layout'
import { Head, router } from '@inertiajs/react'
import { useState } from 'react'
export default function Assignment({filters,preview,dusunList,rtList,rwList,penarikList}){
 const [f,setF]=useState({tahun:filters.tahun,dusun:filters.dusun||'',rt:filters.rt||'',rw:filters.rw||'',status:filters.status||''})
 const [penarik,setPenarik]=useState('')
 const [selected,setSelected]=useState([])
 const set=(k,v)=>{setF({...f,[k]:v});setSelected([])}
 const pratinjau=()=>router.get('/penugasan-wilayah',{...f,preview:1},{preserveState:true})
 const tugaskanSemua=()=>{
  if(!confirm(`Tugaskan ${preview.count} data hasil filter ke ${penarik?penarikList.find(p=>p.id==penarik)?.name:'tanpa penarik'}?`))return
  router.post('/penugasan-wilayah',{...f,penarik_id:penarik||null},{preserveScroll:true})}
 const tugaskanPilihan=()=>{
  if(!confirm(`Tugaskan ${selected.length} data terpilih ke ${penarik?penarikList.find(p=>p.id==penarik)?.name:'tanpa penarik'}?`))return
  router.post('/penugasan-wilayah',{ids:selected,penarik_id:penarik||null},{preserveScroll:true,onSuccess:()=>setSelected([])})}
 const sel=(label,k,list)=><label className="text-sm font-bold flex-1 min-w-32">{label}
  <select className="input mt-1" value={f[k]} onChange={e=>set(k,e.target.value)}>
   <option value="">Semua</option>{list.map(v=><option key={v} value={v}>{v}</option>)}</select></label>
 return <Layout title="Penugasan Wilayah"><Head title="Penugasan Wilayah"/>
  <div className="card p-4 mb-4 space-y-4">
   <p className="text-sm text-slate-600">Tugaskan petugas penarik secara massal berdasarkan wilayah/status.
    Pratinjau dulu untuk melihat jumlahnya, lalu tugaskan semua hasil filter atau hanya baris yang dicentang.</p>
   <div className="flex flex-wrap gap-3">
    <label className="text-sm font-bold w-28">Tahun<input className="input mt-1" type="number" value={f.tahun} onChange={e=>set('tahun',e.target.value)}/></label>
    {sel('Dusun','dusun',dusunList)}{sel('RT','rt',rtList)}{sel('RW','rw',rwList)}
    <label className="text-sm font-bold flex-1 min-w-36">Status
     <select className="input mt-1" value={f.status} onChange={e=>set('status',e.target.value)}>
      <option value="">Semua status</option><option value="BELUM_LUNAS">Belum Lunas</option>
      <option value="LUNAS">Lunas</option><option value="TIDAK_TERBIT">Tidak Terbit</option>
      <option value="SUSPEND">Sengketa</option></select></label>
    <button className="btn self-end" onClick={pratinjau}>Pratinjau Jumlah</button>
   </div>
   {preview&&<div className="rounded-xl bg-blue-50 border border-blue-200 p-4 space-y-3">
    <p className="font-bold">Hasil filter: {preview.count} data pajak
     {preview.rows.length<preview.count&&<span className="font-normal text-slate-600"> (tabel menampilkan {preview.rows.length} pertama; tombol “semua” tetap menugaskan {preview.count})</span>}</p>
    <div className="flex flex-wrap gap-3 items-end">
     <label className="text-sm font-bold flex-1 min-w-52">Petugas penarik tujuan
      <select className="input mt-1" value={penarik} onChange={e=>setPenarik(e.target.value)}>
       <option value="">Lepas penugasan (tanpa penarik)</option>
       {penarikList.map(p=><option key={p.id} value={p.id}>{p.name} ({p.role}){[p.dusun,p.rt&&'RT '+p.rt,p.rw&&'RW '+p.rw].filter(Boolean).length?' · '+[p.dusun,p.rt&&'RT '+p.rt,p.rw&&'RW '+p.rw].filter(Boolean).join(' '):''}</option>)}
      </select></label>
     <button className="btn btn-green" disabled={!preview.count} onClick={tugaskanSemua}>Tugaskan Semua ({preview.count})</button>
     <button className="btn" disabled={!selected.length} onClick={tugaskanPilihan}>Tugaskan Terpilih ({selected.length})</button>
    </div>
   </div>}
  </div>
  {preview&&<div className="card overflow-x-auto"><table className="table">
   <thead><tr><th><label className="check-cell"><input type="checkbox" aria-label="Pilih semua tampil"
     checked={preview.rows.length>0&&selected.length===preview.rows.length}
     onChange={e=>setSelected(e.target.checked?preview.rows.map(t=>t.id):[])}/></label></th>
    <th>Wajib Pajak</th><th>Wilayah</th><th>Status</th><th>Penarik Sekarang</th></tr></thead>
   <tbody>{preview.rows.map(t=><tr key={t.id} className="hover:bg-slate-50">
    <td><label className="check-cell"><input type="checkbox" checked={selected.includes(t.id)}
      onChange={e=>setSelected(e.target.checked?[...selected,t.id]:selected.filter(x=>x!==t.id))}/></label></td>
    <td className="font-bold">{t.nama_wp}<div className="text-xs text-slate-500 font-normal">{t.nop}</div></td>
    <td>{t.dusun}<div className="text-xs text-slate-500">RT {t.rt} RW {t.rw}</div></td>
    <td>{statusBadge(t.payment_status)}</td><td>{t.penarik?.name||'-'}</td></tr>)}
    {!preview.rows.length&&<tr><td colSpan="5" className="text-center py-10 text-slate-500">Tidak ada data cocok dengan filter.</td></tr>}
   </tbody></table></div>}
 </Layout>
}
