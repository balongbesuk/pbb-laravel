import { useState } from 'react'
import { Link, router, usePage } from '@inertiajs/react'
import { LayoutDashboard, Database, Users, Settings, Archive, LogOut, Landmark, Map, FileText, ArrowLeftRight, ScrollText, FolderArchive, BarChart3, Bell, UserRound, MapPinned, Menu, X } from 'lucide-react'
export const rp = n => 'Rp' + Number(n||0).toLocaleString('id-ID')
export const statusBadge = s => <span className={`badge ${s==='LUNAS'?'bg-emerald-100 text-emerald-800':s==='TIDAK_TERBIT'?'bg-zinc-200 text-zinc-700':s==='SUSPEND'?'bg-rose-100 text-rose-800':'bg-amber-100 text-amber-800'}`}>{s==='LUNAS'?'Lunas':s==='TIDAK_TERBIT'?'Tidak Terbit':s==='SUSPEND'?'Sengketa':'Blm Lunas'}</span>

// Shell admin modern government: topbar identitas penuh di atas, sidebar
// berkelompok di bawahnya, kepala halaman terpisah, nav bawah di HP.
export default function Layout({children,title,subtitle,actions}) {
  const {auth,village,flash,notificationsUnread}=usePage().props; const u=auth.user
  const [open,setOpen]=useState(false)
  const groups=[
    ['Utama',[['/dashboard','Dashboard',LayoutDashboard],['/data-pajak','Data Pajak',Database],['/peta','Peta GIS',Map],['/arsip','Arsip E-SPPT',FolderArchive],['/riwayat','Riwayat',BarChart3],['/laporan-gis','Laporan GIS',Map]]],
    ['Layanan',[['/transfer','Transfer',ArrowLeftRight],...(u?.role!=='PENGGUNA'?[['/laporan','Laporan',BarChart3]]:[]),['/notifikasi','Notifikasi',Bell],['/profil','Profil',UserRound]]],
    ...(u?.role==='ADMIN'?[['Admin',[['/penugasan-wilayah','Penugasan',MapPinned],['/pengajuan-masuk','Pengajuan',FileText],['/log-aktivitas','Log Aktivitas',ScrollText],['/pengguna','Pengguna',Users],['/backup','Backup',Archive],['/pengaturan','Pengaturan',Settings]]]]:[])]
  const isActive=href=>location.pathname.startsWith(href)
  const desa=`Desa ${village?.nama_desa||''}${village?.kecamatan?` · Kec. ${village.kecamatan}`:''}${village?.kabupaten?` · ${village.kabupaten}`:''}`
  const nav=<nav aria-label="Menu utama" className="overflow-y-auto flex-1 min-h-0 pb-4">
    {groups.map(([label,menus])=><div key={label}>
      <div className="nav-group-label">{label}</div>
      {menus.map(([href,label2,Icon])=>
        <Link key={href} href={href} onClick={()=>setOpen(false)} aria-current={isActive(href)?'page':undefined}
          className={`nav-link ${isActive(href)?'active':''}`}><Icon size={19} aria-hidden="true"/>{label2}
          {href==='/notifikasi'&&notificationsUnread>0&&<span className="ml-auto bg-rose-700 text-white text-xs font-extrabold rounded-full px-2 py-0.5">{notificationsUnread}</span>}</Link>)}
    </div>)}
  </nav>
  const bottom=[['/dashboard','Dashboard',LayoutDashboard],['/data-pajak','Data',Database],['/peta','Peta',Map],['/notifikasi','Notif',Bell]]
  return <div className="min-h-screen flex flex-col" onKeyDown={e=>e.key==='Escape'&&setOpen(false)}>
    <a href="#konten" className="sr-only focus:not-sr-only focus:absolute focus:z-[60] focus:bg-white focus:p-3 focus:font-bold">Lewati ke konten</a>
    <header className="admin-topbar no-print">
      <div className="bar">
        <button className="topbar-btn lg:hidden -ml-2" aria-label="Buka menu" aria-expanded={open} onClick={()=>setOpen(true)}><Menu size={20}/><span className="hidden sm:inline">Menu</span></button>
        <div className="brand-mark !bg-white/15 !w-10 !h-10"><Landmark size={21} aria-hidden="true"/></div>
        <div className="min-w-0 flex-1">
          <div className="brand-name">PBB Manager</div>
          <div className="hidden sm:block text-xs text-emerald-100 truncate">{desa}</div>
        </div>
        <div className="ml-auto flex items-center gap-1">
          <Link href="/notifikasi" className="topbar-btn relative" aria-label="Notifikasi"><Bell size={19}/>
            {notificationsUnread>0&&<span className="absolute top-1 right-1 bg-rose-600 text-white text-[11px] font-extrabold rounded-full px-1.5 py-px">{notificationsUnread}</span>}</Link>
          <div className="topbar-user pl-2">
            {u?.has_avatar?<img src={`/avatar/${u.id}`} alt="" width={32} height={32} className="w-8 h-8 rounded-full object-cover"/>
              :<div className="w-8 h-8 rounded-full bg-emerald-100 text-emerald-900 grid place-items-center font-extrabold">{(u?.name||'?').slice(0,1).toUpperCase()}</div>}
            <div className="hidden md:block leading-tight"><div className="font-bold">{u?.name}</div>
              <div className="text-[11px] uppercase tracking-wide text-emerald-200">{u?.role}</div></div>
          </div>
          <button onClick={()=>router.post('/logout')} className="topbar-btn"><LogOut size={18}/><span className="hidden sm:inline">Keluar</span></button>
        </div>
      </div>
    </header>
    <div className="flex flex-1 min-h-0 items-stretch">
      <aside className="sidebar no-print hidden lg:flex lg:flex-col lg:w-60 shrink-0 sticky top-[57px] h-[calc(100dvh-57px)]">{nav}</aside>
      {open&&<div className="no-print fixed inset-0 z-50 lg:hidden">
        <div className="absolute inset-0 bg-slate-950/60" onClick={()=>setOpen(false)}/>
        <aside className="sidebar absolute inset-y-0 left-0 w-72 max-w-[85vw] flex flex-col">
          <div className="flex items-center gap-3 px-4 py-3 border-b border-slate-200">
            <div className="brand-mark !w-9 !h-9"><Landmark size={19}/></div>
            <div className="min-w-0"><div className="font-extrabold leading-tight">PBB Manager</div>
              <div className="text-xs text-slate-600 truncate">{desa}</div></div>
            <button className="ml-auto p-2 min-w-11 min-h-11" aria-label="Tutup menu" onClick={()=>setOpen(false)}><X/></button>
          </div>
          {nav}
          <div className="border-t border-slate-200 px-4 py-3 text-sm">
            <b>{u?.name}</b> <span className="text-emerald-800 font-bold text-xs uppercase">{u?.role}</span>
          </div>
        </aside></div>}
      <div className="flex-1 min-w-0 flex flex-col pb-20 lg:pb-0">
        <div className="page-head no-print"><div className="inner">
          <div className="min-w-0">
            <div className="crumb">{desa}</div>
            {title&&<h1 className="page-title">{title}</h1>}
            {subtitle&&<p className="text-sm text-slate-600 mt-1 max-w-2xl">{subtitle}</p>}
          </div>
          {actions&&<div className="ml-auto flex flex-wrap gap-2">{actions}</div>}
        </div></div>
        <main id="konten" className="flex-1 w-full max-w-[1400px] mx-auto p-4 sm:p-6">
          {flash?.success&&<div role="status" className="mb-4 rounded-md bg-emerald-50 border border-emerald-300 text-emerald-900 p-4 font-semibold">{flash.success}</div>}
          {flash?.error&&<div role="alert" className="mb-4 rounded-md bg-rose-50 border border-rose-300 text-rose-900 p-4 font-semibold">{flash.error}</div>}
          {children}
        </main>
      </div>
    </div>
    <nav className="bottom-nav no-print" aria-label="Menu bawah">
      {bottom.map(([href,label,Icon])=><Link key={href} href={href} aria-current={isActive(href)?'page':undefined}
        className={isActive(href)?'active':''}><Icon size={21} aria-hidden="true"/>{label}
        {href==='/notifikasi'&&notificationsUnread>0&&<span className="sr-only">({notificationsUnread} belum dibaca)</span>}</Link>)}
      <button onClick={()=>setOpen(true)} aria-expanded={open}><Menu size={21} aria-hidden="true"/>Menu</button>
    </nav>
  </div>
}
