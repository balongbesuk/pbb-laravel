import { Head, useForm } from '@inertiajs/react'
export default function Install({ checks, tahun }) {
  const f = useForm({ nama_desa:'', kecamatan:'', kabupaten:'', tahun_pajak:tahun, name:'', username:'admin', password:'', password_confirmation:'' })
  const field = (k,label,type='text') => <label className="block text-sm font-semibold">{label}
    <input className="input mt-1 w-full" type={type} autoComplete={k.includes('password')?'new-password':k==='username'?'username':'off'} value={f.data[k]} onChange={e=>f.setData(k,e.target.value)} required={k!=='kecamatan'&&k!=='kabupaten'} />
    {f.errors[k] && <span className="text-rose-600 text-xs">{f.errors[k]}</span>}</label>
  return <div className="min-h-screen bg-[#f4f6f4] flex items-center justify-center p-4"><Head title="Install PBB" />
    <form onSubmit={e=>{e.preventDefault();f.post('/install')}} className="bg-white rounded-xl p-6 w-full max-w-lg space-y-4">
      <h1 className="text-2xl font-extrabold">Install PBB Manager</h1>
      <p className="text-sm text-slate-600">Satu halaman saja: isi desa + akun admin, langsung masuk dashboard. Wizard ini mati sendiri sesudah install.</p>
      <ul className="text-sm space-y-1">{checks.map(c=><li key={c.label}>{c.ok?'✅':'❌'} {c.label}</li>)}</ul>
      {field('nama_desa','Nama desa')}{field('kecamatan','Kecamatan')}{field('kabupaten','Kabupaten')}
      {field('tahun_pajak','Tahun pajak','number')}
      <hr/>{field('name','Nama admin')}{field('username','Username admin')}
      {field('password','Password admin (min 12)','password')}{field('password_confirmation','Ulangi password','password')}
      <button className="btn btn-green w-full" disabled={f.processing}>Install & Masuk</button>
    </form></div>
}
