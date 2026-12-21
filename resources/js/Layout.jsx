import { useState } from 'react'
import { Link, router, usePage } from '@inertiajs/react'
import { LayoutDashboard, Database, Users, Settings, Archive, LogOut, Landmark, Map, FileText, ArrowLeftRight, ScrollText, FolderArchive, BarChart3, Bell, UserRound, MapPinned, Menu, X, ChevronRight } from 'lucide-react'
export const rp = n => 'Rp' + Number(n||0).toLocaleString('id-ID')
export const statusBadge = s => <span className={`badge ${s==='LUNAS'?'bg-emerald-100 text-emerald-800':s==='TIDAK_TERBIT'?'bg-zinc-200 text-zinc-700':s==='SUSPEND'?'bg-rose-100 text-rose-800':'bg-amber-100 text-amber-800'}`}>{s==='LUNAS'?'Lunas':s==='TIDAK_TERBIT'?'Tidak Terbit':s==='SUSPEND'?'Sengketa':'Blm Lunas'}</span>
export default function Layout({children,title}) {
  const {auth,village,flash,notificationsUnread}=usePage().props; const u=auth.user
  const [open,setOpen]=useState(false)
  const groups=[
    ['Utama',[['/dashboard','Dashboard',LayoutDashboard],['/data-pajak','Data Pajak',Database],['/peta','Peta GIS',Map],['/arsip','Arsip E-SPPT',FolderArchive],['/riwayat','Riwayat',BarChart3],['/laporan-gis','Laporan GIS',Map]]],
    ['Layanan',[['/transfer','Transfer',ArrowLeftRight],...(u?.role!=='PENGGUNA'?[['/laporan','Laporan',BarChart3]]:[]),['/notifikasi','Notifikasi',Bell],['/profil','Profil',UserRound]]],
    ...(u?.role==='ADMIN'?[['Admin',[['/penugasan-wilayah','Penugasan',MapPinned],['/pengajuan-masuk','Pengajuan',FileText],['/log-aktivitas','Log Aktivitas',ScrollText],['/pengguna','Pengguna',Users],['/backup','Backup',Archive],['/pengaturan','Pengaturan',Settings]]]]:[])]
  const active=groups.flatMap(([,m])=>m).find(([href])=>location.pathname.startsWith(href))
  const nav=<>
    <div className="p-5 flex items-center gap-3">
      <div className="bg-emerald-700 text-white rounded-xl p-2.5"><Landmark size={22}/></div>
      <div className="min-w-0"><div className="font-black tracking-tight text-white leading-tight">PBB Manager</div>
      <div className="text-xs text-blue-200 truncate">Desa {village?.nama_desa||''}{village?.kecamatan?` · ${village.kecamatan}`:''}</div></div>
      <button className="ml-auto lg:hidden text-slate-300 p-2" aria-label="Tutup menu" onClick={()=>setOpen(false)}><X/></button></div>
    <nav className="px-3 pb-2 flex flex-col gap-4 overflow-y-auto flex-1 min-h-0" aria-label="Menu utama">
      {groups.map(([label,menus])=><div key={label}>
        <div className="px-3 pb-1.5 text-xs font-bold uppercase tracking-wide text-slate-300">{label}</div>
        <div className="flex flex-col gap-1">{menus.map(([href,label2,Icon])=>
          <Link key={href} href={href} onClick={()=>setOpen(false)} aria-current={location.pathname.startsWith(href)?'page':undefined}
            className={`nav-link ${location.pathname.startsWith(href)?'active':''}`}><Icon size={19}/>{label2}
            {href==='/notifikasi'&&notificationsUnread>0&&<span className="ml-auto bg-rose-700 text-white text-xs font-black rounded-full px-2 py-0.5">{notificationsUnread}</span>}</Link>)}</div></div>)}
    </nav>
    <div className="px-3 pb-3 shrink-0"><button onClick={()=>router.post('/logout')} className="nav-link w-full text-left"><LogOut size={19}/>Keluar</button></div>
    <div className="shrink-0 flex items-center gap-3 px-5 py-4 text-xs text-blue-200 border-t border-white/10">
      {u?.has_avatar?<img src={`/avatar/${u.id}`} alt="" width={36} height={36} className="w-9 h-9 rounded-full object-cover ring-2 ring-emerald-400/60"/>
        :<div className="w-9 h-9 rounded-full bg-emerald-500/20 text-emerald-300 grid place-items-center font-black">{(u?.name||'?').slice(0,1).toUpperCase()}</div>}
      <div className="min-w-0"><div className="text-white font-bold truncate">{u?.name}</div><b className="text-emerald-300">{u?.role}</b></div></div>
  </>
  return <div className="min-h-screen lg:flex" onKeyDown={e=>e.key==='Escape'&&setOpen(false)}>
    <a href="#konten" className="sr-only focus:not-sr-only focus:absolute focus:z-[60] focus:bg-white focus:p-3 focus:font-bold">Lewati ke konten</a>
    <aside className="sidebar no-print hidden lg:flex lg:flex-col lg:w-64 lg:h-screen lg:sticky lg:top-0 shrink-0">{nav}</aside>
    {open&&<div className="no-print fixed inset-0 z-50 lg:hidden">
      <div className="absolute inset-0 bg-slate-950/60" onClick={()=>setOpen(false)}/>
      <aside className="sidebar absolute inset-y-0 left-0 w-72 max-w-[85vw] flex flex-col shadow-md">{nav}</aside></div>}
    <div className="flex-1 min-w-0 flex flex-col">
      <header className="no-print sticky top-0 z-40 bg-white border-b border-slate-200">
        <div className="flex items-center gap-3 px-4 sm:px-6 py-3 max-w-[1400px] mx-auto w-full">
          <button className="lg:hidden p-2 -ml-2 text-slate-700 min-w-11 min-h-11" aria-label="Buka menu" aria-expanded={open} onClick={()=>setOpen(true)}><Menu/></button>
          <div className="min-w-0">
            <div className="flex items-center gap-1 text-xs text-slate-500 font-semibold">PBB Manager <ChevronRight size={13}/> <span className="text-emerald-700">{active?.[1]||'Panel'}</span></div>
            {title&&<h1 className="text-lg sm:text-xl font-black tracking-tight truncate">{title}</h1>}
          </div>
          <Link href="/notifikasi" className="ml-auto relative p-2.5 rounded-xl hover:bg-slate-100 text-slate-600" aria-label="Notifikasi"><Bell size={20}/>
            {notificationsUnread>0&&<span className="absolute -top-0.5 -right-0.5 bg-rose-700 text-white text-xs font-black rounded-full px-1.5 py-0.5">{notificationsUnread}</span>}</Link>
        </div></header>
      <main id="konten" className="flex-1 p-4 sm:p-6 max-w-[1400px] mx-auto w-full">
        {flash?.success&&<div role="status" className="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 font-semibold">{flash.success}</div>}
        {flash?.error&&<div role="alert" className="mb-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 p-4 font-semibold">{flash.error}</div>}
        {children}
      </main></div></div>
}
