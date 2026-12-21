import Layout from '../Layout'
import { Head, router, usePage } from '@inertiajs/react'
import { useEffect, useState } from 'react'

const urlB64ToUint8 = base64 => {
  const pad = '='.repeat((4 - base64.length % 4) % 4)
  const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'))
  return Uint8Array.from([...raw].map(c => c.charCodeAt(0)))
}
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content

export default function Notifications({ configured, publicKey, subscriptions }) {
  const { auth } = usePage().props
  const [state, setState] = useState('memeriksa')
  const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window

  const refresh = async () => {
    if (!supported) return setState('tidak-didukung')
    const reg = await navigator.serviceWorker.getRegistration()
    const sub = reg && await reg.pushManager.getSubscription()
    setState(sub ? 'aktif' : Notification.permission === 'denied' ? 'ditolak' : 'belum')
  }
  useEffect(() => { refresh() }, [])

  const enable = async () => {
    try {
      const perm = await Notification.requestPermission()
      if (perm !== 'granted') return refresh()
      const reg = await navigator.serviceWorker.register('/sw.js')
      await navigator.serviceWorker.ready
      const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlB64ToUint8(publicKey) })
      const r = await fetch('/notifikasi/langganan', {
        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify(sub.toJSON()),
      })
      if (!r.ok) throw new Error(r.status)
      await refresh(); router.reload({ only: ['subscriptions'] })
    } catch (e) { setState('gagal') }
  }
  const disable = async () => {
    const reg = await navigator.serviceWorker.getRegistration()
    const sub = reg && await reg.pushManager.getSubscription()
    if (sub) {
      await fetch('/notifikasi/langganan', {
        method: 'DELETE', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify({ endpoint: sub.endpoint }),
      })
      await sub.unsubscribe()
    }
    await refresh(); router.reload({ only: ['subscriptions'] })
  }

  return <Layout title="Notifikasi Push"><Head title="Notifikasi" />
    <div className="card p-6 mb-5">
      {!configured && <p className="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 p-4 font-semibold mb-4">
        Kunci VAPID belum diisi. Admin server menjalankan <code>php artisan push:vapid</code> lalu mengisi hasilnya ke .env.</p>}
      <p className="mb-1">Status perangkat ini: <b>{state}</b></p>
      <p className="text-sm text-slate-600 mb-4">Notifikasi terkirim untuk permintaan transfer WP dan pengajuan SPOP/LSPOP/mutasi baru.
        Push web butuh HTTPS (atau localhost).</p>
      <div className="flex gap-3 flex-wrap">
        {state !== 'aktif'
          ? <button className="btn btn-green" disabled={!configured || !supported} onClick={enable}>Aktifkan di Perangkat Ini</button>
          : <button className="btn btn-red" onClick={disable}>Matikan di Perangkat Ini</button>}
        <button className="btn" disabled={!configured} onClick={() => router.post('/notifikasi/uji')}>Kirim Notifikasi Uji</button>
      </div>
    </div>
    <div className="card overflow-x-auto"><table className="table w-full"><thead><tr>
      <th>Pengguna</th><th>Perangkat</th><th>Terdaftar</th></tr></thead>
      <tbody>{subscriptions.map(s => <tr key={s.id}><td className="font-bold">{s.user?.name || auth.user.name}</td>
        <td className="text-sm text-slate-600">{s.user_agent || '-'}</td><td>{new Date(s.created_at).toLocaleString('id-ID')}</td></tr>)}
        {!subscriptions.length && <tr><td colSpan="3" className="text-slate-500">Belum ada perangkat terdaftar.</td></tr>}</tbody></table></div>
  </Layout>
}
