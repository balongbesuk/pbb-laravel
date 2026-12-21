import Layout from '../../Layout'
import { Head, Link, router } from '@inertiajs/react'
import { Fragment, useState } from 'react'
import { ChevronDown, ChevronUp, FileDown, Printer, Search } from 'lucide-react'

const TYPES=[['','Semua jenis'],['BARU','SPPT Baru'],['MUTASI','Mutasi'],['PECAH','Pecah SPPT'],['SPOP','SPOP/LSPOP']]
const STATUSES=['DIAJUKAN','DIPROSES','SELESAI','DITOLAK']
const typeLabel=t=>({BARU:'SPPT Baru',MUTASI:'Mutasi',PECAH:'Pecah SPPT',SPOP:'SPOP/LSPOP',LSPOP:'SPOP/LSPOP'}[t]||t||'-')
// Tint terang + teks gelap, kontras AA di atas putih.
const statusClass=s=>({
  DIAJUKAN:'bg-amber-100 text-amber-900',
  DIPROSES:'bg-sky-100 text-sky-900',
  SELESAI:'bg-emerald-100 text-emerald-900',
  DITOLAK:'bg-rose-100 text-rose-900',
}[s]||'bg-zinc-200 text-zinc-800')
const fmtDate=v=>{
  if(!v) return '-'
  const d=new Date(String(v).replace(' ','T'))
  return Number.isNaN(d.getTime())?String(v)
    :d.toLocaleString('id-ID',{day:'numeric',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'})
}
const val=v=>v===null||v===undefined||v===''?'':String(v)

function Rows({items}){
  const shown=items.filter(([,v])=>val(v)!=='')
  if(!shown.length) return null
  return <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
    {shown.map(([k,v])=><div key={k}>
      <dt className="text-xs font-bold uppercase tracking-wide text-slate-600">{k}</dt>
      <dd className="font-semibold text-slate-900">{val(v)}</dd></div>)}
  </dl>
}

function ObjekTable({title,items}){
  if(!items?.length) return null
  return <div className="mt-3">
    <h4 className="text-sm font-extrabold">{title}</h4>
    <div className="mt-1 overflow-x-auto rounded-xl border border-slate-200 bg-white">
      <table className="table !min-w-[560px]">
        <thead><tr><th>NOP</th><th>Nama WP</th><th>Alamat</th><th>Luas Tanah</th><th>Luas Bangunan</th></tr></thead>
        <tbody>{items.map((o,i)=><tr key={i}>
          <td className="font-mono">{val(o?.nop)||'-'}</td><td className="font-semibold">{val(o?.nama_wp)||'-'}</td>
          <td>{val(o?.alamat)||'-'}</td><td>{val(o?.luas_tanah)||'0'} m²</td><td>{val(o?.luas_bangunan)||'0'} m²</td>
        </tr>)}</tbody>
      </table>
    </div>
  </div>
}

const SPOP_LABELS=[
  ['transactionType','Jenis Transaksi'],['nop','NOP'],['nopBersama','NOP Bersama'],['nopAsal','NOP Asal'],
  ['noSpptLama','No. SPPT Lama'],['namaJalanObjek','Jalan Objek'],['nomorBlokObjek','Nomor/Blok Objek'],
  ['desaObjek','Desa Objek'],['rwObjek','RW Objek'],['rtObjek','RT Objek'],
  ['luasTanah','Luas Tanah (m²)'],['zonaNilaiTanah','Zona Nilai Tanah'],['jenisTanah','Jenis Tanah'],
  ['statusSubjek','Status Subjek'],['pekerjaan','Pekerjaan'],['namaSubjekPajak','Nama Subjek Pajak'],
  ['npwp','NPWP'],['nomorKtp','Nomor KTP'],['namaJalanSubjek','Jalan Subjek'],['blokSubjek','Blok Subjek'],
  ['desaSubjek','Desa Subjek'],['rwSubjek','RW Subjek'],['rtSubjek','RT Subjek'],
  ['kabupaten','Kabupaten'],['kodePosSubjek','Kode Pos'],
  ['jumlahBangunan','Jumlah Bangunan'],['bangunanKe','Bangunan Ke'],['luasBangunan','Luas Bangunan (m²)'],
  ['jumlahLantai','Jumlah Lantai'],['tahunDibangun','Tahun Dibangun'],['tahunRenovasi','Tahun Renovasi'],
  ['dayaListrik','Daya Listrik (Watt)'],['jenisBangunan','Jenis Bangunan'],['kondisi','Kondisi'],
  ['konstruksi','Konstruksi'],['atap','Atap'],['dinding','Dinding'],['lantai','Lantai'],['langitLangit','Langit-langit'],
  ['namaPenandatangan','Penandatangan'],['tanggalTandaTangan','Tanggal Tanda Tangan'],
  ['petugasPendata','Petugas Pendata'],['nipPetugasPendata','NIP Petugas'],
  ['pejabatBerwenang','Pejabat Berwenang'],['nipPejabatBerwenang','NIP Pejabat'],
]

function Detail({s}){
  const d=s.data||{}
  return <div className="space-y-3">
    <Rows items={[
      ['Nama Pemohon',s.nama_pemohon],['Telepon',s.telepon],['Alamat',s.alamat],
      ['NOP',s.nop],['Keterangan',s.keterangan],['Catatan Admin',s.catatan_admin],
    ]}/>
    {s.type==='BARU'&&<Rows items={[
      ['Nomor Surat',d.nomor_surat],['Nama Kepala Desa',d.nama_kades],['NIK Pemohon',d.nik_pemohon],
      ['Nama WP Objek',d.objek_nama],['Alamat Objek',d.objek_alamat],
      ['Luas Tanah',d.luas_tanah!==undefined?`${d.luas_tanah} m²`:''],
      ['Luas Bangunan',d.luas_bangunan!==undefined?`${d.luas_bangunan} m²`:''],
    ]}/>}
    {(s.type==='MUTASI'||s.type==='PECAH')&&<>
      <Rows items={[
        ['Dasar',String(d.dasar||'').replaceAll('_',' ')],['Nomor Surat',d.nomor_surat],
        ['Nama Kepala Desa',d.nama_kades],['NIK Pemohon',d.nik_pemohon],
        ['Luas Sebenarnya / Sisa',d.luas_sebenarnya!==undefined?`${d.luas_sebenarnya} m²`:''],
        ['Status Sisa',d.sisa],['Nama Baru (data lama)',d.nama_baru],
      ]}/>
      {d.lama&&<ObjekTable title="Objek Lama" items={[d.lama]}/>}
      <ObjekTable title="Objek Baru" items={d.baru}/>
      <ObjekTable title="Bidang Hasil Pecahan (data lama)" items={d.bidang}/>
    </>}
    {s.type==='SPOP'&&d.spop&&<Rows items={SPOP_LABELS.map(([k,label])=>[label,d.spop[k]])}/>}
    {s.type!=='BARU'&&s.type!=='MUTASI'&&s.type!=='PECAH'&&!(s.type==='SPOP'&&d.spop)&&
      Object.keys(d).length>0&&<Rows items={Object.entries(d)
        .filter(([,v])=>v===null||typeof v!=='object')
        .map(([k,v])=>[k.replaceAll('_',' '),v])}/>}
    {d.sket_path&&<p className="text-sm">
      <a className="action-link text-emerald-800 underline" href={`/pengajuan-masuk/${s.id}/cetak`}
        target="_blank" rel="noopener noreferrer">Sket / denah terlampir, lihat di dokumen cetak</a></p>}
  </div>
}

export default function Index({rows,filters={}}){
  const list=rows?.data||rows||[]
  const [type,setType]=useState(filters.type||'')
  const [status,setStatus]=useState(filters.status||'')
  const [q,setQ]=useState(filters.q||'')
  const [openId,setOpenId]=useState(null)
  const [drafts,setDrafts]=useState({})
  const [savingId,setSavingId]=useState(null)

  const apply=(next={})=>{
    const params={type,status,q,...next}
    Object.keys(params).forEach(k=>{if(!params[k]) delete params[k]})
    router.get('/pengajuan-masuk',params,{preserveState:true,preserveScroll:true,replace:true})
  }
  const draft=s=>drafts[s.id]||{status:s.status,catatan_admin:s.catatan_admin||''}
  const setDraft=(s,patch)=>setDrafts(d=>({...d,[s.id]:{...draft(s),...patch}}))
  const save=s=>{
    setSavingId(s.id)
    router.post(`/pengajuan-masuk/${s.id}`,draft(s),{
      preserveScroll:true,onFinish:()=>setSavingId(null)})
  }

  return <Layout title="Pengajuan Masuk"><Head title="Pengajuan"/>
    <form className="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_220px_220px_auto]"
      onSubmit={e=>{e.preventDefault();apply()}}>
      <div>
        <label htmlFor="filter-q" className="block text-sm font-bold">Pencarian</label>
        <input id="filter-q" className="input mt-1" placeholder="Kode, nama pemohon, atau NOP"
          value={q} onChange={e=>setQ(e.target.value)}/></div>
      <div>
        <label htmlFor="filter-jenis" className="block text-sm font-bold">Jenis</label>
        <select id="filter-jenis" className="input mt-1" value={type}
          onChange={e=>{setType(e.target.value);apply({type:e.target.value})}}>
          {TYPES.map(([v,label])=><option key={v} value={v}>{label}</option>)}</select></div>
      <div>
        <label htmlFor="filter-status" className="block text-sm font-bold">Status</label>
        <select id="filter-status" className="input mt-1" value={status}
          onChange={e=>{setStatus(e.target.value);apply({status:e.target.value})}}>
          <option value="">Semua status</option>
          {STATUSES.map(x=><option key={x} value={x}>{x}</option>)}</select></div>
      <div className="flex items-end gap-2">
        <button type="submit" className="btn btn-green flex-1 lg:flex-none"><Search size={18}/> Cari</button>
        {(type||status||q)&&<button type="button" className="btn btn-light"
          onClick={()=>{setType('');setStatus('');setQ('');router.get('/pengajuan-masuk',{},{preserveState:true,replace:true})}}>
          Reset</button>}
      </div>
    </form>

    <div className="card overflow-x-auto">
      <table className="table">
        <thead><tr>
          <th>Kode</th><th>Jenis</th><th>Pemohon</th><th>NOP</th><th>Status</th><th>Tanggal</th><th>Aksi</th>
        </tr></thead>
        <tbody>
          {list.map(s=>{
            const open=openId===s.id, d=draft(s)
            return <Fragment key={s.id}>
              <tr>
                <td className="font-mono font-bold whitespace-nowrap">{s.code}</td>
                <td>{typeLabel(s.type)}</td>
                <td><span className="font-semibold">{s.nama_pemohon}</span>
                  {s.telepon&&<span className="block text-xs text-slate-600">{s.telepon}</span>}</td>
                <td className="font-mono whitespace-nowrap">{s.nop||'-'}</td>
                <td><span className={`badge ${statusClass(s.status)}`}>{s.status}</span></td>
                <td className="whitespace-nowrap">{fmtDate(s.created_at)}</td>
                <td><div className="flex flex-wrap gap-1">
                  <button type="button" className="btn btn-light" aria-expanded={open}
                    onClick={()=>setOpenId(open?null:s.id)}>
                    Detail {open?<ChevronUp size={16}/>:<ChevronDown size={16}/>}</button>
                  <a className="btn btn-light" href={`/pengajuan-masuk/${s.id}/cetak`}
                    target="_blank" rel="noopener noreferrer"><Printer size={16}/> Cetak</a>
                  {s.type!=='SPOP'&&<a className="btn btn-light" href={`/pengajuan-masuk/${s.id}/docx`}>
                    <FileDown size={16}/> DOCX</a>}
                </div></td>
              </tr>
              {open&&<tr key={`${s.id}-detail`}>
                <td colSpan="7" className="bg-slate-50">
                  <Detail s={s}/>
                  <div className="mt-4 grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-[220px_1fr_auto] sm:items-end">
                    <div>
                      <label htmlFor={`status-${s.id}`} className="block text-sm font-bold">Ubah Status</label>
                      <select id={`status-${s.id}`} className="input mt-1" value={d.status}
                        onChange={e=>setDraft(s,{status:e.target.value})}>
                        {STATUSES.map(x=><option key={x} value={x}>{x}</option>)}</select></div>
                    <div>
                      <label htmlFor={`catatan-${s.id}`} className="block text-sm font-bold">Catatan Admin</label>
                      <textarea id={`catatan-${s.id}`} className="input mt-1" rows="2"
                        placeholder="Catatan untuk warga, tampil di halaman cek status"
                        value={d.catatan_admin} onChange={e=>setDraft(s,{catatan_admin:e.target.value})}/></div>
                    <button type="button" className="btn btn-green" disabled={savingId===s.id}
                      onClick={()=>save(s)}>{savingId===s.id?'Menyimpan...':'Simpan'}</button>
                  </div>
                </td>
              </tr>}
            </Fragment>})}
          {!list.length&&<tr><td colSpan="7" className="py-12 text-center">
            <p className="font-extrabold text-slate-700">Belum ada pengajuan masuk.</p>
            <p className="mt-1 text-sm text-slate-600">
              {type||status||q?'Tidak ada hasil untuk filter ini. Coba ubah pencarian atau reset filter.'
                :'Pengajuan warga dari portal akan muncul di sini.'}</p>
          </td></tr>}
        </tbody>
      </table>
    </div>

    {rows?.links?.length>1&&<nav aria-label="Halaman pengajuan" className="mt-4 flex flex-wrap gap-1">
      {rows.links.map((l,i)=>l.url
        ?<Link key={i} href={l.url} preserveScroll
            className={`btn ${l.active?'btn-green':'btn-light'}`}
            dangerouslySetInnerHTML={{__html:l.label}}/>
        :<span key={i} className="btn btn-light opacity-50" dangerouslySetInnerHTML={{__html:l.label}}/>)}
    </nav>}
  </Layout>
}
