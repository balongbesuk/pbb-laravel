import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { Landmark } from 'lucide-react'

// Login belah dua: panel identitas desa di kiri, formulir di kanan.
export default function Login(){
 const {village,errors}=usePage().props
 const form=useForm({username:'',password:'',remember:false})
 const desa=`Desa ${village?.nama_desa||''}`
 const wilayah=[village?.kecamatan&&`Kecamatan ${village.kecamatan}`,village?.kabupaten].filter(Boolean).join(' · ')
 return <div className="login-split"><Head title="Login Petugas"/>
  <section className="login-side">
   <div className="flex items-center gap-3">
    <div className="brand-mark !bg-white/15"><Landmark size={24} aria-hidden="true"/></div>
    <div><div className="brand-name">PBB Manager</div>
     <div className="text-sm text-emerald-100">{desa}{wilayah?` · ${wilayah}`:''}</div></div>
   </div>
   <div>
    <h1 className="text-[1.4rem] sm:text-4xl font-extrabold leading-tight max-w-md">Ruang kerja petugas PBB {desa}</h1>
    <p className="mt-3 text-emerald-100 max-w-md">Kelola data pajak, catat pembayaran, pantau realisasi per wilayah, dan proses pengajuan warga.</p>
    <dl className="hero-facts">
     <div><dt>Tahun pajak</dt><dd>{village?.tahun_pajak||'-'}</dd></div>
     <div><dt>Jatuh tempo</dt><dd>{village?.jatuh_tempo||'-'}</dd></div>
    </dl>
   </div>
   <Link href="/" className="inline-flex items-center min-h-11 font-semibold text-white underline underline-offset-4">Kembali ke portal warga</Link>
  </section>
  <main className="login-main">
   <form onSubmit={e=>{e.preventDefault();form.post('/login')}} className="w-full max-w-sm space-y-4">
    <div>
     <h2 className="text-2xl font-extrabold">Login petugas</h2>
     <p className="text-sm text-slate-600 mt-1">Masuk dengan akun admin atau petugas penarik.</p>
    </div>
    <label className="block text-sm font-bold">Username
     <input className="input mt-1" value={form.data.username} onChange={e=>form.setData('username',e.target.value)} autoComplete="username" required/></label>
    <label className="block text-sm font-bold">Password
     <input type="password" className="input mt-1" value={form.data.password} onChange={e=>form.setData('password',e.target.value)} autoComplete="current-password" required/></label>
    {errors.username&&<p className="text-rose-700 text-sm font-semibold" role="alert">{errors.username}</p>}
    <label className="flex items-center gap-2 text-sm min-h-11">
     <input type="checkbox" checked={form.data.remember} onChange={e=>form.setData('remember',e.target.checked)}/>Ingat saya di perangkat ini</label>
    <button className="btn btn-green w-full !h-12" disabled={form.processing}>{form.processing?'Masuk…':'Masuk'}</button>
   </form>
  </main>
 </div>
}
