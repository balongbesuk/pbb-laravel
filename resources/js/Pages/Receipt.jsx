import { Head } from '@inertiajs/react'
import { rp } from '../Layout'
export default function Receipt({tax,config,hasEsppt}){
 return <div className="min-h-screen bg-slate-200 p-4"><Head title="Kwitansi"/>
 <div className="no-print max-w-md mx-auto mb-4 flex flex-wrap gap-2"><button className="btn btn-green flex-1" onClick={()=>window.print()}>Cetak</button>
 <a href={`/kwitansi/${tax.id}/pdf`} className="btn flex-1">Unduh PDF</a>
 {hasEsppt&&<a href={`/esppt/${tax.id}/unduh`} className="btn flex-1">Unduh E-SPPT</a>}
 <a href="/" className="btn btn-light">Portal</a></div>
 <article className="receipt bg-white max-w-md mx-auto p-6 shadow-md" style={{minHeight:'148mm'}}>
  <header className="text-center border-b-2 border-slate-900 pb-3">
   <div className="text-xs uppercase tracking-wide">Pemerintah Desa {config.nama_desa}</div>
   <div className="text-xs">Kecamatan {config.kecamatan} · Kabupaten {config.kabupaten}</div>
   <h1 className="text-xl font-black uppercase mt-2">Bukti Pembayaran PBB</h1>
   <div className="text-xs">Tahun Pajak {tax.tahun}</div></header>
  <dl className="py-4 space-y-2 text-sm">
   {[['NOP',tax.nop],['Nama WP',tax.nama_wp],['Alamat Objek',tax.alamat_objek],['Luas',`Tanah ${tax.luas_tanah} m² · Bangunan ${tax.luas_bangunan} m²`],
   ['Ketetapan',rp(tax.ketetapan)],['Denda',rp(tax.denda)],['Dibayar',rp(tax.pembayaran)],['Tanggal Bayar',tax.tanggal_bayar||'-'],['Tempat Bayar',tax.tempat_bayar||'-'],['Petugas',tax.penarik?.name||'-']].map(([k,v])=>
   <div key={k} className="flex justify-between gap-4"><dt className="text-slate-500">{k}</dt><dd className="font-bold text-right">{v}</dd></div>)}
  </dl>
  <div className="text-center border-2 border-emerald-700 text-emerald-800 font-black uppercase tracking-wide py-2 rounded">Lunas</div>
  {tax.penarik?.has_signature&&<div className="mt-6 text-right text-sm">
   <div className="text-slate-600">Petugas Penarik,</div>
   <img src={`/tanda-tangan/${tax.penarik.id}`} alt="Tanda tangan petugas" width={160} height={64} className="h-16 w-auto ml-auto my-1"/>
   <div className="font-bold underline">{tax.penarik.name}</div></div>}
  <footer className="text-center text-xs text-slate-500 mt-6">Dokumen ini dicetak dari PBB Manager Desa {config.nama_desa}.<br/>Simpan sebagai bukti pembayaran.</footer>
 </article></div>
}
