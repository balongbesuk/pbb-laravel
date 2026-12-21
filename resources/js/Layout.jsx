import { Link, router, usePage } from '@inertiajs/react'
import { LayoutDashboard, Database, Users, Settings, Archive, LogOut, Landmark, Map, FileText, ArrowLeftRight, ScrollText, FolderArchive, BarChart3, Bell, UserRound, MapPinned } from 'lucide-react'
export const rp = n => 'Rp' + Number(n||0).toLocaleString('id-ID')
export const statusBadge = s => <span className={`badge ${s==='LUNAS'?'bg-emerald-500':s==='TIDAK_TERBIT'?'bg-zinc-500':s==='SUSPEND'?'bg-rose-500':'bg-amber-500'}`}>{s==='LUNAS'?'Lunas':s==='TIDAK_TERBIT'?'Tidak Terbit':s==='SUSPEND'?'Sengketa':'Blm Lunas'}</span>
export default function Layout({children,title}) {
  const {auth,village,flash,notificationsUnread}=usePage().props; const u=auth.user
  const menus=[['/dashboard','Dashboard',LayoutDashboard],['/data-pajak','Data Pajak',Database],
    ['/peta','Peta GIS',Map],['/arsip','Arsip E-SPPT',FolderArchive],['/transfer','Transfer',ArrowLeftRight],
    ...(u?.role!=='PENGGUNA'?[['/laporan','Laporan',BarChart3]]:[]),['/notifikasi','Notifikasi',Bell],['/profil','Profil',UserRound],
    ...(u?.role==='ADMIN'?[['/penugasan-wilayah','Penugasan',MapPinned],['/pengajuan-masuk','Pengajuan',FileText],['/log-aktivitas','Log Aktivitas',ScrollText],['/pengguna','Pengguna',Users],['/backup','Backup',Archive],['/pengaturan','Pengaturan',Settings]]:[])]
  return <div className="min-h-screen lg:flex">
    <aside className="no-print bg-[#0A192F] text-white lg:w-64 lg:min-h-screen shrink-0">
      <div className="p-5 flex items-center gap-3"><div className="bg-emerald-500 rounded-xl p-2"><Landmark/></div>
        <div><div className="font-black tracking-tight">PBB Manager</div><div className="text-xs text-blue-200/70">Desa {village?.nama_desa||''}</div></div></div>
      <nav className="px-3 pb-4 flex lg:flex-col gap-1 overflow-x-auto">
        {menus.map(([href,label,Icon])=><Link key={href} href={href} className={`flex items-center gap-3 px-3 py-3 rounded-xl whitespace-nowrap hover:bg-white/10 ${location.pathname.startsWith(href)?'bg-white/10 font-bold':''}`}><Icon size={19}/>{label}
          {href==='/notifikasi'&&notificationsUnread>0&&<span className="ml-auto bg-rose-500 text-white text-[11px] font-black rounded-full px-2 py-0.5">{notificationsUnread}</span>}</Link>)}
        <button onClick={()=>router.post('/logout')} className="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/10 whitespace-nowrap"><LogOut size={19}/>Keluar</button>
      </nav>
      <div className="hidden lg:flex items-center gap-3 px-5 py-4 text-xs text-blue-200/70 border-t border-white/10">
        {u?.has_avatar&&<img src={`/avatar/${u.id}`} alt="" className="w-9 h-9 rounded-full object-cover"/>}
        <div>{u?.name}<br/><b>{u?.role}</b></div></div>
    </aside>
    <main className="flex-1 p-4 sm:p-6 max-w-[1400px] mx-auto w-full">
      {title&&<h1 className="text-2xl font-black tracking-tight mb-5">{title}</h1>}
      {flash?.success&&<div className="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 font-semibold">{flash.success}</div>}
      {flash?.error&&<div className="mb-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 p-4 font-semibold">{flash.error}</div>}
      {children}
    </main></div>
}
