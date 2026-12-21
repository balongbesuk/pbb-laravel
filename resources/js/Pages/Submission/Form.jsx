import { Head, Link, router, usePage } from '@inertiajs/react'
import { useEffect, useMemo, useRef, useState } from 'react'
import { Check, ChevronLeft, ChevronRight, FileDown, Landmark, Printer, SearchCheck, Send, Trash2, TriangleAlert, Upload } from 'lucide-react'

// Wizard pengajuan warga meniru alur Next.js: SPPT baru, mutasi/pecah, SPOP/LSPOP.
// Dokumen preview dan cetak dibuat server lewat POST /pengajuan/preview.

const sanitizeText=(v,max=120)=>(v||'').replace(/[<>]/g,'').replace(/[\u0000-\u001F\u007F]/g,'').replace(/\s+/g,' ').trimStart().slice(0,max)
const upper=(v,max)=>sanitizeText((v||'').toUpperCase(),max)
const digits=(v,max)=>(v||'').replace(/\D/g,'').slice(0,max)
const nomorSuratClean=(v,max)=>sanitizeText((v||'').toUpperCase().replace(/[^A-Z0-9\s./-]/g,''),max)
const nopClean=v=>(v||'').replace(/[^0-9.-]/g,'').slice(0,24)
const num=v=>Number(v)||0

function Field({id,label,children,hint,className=''}){
  return <div className={className}>
    <label htmlFor={id} className="block text-sm font-bold text-slate-800">{label}</label>
    {children}
    {hint&&<p className="mt-1 text-xs text-slate-600">{hint}</p>}
  </div>
}

function ChoiceGroup({label,options,value,onChange,cols='grid-cols-2 sm:grid-cols-3'}){
  return <fieldset>
    <legend className="text-sm font-bold text-slate-800">{label}</legend>
    <div role="radiogroup" aria-label={label} className={`mt-1 grid gap-2 ${cols}`}>
      {options.map(o=><button key={o.value} type="button" role="radio" aria-checked={value===o.value}
        onClick={()=>onChange(o.value)}
        className={`min-h-11 rounded-xl border px-3 py-2 text-sm font-bold transition-colors ${value===o.value
          ?'border-emerald-800 bg-emerald-800 text-white'
          :'border-slate-300 bg-slate-100 text-slate-700 hover:bg-slate-200'}`}>{o.label}</button>)}
    </div>
  </fieldset>
}

function Steps({labels,step,skipped}){
  return <ol aria-label="Langkah pengisian" className="step-list">
    {labels.map((label,i)=>{
      const n=i+1, done=step>n, active=step===n, skip=skipped===n
      return <li key={label} data-state={active?'active':done?'done':'todo'} aria-current={active?'step':undefined}>
        <span className="step-dot">{done&&!skip?<Check size={15}/>:n}</span>
        <span className="step-name">{label}{skip&&done?' (dilewati)':''}</span>
      </li>})}
  </ol>
}

const DASAR=[{value:'JUAL_BELI',label:'Jual Beli'},{value:'HIBAH',label:'Hibah'},{value:'WARIS',label:'Waris'}]
const TRANSAKSI=[{value:'PEREKAMAN',label:'Perekaman'},{value:'PEMUTAKHIRAN',label:'Pemutakhiran'},{value:'PENGHAPUSAN',label:'Penghapusan'}]
const JENIS_TANAH=[
  {value:'TANAH_BANGUNAN',label:'Tanah + Bangunan'},{value:'KAVLING_SIAP_BANGUN',label:'Kavling Siap Bangun'},
  {value:'TANAH_KOSONG',label:'Tanah Kosong'},{value:'FASILITAS_UMUM',label:'Fasilitas Umum'}]
const STATUS_SUBJEK=['PEMILIK','PENYEWA','PENGELOLA','PEMAKAI','SENGKETA'].map(v=>({value:v,label:v.charAt(0)+v.slice(1).toLowerCase()}))
const PEKERJAAN=[{value:'PNS',label:'PNS'},{value:'TNI',label:'TNI / POLRI'},{value:'PENSIUNAN',label:'Pensiunan'},{value:'BADAN',label:'Badan'},{value:'LAINNYA',label:'Lainnya'}]
const JENIS_BANGUNAN=[
  ['PERUMAHAN','Perumahan'],['PERKANTORAN','Perkantoran'],['PABRIK','Pabrik'],['TOKO','Toko / Ruko'],
  ['RUMAH_SAKIT','RS / Klinik'],['OLAHRAGA','Olahraga'],['HOTEL','Hotel / Wisma'],['BENGKEL','Bengkel / Gd.'],
  ['GEDUNG_PEMERINTAH','Gedung Pem.'],['LAINNYA','Lain-lain'],['BANGUNAN_TIDAK_KENA_PAJAK','Bng. Non Pajak'],
  ['BANGUN_PARKIR','Bangunan Parkir'],['APARTEMEN','Apartemen'],['POMPA_BENSIN','Pompa Bensin'],
  ['TANGKI_MINYAK','Tangki Minyak'],['GEDUNG_SEKOLAH','Gedung Sekolah'],
].map(([value,label])=>({value,label}))
const KATEGORI_BANGUNAN=[
  {id:'kondisi',label:'Kondisi Pada Umumnya',options:[['SANGAT_BAIK','Sangat Baik'],['BAIK','Baik'],['SEDANG','Sedang'],['JELEK','Jelek']]},
  {id:'konstruksi',label:'Konstruksi',options:[['BAJA','Baja'],['BETON','Beton'],['BATU_BATA','Batu Bata'],['KAYU','Kayu']]},
  {id:'atap',label:'Atap',options:[['DECRABON','Decrabor/Beton'],['GENTENG_BETON','Gtg Beton'],['GENTENG_BIASA','Gtg Biasa/Sirap'],['ASBES','Asbes'],['SENG','Seng']]},
  {id:'dinding',label:'Dinding',options:[['KACA','Kaca/Alumunium'],['BETON','Beton'],['BATA','Bata/Conblok'],['KAYU','Kayu'],['SENG','Seng'],['TANPA_DINDING','Tanpa Dinding']]},
  {id:'lantai',label:'Lantai',options:[['MARMER','Marmer'],['KERAMIK','Keramik'],['TERASO','Teraso'],['UBIN','Ubin PC/Papan'],['SEMEN','Semen']]},
  {id:'langitLangit',label:'Langit-langit',options:[['AKUSTIK','Akustik/Jati'],['TRIPLEK','Triplek/Asbes/Bambu'],['TANPA_LANGIT','Tidak Ada']]},
].map(c=>({...c,options:c.options.map(([value,label])=>({value,label}))}))

// Meniru buildSpopFormDefaults + splitAddress/normalizeRegion di Next (lib/spop-form.ts).
function spopDefaults(tax,village){
  const alamat=(tax?.alamat_objek||'').replace(/\s+/g,' ').trim()
  const parts=alamat.split(',').map(p=>p.trim()).filter(Boolean)
  const nomorMatch=alamat.match(/(?:NO|NOMOR|KAV|BLOK)\s*[:.]?\s*([A-Z0-9/-]+)/i)
  const region=v=>{const d=digits(String(v||''),3);return d?d.padStart(2,'0'):''}
  const nop=digits(tax?.nop||'',18)
  const luasBangunan=num(tax?.luas_bangunan)
  const today=new Date()
  const tanggal=`${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`
  return {
    transactionType:tax?'PEMUTAKHIRAN':'PEREKAMAN',
    nop,nopBersama:'',nopAsal:nop,noSpptLama:nop,
    namaJalanObjek:(parts[0]||alamat).slice(0,42).toUpperCase(),
    nomorBlokObjek:(nomorMatch?.[1]||'').slice(0,20).toUpperCase(),
    desaObjek:upper(village?.nama_desa||tax?.dusun||'',30),
    rwObjek:region(tax?.rw),rtObjek:region(tax?.rt),
    statusSubjek:'PEMILIK',pekerjaan:'LAINNYA',namaSubjekPajak:'',npwp:'',
    namaJalanSubjek:'',blokSubjek:'',desaSubjek:upper(village?.nama_desa||'',30),
    rwSubjek:'',rtSubjek:'',kabupaten:upper(village?.kabupaten||'',30),
    kodePosSubjek:digits(village?.kode_pos||'',5),nomorKtp:'',
    luasTanah:String(Math.round(num(tax?.luas_tanah))||''),
    zonaNilaiTanah:'',jenisTanah:luasBangunan>0?'TANAH_BANGUNAN':'TANAH_KOSONG',
    jumlahBangunan:luasBangunan>0?'1':'0',namaPenandatangan:'',tanggalTandaTangan:tanggal,
    petugasPendata:'',nipPetugasPendata:'',pejabatBerwenang:'',nipPejabatBerwenang:'',
    jenisBangunan:'PERUMAHAN',bangunanKe:'1',
    luasBangunan:String(Math.round(luasBangunan)||''),jumlahLantai:luasBangunan>0?'1':'',
    tahunDibangun:'',tahunRenovasi:'',dayaListrik:'',
    kondisi:'BAIK',konstruksi:'BETON',atap:'GENTENG_BIASA',dinding:'BATA',lantai:'KERAMIK',langitLangit:'TRIPLEK',
  }
}

const LAMPIRAN={
  BARU:['Fotokopi KTP / Kartu Keluarga / identitas lainnya','SPPT dan tanda bukti pembayaran (STTS) PBB tahun terakhir bila ada','Keterangan tidak mempunyai tunggakan PBB 5 tahun terakhir dari Dinas','SPOP dan LSPOP yang telah diisi dan ditandatangani','Fotokopi salah satu surat tanah dan bangunan: sertifikat tanah, akta jual beli, akta waris, atau IMB','Surat keterangan kepala desa / lurah (hasil cetak dokumen ini)'],
  MUTASI:['Fotokopi KTP / Kartu Keluarga / identitas lainnya','SPPT dan tanda bukti pembayaran (STTS) PBB tahun terakhir','Keterangan tidak mempunyai tunggakan PBB 5 tahun terakhir dari Dinas','SPOP dan LSPOP yang telah diisi dan ditandatangani','Fotokopi salah satu surat tanah dan bangunan: sertifikat tanah, akta jual beli, akta waris, atau IMB','Alas hak tanah / akta jual beli / surat hibah / surat waris / surat tanah','KTP dan KK pihak-pihak terkait'],
  SPOP:['Formulir SPOP / LSPOP hasil cetak yang telah ditandatangani','Fotokopi KTP / Kartu Keluarga subjek pajak','Fotokopi salah satu surat tanah dan bangunan: sertifikat tanah, akta jual beli, akta waris, atau IMB','SPPT dan tanda bukti pembayaran (STTS) PBB tahun terakhir bila ada','Sket / denah lokasi objek pajak bila ada'],
}
LAMPIRAN.PECAH=LAMPIRAN.MUTASI

export default function Form({village: villageProp,initialType,tax=null,flash: flashProp,errors: errorsProp}){
  const page=usePage().props
  const village=villageProp||page.village||{}
  const flash=flashProp||page.flash||{}
  const [serverErrors,setServerErrors]=useState(errorsProp||page.errors||{})
  const normalizeType=t=>['BARU','MUTASI','PECAH','SPOP'].includes(t)?t:(t==='LSPOP'?'SPOP':'BARU')
  const [type,setType]=useState(()=>normalizeType(initialType))
  const [step,setStep]=useState(1)
  const [error,setError]=useState(null)
  const [previewHtml,setPreviewHtml]=useState('')
  const [previewLoading,setPreviewLoading]=useState(false)
  const [previewError,setPreviewError]=useState('')
  const [sending,setSending]=useState(false)
  const [showAreaWarning,setShowAreaWarning]=useState(false)
  const [successDismissed,setSuccessDismissed]=useState(false)
  const errorRef=useRef(null)

  const alamatTax=[tax?.alamat_objek,tax?.dusun,tax?.rt?`RT ${tax.rt}`:'',tax?.rw?`RW ${tax.rw}`:''].filter(Boolean).join(', ')
  const [baru,setBaru]=useState({
    nomor_surat:'',nama_pemohon:upper(tax?.nama_wp||'',30),nik_pemohon:'',telepon:'',
    nama_kades:village.nama_kades||'',objek_nama:upper(tax?.nama_wp||'',30),
    objek_alamat:upper(alamatTax,100),luas_tanah:'',luas_bangunan:'',
  })
  const lamaAwal=tax
    ?{nop:tax.nop||'',nama_wp:tax.nama_wp||'',alamat:alamatTax,luas_tanah:num(tax.luas_tanah),luas_bangunan:num(tax.luas_bangunan)}
    :{nop:'',nama_wp:'',alamat:'',luas_tanah:'',luas_bangunan:''}
  const [mut,setMut]=useState(()=>({
    dasar:'JUAL_BELI',nomor_surat:'',nama_pemohon:'',nik_pemohon:'',telepon:'',
    nama_kades:village.nama_kades||'',lama:lamaAwal,
    baru:normalizeType(initialType)==='PECAH'
      ?[{...lamaAwal},{...lamaAwal,nama_wp:'',alamat:''}]
      :[{...lamaAwal}],
    luas_sebenarnya:'',sisa:'HABIS',
  }))
  const [spop,setSpop]=useState(()=>spopDefaults(tax,village))
  const [sketFile,setSketFile]=useState(null)
  const [sketDataUri,setSketDataUri]=useState('')
  const [sketKey,setSketKey]=useState(0)

  const totalBaru=useMemo(()=>mut.baru.reduce((a,b)=>a+num(b.luas_tanah),0),[mut.baru])
  const luasLama=num(mut.lama.luas_tanah)
  // Sama seperti Next: sisa dihitung ulang tiap total berubah, tetap bisa diedit manual.
  useEffect(()=>{
    const sisaValue=Math.max(0,luasLama-totalBaru)
    setMut(m=>({...m,luas_sebenarnya:String(sisaValue),sisa:sisaValue>0?'MASIH SISA':'HABIS'}))
  },[totalBaru,luasLama])

  const fail=(msg,id)=>{
    setError({msg,id})
    requestAnimationFrame(()=>{
      errorRef.current?.scrollIntoView({behavior:'smooth',block:'center'})
      const el=id&&document.getElementById(id)
      if(el){el.focus({preventScroll:true});el.scrollIntoView({behavior:'smooth',block:'center'})}
    })
    return false
  }
  const ok=()=>{setError(null);return true}

  const switchType=t=>{
    setType(t);setStep(1);setError(null);setPreviewHtml('');setPreviewError('')
    if(t==='PECAH') setMut(m=>m.baru.length>=2?m:{...m,baru:[...m.baru,{...m.lama,nama_wp:'',alamat:''}]})
  }

  const buildPayload=(forPreview=false)=>{
    if(type==='BARU') return {
      type,nama_pemohon:baru.nama_pemohon.trim(),telepon:baru.telepon.trim(),
      alamat:baru.objek_alamat.trim(),nop:'',keterangan:'',
      data:{nomor_surat:baru.nomor_surat.trim(),nama_kades:baru.nama_kades.trim(),
        nik_pemohon:baru.nik_pemohon.trim(),objek_nama:baru.objek_nama.trim(),
        objek_alamat:baru.objek_alamat.trim(),luas_tanah:num(baru.luas_tanah),luas_bangunan:num(baru.luas_bangunan)},
    }
    if(type==='MUTASI'||type==='PECAH'){
      const obj=o=>({nop:String(o.nop||'').trim(),nama_wp:String(o.nama_wp||'').trim(),
        alamat:String(o.alamat||'').trim(),luas_tanah:num(o.luas_tanah),luas_bangunan:num(o.luas_bangunan)})
      return {type,nama_pemohon:mut.nama_pemohon.trim(),telepon:mut.telepon.trim(),
        alamat:String(mut.lama.alamat||'').trim(),nop:String(mut.lama.nop||'').trim(),keterangan:'',
        data:{dasar:mut.dasar,nomor_surat:mut.nomor_surat.trim(),nama_kades:mut.nama_kades.trim(),
          nik_pemohon:mut.nik_pemohon.trim(),lama:obj(mut.lama),baru:mut.baru.map(obj),
          luas_sebenarnya:mut.luas_sebenarnya.trim(),sisa:mut.sisa.trim()}}
    }
    const spopData={...spop,sketImage:forPreview?sketDataUri:''}
    const payload={type:'SPOP',
      nama_pemohon:(spop.namaPenandatangan||spop.namaSubjekPajak).trim(),telepon:'',
      alamat:[spop.namaJalanSubjek,spop.blokSubjek,spop.desaSubjek].filter(Boolean).join(', '),
      nop:spop.nop.trim(),keterangan:'',
      data:{spop:spopData,...(forPreview?{sket_image:sketDataUri}:{})}}
    if(!forPreview&&sketFile) payload.sket=sketFile
    return payload
  }

  const fetchPreview=async()=>{
    setPreviewLoading(true);setPreviewError('')
    try{
      const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')
      const res=await fetch('/pengajuan/preview',{method:'POST',
        headers:{'Content-Type':'application/json','Accept':'text/html, application/json',
          'X-Requested-With':'XMLHttpRequest',...(token?{'X-XSRF-TOKEN':decodeURIComponent(token)}:{})},
        body:JSON.stringify(buildPayload(true))})
      const text=await res.text()
      if(!res.ok){
        let msg='Gagal membuat preview dokumen. Periksa kembali isian Anda.'
        try{const j=JSON.parse(text);msg=Object.values(j.errors||{}).flat()[0]||j.message||msg}catch{/* abaikan */}
        throw new Error(msg)
      }
      let html=text
      if(text.trimStart().startsWith('{')){try{html=JSON.parse(text).html||text}catch{/* abaikan */}}
      setPreviewHtml(html)
      return html
    }catch(e){
      setPreviewError(e.message||'Gagal membuat preview dokumen.')
      return ''
    }finally{setPreviewLoading(false)}
  }

  const goPreview=async(nextStep)=>{
    setStep(nextStep);setPreviewHtml('')
    window.scrollTo({top:0,behavior:'smooth'})
    await fetchPreview()
  }

  const printPreview=async()=>{
    const html=previewHtml||await fetchPreview()
    if(!html) return
    const win=window.open('','_blank')
    if(!win){setPreviewError('Jendela cetak diblokir browser. Izinkan pop-up lalu coba lagi.');return}
    win.document.write(html);win.document.close();win.focus()
    setTimeout(()=>win.print(),500)
  }

  const submit=()=>{
    setSending(true);setServerErrors({})
    router.post('/pengajuan',buildPayload(false),{
      forceFormData:!!sketFile,preserveScroll:true,
      onError:e=>{setServerErrors(e||{});window.scrollTo({top:0,behavior:'smooth'})},
      onFinish:()=>setSending(false),
    })
  }

  // ---------- Validasi persis Next ----------
  const validateBaru=()=>{
    if(step===1){
      if(!baru.nomor_surat.trim()) return fail('Nomor surat wajib diisi','baru-nomor')
      if(!baru.nama_pemohon.trim()) return fail('Nama pemohon wajib diisi','baru-pemohon')
      const nik=baru.nik_pemohon.trim()
      if(nik!=='0'&&nik!=='-'&&digits(nik,16).length!==16)
        return fail("NIK pemohon harus 16 digit atau isi '0' / '-' jika tidak ada",'baru-nik')
      if(!baru.nama_kades.trim()) return fail('Nama kepala desa wajib diisi','baru-kades')
    }else if(step===2){
      if(!baru.objek_nama.trim()) return fail('Nama WP Objek wajib diisi','baru-objek-nama')
      if(!baru.objek_alamat.trim()) return fail('Alamat Objek wajib diisi','baru-objek-alamat')
      if(num(baru.luas_tanah)<=0) return fail('Luas tanah harus lebih dari 0','baru-luas-tanah')
    }
    return ok()
  }

  const validateMutasi=()=>{
    if(step===1){
      if(mut.nomor_surat.trim().length<5) return fail('Nomor surat wajib diisi','mut-nomor')
      if(mut.nama_pemohon.trim().length<3) return fail('Nama pemohon wajib diisi','mut-pemohon')
      if(digits(mut.nik_pemohon,16).length!==16) return fail('NIK pemohon wajib diisi (16 digit)','mut-nik')
      if(mut.nama_kades.trim().length<3) return fail('Nama kepala desa wajib diisi','mut-kades')
    }else if(step===2){
      if(!tax){
        const lama=mut.lama, nopLama=String(lama.nop||'').trim()
        if(nopLama&&nopLama!=='-'&&nopLama!=='0'&&digits(nopLama,18).length!==18)
          return fail("NOP lama harus 18 digit atau isi '-' jika belum ada",'mut-lama-nop')
        if(!String(lama.nama_wp||'').trim()) return fail('Nama WP lama wajib diisi','mut-lama-nama')
        if(!String(lama.alamat||'').trim()) return fail('Alamat objek lama wajib diisi','mut-lama-alamat')
        if(num(lama.luas_tanah)<=0) return fail('Luas tanah lama harus lebih dari 0','mut-lama-luas-t')
        if(num(lama.luas_bangunan)>num(lama.luas_tanah))
          return fail('Luas bangunan lama tidak boleh melebihi luas tanah','mut-lama-luas-b')
      }
      if(type==='PECAH'&&mut.baru.length<2)
        return fail('Pecah SPPT membutuhkan minimal 2 objek baru. Gunakan tombol Tambah Objek.','mut-tambah')
      for(let i=0;i<mut.baru.length;i++){
        const item=mut.baru[i], nop=String(item.nop||'').trim()
        if(nop&&nop!=='-'&&nop!=='0'&&digits(nop,18).length!==18)
          return fail(`NOP Objek #${i+1} harus 18 digit atau isi '-' jika belum ada`,`mut-nop-${i}`)
        if(!String(item.nama_wp||'').trim()) return fail(`Nama WP Objek #${i+1} wajib diisi`,`mut-nama-${i}`)
        if(!String(item.alamat||'').trim()) return fail(`Alamat Objek #${i+1} wajib diisi`,`mut-alamat-${i}`)
        if(num(item.luas_tanah)<=0) return fail(`Luas tanah Objek #${i+1} harus lebih dari 0`,`mut-luas-t-${i}`)
        if(num(item.luas_bangunan)>num(item.luas_tanah))
          return fail(`Luas bangunan Objek #${i+1} tidak boleh melebihi luas tanah`,`mut-luas-b-${i}`)
      }
      if(!mut.luas_sebenarnya.trim()) return fail('Luas sebenarnya wajib diisi','mut-luas-seb')
    }
    return ok()
  }

  const validateSpop=()=>{
    if(step===1){
      const wajibNop=spop.transactionType==='PEMUTAKHIRAN'||spop.transactionType==='PENGHAPUSAN'
      if(wajibNop&&spop.nop.length<13) return fail('Untuk transaksi ini, NOP wajib diisi (Min. 13 digit)','spop-nop')
      if(!wajibNop&&spop.nop&&spop.nop.length<13) return fail('Jika diisi, NOP minimal 13 digit (sampai No. Blok)','spop-nop')
      if(!spop.namaJalanObjek.trim()) return fail('Nama Jalan Objek wajib diisi','spop-jalan-objek')
      if(!spop.desaObjek.trim()) return fail('Desa Objek wajib diisi','spop-desa-objek')
      if(!spop.rwObjek) return fail('RW Objek wajib diisi','spop-rw-objek')
      if(!spop.rtObjek) return fail('RT Objek wajib diisi','spop-rt-objek')
      if(!spop.luasTanah||spop.luasTanah==='0') return fail('Luas Tanah wajib diisi','spop-luas-tanah')
    }else if(step===2){
      if(!spop.namaSubjekPajak.trim()) return fail('Nama Subjek Pajak wajib diisi','spop-nama-subjek')
      const ktp=spop.nomorKtp.trim()
      if(ktp!=='0'&&ktp!=='-'&&ktp.length<16) return fail("Nomor KTP wajib 16 digit atau isi '0' / '-'",'spop-ktp')
      if(!spop.namaJalanSubjek.trim()) return fail('Nama Jalan Subjek wajib diisi','spop-jalan-subjek')
      if(!spop.desaSubjek.trim()) return fail('Desa Subjek wajib diisi','spop-desa-subjek')
      if(!spop.rwSubjek) return fail('RW Subjek wajib diisi','spop-rw-subjek')
      if(!spop.rtSubjek) return fail('RT Subjek wajib diisi','spop-rt-subjek')
      if(!spop.kabupaten.trim()) return fail('Kabupaten Subjek wajib diisi','spop-kabupaten')
      if(!spop.kodePosSubjek) return fail('Kode Pos Subjek wajib diisi','spop-kode-pos')
      if(!spop.namaPenandatangan.trim()) return fail('Nama Penandatangan wajib diisi','spop-penandatangan')
    }else if(step===3){
      if(!spop.jumlahBangunan||spop.jumlahBangunan==='0') return fail('Jumlah Bangunan wajib diisi','spop-jumlah-bangunan')
      if(!spop.bangunanKe) return fail('Urutan Bangunan Ke- wajib diisi','spop-bangunan-ke')
      if(!spop.tahunDibangun) return fail('Tahun Bangunan wajib diisi','spop-tahun-dibangun')
      if(!spop.luasBangunan||spop.luasBangunan==='0') return fail('Luas Bangunan wajib diisi','spop-luas-bangunan')
      if(!spop.jumlahLantai||spop.jumlahLantai==='0') return fail('Jumlah Lantai wajib diisi','spop-jumlah-lantai')
      if(!spop.dayaListrik||spop.dayaListrik==='0') return fail('Daya Listrik wajib diisi','spop-daya-listrik')
    }
    return ok()
  }

  const next=()=>{
    const valid=type==='BARU'?validateBaru():(type==='SPOP'?validateSpop():validateMutasi())
    if(!valid) return
    if(type==='BARU'){
      if(step<2) setStep(step+1); else goPreview(3)
    }else if(type==='SPOP'){
      if(step===1) setStep(2)
      else if(step===2){ if(spop.jenisTanah==='TANAH_KOSONG') goPreview(4); else setStep(3) }
      else if(step===3) goPreview(4)
    }else{
      if(step<2) setStep(2)
      else if(luasLama>0&&totalBaru>luasLama) setShowAreaWarning(true)
      else goPreview(3)
    }
    window.scrollTo({top:0,behavior:'smooth'})
  }
  const back=()=>{
    setError(null)
    if(type==='SPOP'&&step===4&&spop.jenisTanah==='TANAH_KOSONG') setStep(2)
    else setStep(Math.max(1,step-1))
    window.scrollTo({top:0,behavior:'smooth'})
  }

  const setBaruField=(k,v)=>setBaru(b=>({...b,[k]:v}))
  const setMutField=(k,v)=>setMut(m=>({...m,[k]:v}))
  const setLama=(k,v)=>setMut(m=>({...m,lama:{...m.lama,[k]:v}}))
  const setBaruObjek=(i,k,v)=>setMut(m=>({...m,baru:m.baru.map((x,j)=>j===i?{...x,[k]:v}:x)}))
  const addObjek=()=>{
    // Menambah objek kedua berarti pemecahan, sama seperti alur Next.
    if(type==='MUTASI') setType('PECAH')
    setMut(m=>({...m,baru:[...m.baru,{...m.lama,nama_wp:'',alamat:''}]}))
  }
  const removeObjek=i=>setMut(m=>({...m,baru:m.baru.filter((_,j)=>j!==i)}))
  const minBaru=type==='PECAH'?2:1
  const setSpopField=(k,v)=>setSpop(s=>({...s,[k]:v}))

  const onSket=e=>{
    const file=e.target.files?.[0]
    if(!file) return
    if(!file.type.startsWith('image/')) return fail('File sket harus berupa gambar (PNG, JPG, dll)','spop-sket')
    if(file.size>2*1024*1024) return fail('Ukuran gambar sket maksimal 2MB','spop-sket')
    const reader=new FileReader()
    reader.onload=()=>{setSketDataUri(String(reader.result||''));setSketFile(file);setError(null)}
    reader.readAsDataURL(file)
  }
  const removeSket=()=>{setSketFile(null);setSketDataUri('');setSketKey(k=>k+1)}

  const titles={BARU:'Pengajuan SPPT PBB Baru',MUTASI:'Mutasi SPPT PBB',PECAH:'Pecah SPPT PBB',SPOP:'Formulir SPOP / LSPOP'}
  const stepLabels=type==='SPOP'
    ?['Objek Pajak','Subjek Pajak','Data Bangunan','Preview SPOP']
    :['Identitas','Data Objek','Preview Dokumen']
  const isPreview=type==='SPOP'?step===4:step===3
  const code=flash?.submission_code
  const successType=flash?.submission_type||type

  const header=<>
    <div className="gov-strip"><div className="wrap">
      <span><b>Desa {village.nama_desa}</b>{village.kecamatan?` · Kecamatan ${village.kecamatan}`:''}{village.kabupaten?` · ${village.kabupaten}`:''}</span>
      <span className="sm:ml-auto">Layanan pengajuan PBB</span>
    </div></div>
    <header className="masthead"><div className="wrap">
      {village.logo_url
        ?<img src={village.logo_url} alt={`Logo Desa ${village.nama_desa||''}`} width={44} height={44} className="h-11 w-11 object-contain"/>
        :<div className="brand-mark"><Landmark size={24} aria-hidden="true"/></div>}
      <div className="min-w-0 flex-1">
        <div className="brand-name">PBB Manager</div>
        <div className="brand-sub">Pengajuan PBB Desa {village.nama_desa}</div>
      </div>
      <Link href="/" className="btn btn-light ml-auto">Kembali ke Portal</Link>
    </div></header>
  </>

  if(code&&!successDismissed){
    const enc=encodeURIComponent(code)
    return <div className="min-h-screen">
      <Head title="Pengajuan Terkirim"/>
      {header}
      <main className="wrap py-6 sm:py-8 pb-16">
        <section className="panel max-w-3xl mx-auto p-6 text-center sm:p-8">
          <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-800"><Check size={32}/></div>
          <h1 className="mt-4 text-2xl font-extrabold">Pengajuan Terkirim ke Desa</h1>
          {flash.success&&<p className="mt-2 text-sm text-slate-600">{flash.success}</p>}
          <p className="mt-5 text-sm font-bold text-slate-600">Kode pengajuan Anda, simpan baik-baik:</p>
          <p className="mt-1 break-all text-4xl font-extrabold tracking-wide text-emerald-800">{code}</p>
          <div className="mt-6 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:justify-center">
            <a href={`/pengajuan/${enc}/cetak`} target="_blank" rel="noopener noreferrer" className="btn btn-green"><Printer size={18}/>Cetak Dokumen</a>
            {successType!=='SPOP'&&<a href={`/pengajuan/${enc}/docx`} className="btn"><FileDown size={18}/>Unduh DOCX</a>}
            <Link href={`/pengajuan/status?code=${enc}`} className="btn btn-light"><SearchCheck size={18}/>Cek Status</Link>
            <Link href="/" className="btn btn-light">Kembali ke Portal</Link>
          </div>
          <div className="mt-8 rounded-xl border border-amber-300 bg-amber-50 p-4 text-left">
            <h2 className="font-extrabold text-amber-900">Berkas fisik yang dibawa ke kantor desa</h2>
            <p className="mt-1 text-sm text-amber-900">Cetak dokumen di atas, tandatangani, lalu bawa bersama lampiran berikut:</p>
            <ol className="mt-2 list-decimal space-y-1 pl-5 text-sm text-amber-950">
              {(LAMPIRAN[successType]||LAMPIRAN.BARU).map(x=><li key={x}>{x}</li>)}
            </ol>
          </div>
          <button type="button" className="action-link mt-4 text-sm text-emerald-800" onClick={()=>setSuccessDismissed(true)}>
            Buat pengajuan lain</button>
        </section>
      </main>
    </div>
  }

  const inputCls=id=>`input mt-1 ${error?.id===id?'border-rose-600 ring-2 ring-rose-200':''}`

  return <div className="min-h-screen">
    <Head title={titles[type]}/>
    {header}
    <main className="wrap py-6 sm:py-8 pb-16">
      <div className="mb-6">
        <div className="crumb">Layanan mandiri · Pengajuan</div>
        <h1 className="page-title mt-1">{titles[type]}</h1>
        <p className="mt-1 text-slate-700 max-w-2xl">
          Isi formulir langkah demi langkah, periksa preview dokumen, lalu kirim ke Desa {village.nama_desa}.
          {tax?' Data objek terisi dari hasil pencarian NOP Anda.':''}
        </p>
      </div>
      <div className="wizard">
        <aside className="wizard-rail" aria-label="Layanan dan langkah pengisian">
          <div className="nav-group-label">Pilih layanan</div>
          <nav aria-label="Pilih layanan">
            {[['BARU','Pengajuan Baru'],['MUTASI','Mutasi / Pecah'],['SPOP','SPOP / LSPOP']].map(([t,label])=>{
              const active=t==='MUTASI'?(type==='MUTASI'||type==='PECAH'):type===t
              return <button key={t} type="button" aria-pressed={active} className="rail-tab"
                onClick={()=>switchType(t==='MUTASI'?(type==='PECAH'?'PECAH':'MUTASI'):t)}>{label}</button>})}
          </nav>
          {(type==='MUTASI'||type==='PECAH')&&<div className="px-4 py-3 border-t border-slate-200">
            <ChoiceGroup label="Jenis perubahan" cols="grid-cols-1" value={type}
              options={[{value:'MUTASI',label:'Mutasi (balik nama)'},{value:'PECAH',label:'Pecah SPPT'}]}
              onChange={t=>{
                if(t==='MUTASI'&&mut.baru.length>1)
                  return fail('Hapus objek baru sampai tersisa 1 untuk kembali ke Mutasi, atau tetap di Pecah SPPT.')
                switchType(t)
              }}/>
          </div>}
          <div className="border-t border-slate-200 py-2">
            <div className="nav-group-label">Langkah pengisian</div>
            <Steps labels={stepLabels} step={step}
              skipped={type==='SPOP'&&spop.jenisTanah==='TANAH_KOSONG'?3:undefined}/>
          </div>
          <p className="px-4 py-3 border-t border-slate-200 text-[13px] text-slate-600">
            Dokumen hasil pengajuan dicetak dan dibawa ke kantor desa bersama berkas fisik.</p>
        </aside>
        <section className="panel min-w-0">
          <div className="panel-head">
            <h2>{stepLabels[step-1]}</h2>
            <span className="ml-auto text-sm font-semibold text-slate-600">Langkah {step} dari {stepLabels.length}</span>
          </div>
          <div className="panel-body">

        {error&&<div ref={errorRef} role="alert" className="mt-4 rounded-xl border border-rose-300 bg-rose-50 p-3 font-semibold text-rose-800">{error.msg}</div>}
        {Object.entries(serverErrors||{}).map(([k,v])=>
          <div key={k} role="alert" className="mt-3 rounded-xl border border-rose-300 bg-rose-50 p-3 font-semibold text-rose-800">
            {Array.isArray(v)?v.join(' '):String(v)}</div>)}

        {/* ---------- BARU ---------- */}
        {type==='BARU'&&step===1&&<div className="mt-6 grid gap-4 sm:grid-cols-2">
          <Field id="baru-nomor" label="No. Surat Keterangan *">
            <input id="baru-nomor" className={inputCls('baru-nomor')} maxLength={30} value={baru.nomor_surat}
              onChange={e=>setBaruField('nomor_surat',nomorSuratClean(e.target.value,30))}/></Field>
          <Field id="baru-pemohon" label="Nama Pemohon *">
            <input id="baru-pemohon" className={inputCls('baru-pemohon')} maxLength={30} autoComplete="name" value={baru.nama_pemohon}
              onChange={e=>{const v=upper(e.target.value,30);setBaru(b=>({...b,nama_pemohon:v,objek_nama:v}))}}/></Field>
          <Field id="baru-nik" label="NIK Pemohon *" hint="16 digit, atau isi 0 / - bila tidak ada.">
            <input id="baru-nik" className={inputCls('baru-nik')} inputMode="numeric" maxLength={16} value={baru.nik_pemohon}
              onChange={e=>setBaruField('nik_pemohon',e.target.value.replace(/[^0-9-]/g,'').slice(0,16))}/></Field>
          <Field id="baru-telepon" label="No. Telp Pemohon">
            <input id="baru-telepon" className={inputCls('baru-telepon')} type="tel" autoComplete="tel" inputMode="tel" value={baru.telepon}
              onChange={e=>setBaruField('telepon',digits(e.target.value,15))}/></Field>
          <Field id="baru-kades" label="Nama Kepala Desa *" className="sm:col-span-2">
            <input id="baru-kades" className={inputCls('baru-kades')} maxLength={40} value={baru.nama_kades}
              onChange={e=>setBaruField('nama_kades',sanitizeText(e.target.value,40))}/></Field>
        </div>}

        {type==='BARU'&&step===2&&<div className="mt-6 grid gap-4 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2">
          <Field id="baru-objek-nama" label="Nama Wajib Pajak (Sesuai KTP/Sertifikat) *" className="sm:col-span-2">
            <input id="baru-objek-nama" className={inputCls('baru-objek-nama')} maxLength={30} value={baru.objek_nama}
              onChange={e=>setBaruField('objek_nama',upper(e.target.value,30))}/></Field>
          <Field id="baru-objek-alamat" label="Alamat Objek (Jalan/Dusun/RT/RW) *" className="sm:col-span-2">
            <input id="baru-objek-alamat" className={inputCls('baru-objek-alamat')} maxLength={100}
              placeholder="MISAL: DUSUN MAKMUR, RT 004 RW 001" value={baru.objek_alamat}
              onChange={e=>setBaruField('objek_alamat',upper(e.target.value,100))}/></Field>
          <Field id="baru-luas-tanah" label="Luas Tanah (m²) *">
            <input id="baru-luas-tanah" className={inputCls('baru-luas-tanah')} type="number" min="0" inputMode="numeric"
              value={baru.luas_tanah} onChange={e=>setBaruField('luas_tanah',e.target.value)}/></Field>
          <Field id="baru-luas-bangunan" label="Luas Bangunan (m²)">
            <input id="baru-luas-bangunan" className={inputCls('baru-luas-bangunan')} type="number" min="0" inputMode="numeric"
              value={baru.luas_bangunan} onChange={e=>setBaruField('luas_bangunan',e.target.value)}/></Field>
        </div>}

        {/* ---------- MUTASI / PECAH ---------- */}
        {(type==='MUTASI'||type==='PECAH')&&step===1&&<div className="mt-6 space-y-5">
          <ChoiceGroup label="Dasar Pengajuan Perubahan" options={DASAR} value={mut.dasar}
            onChange={v=>setMutField('dasar',v)}/>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field id="mut-nomor" label="No. Surat Keterangan *">
              <input id="mut-nomor" className={inputCls('mut-nomor')} value={mut.nomor_surat}
                onChange={e=>setMutField('nomor_surat',nomorSuratClean(e.target.value,40))}/></Field>
            <Field id="mut-pemohon" label="Nama Pemohon *">
              <input id="mut-pemohon" className={inputCls('mut-pemohon')} maxLength={30} autoComplete="name" value={mut.nama_pemohon}
                onChange={e=>setMutField('nama_pemohon',upper(e.target.value,30))}/></Field>
            <Field id="mut-nik" label="NIK Pemohon *" hint="Wajib 16 digit.">
              <input id="mut-nik" className={inputCls('mut-nik')} inputMode="numeric" maxLength={16} value={mut.nik_pemohon}
                onChange={e=>setMutField('nik_pemohon',digits(e.target.value,16))}/></Field>
            <Field id="mut-telepon" label="No. Telp Pemohon">
              <input id="mut-telepon" className={inputCls('mut-telepon')} type="tel" autoComplete="tel" inputMode="tel" value={mut.telepon}
                onChange={e=>setMutField('telepon',digits(e.target.value,15))}/></Field>
            <Field id="mut-kades" label="Nama Kepala Desa *" className="sm:col-span-2">
              <input id="mut-kades" className={inputCls('mut-kades')} maxLength={40} value={mut.nama_kades}
                onChange={e=>setMutField('nama_kades',sanitizeText(e.target.value,40))}/></Field>
          </div>
        </div>}

        {(type==='MUTASI'||type==='PECAH')&&step===2&&<div className="mt-6 space-y-5">
          <section aria-labelledby="mut-lama-judul" className="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <h2 id="mut-lama-judul" className="font-extrabold">Data Objek Lama</h2>
            {tax
              ?<dl className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt className="text-xs font-bold uppercase text-slate-600">NOP</dt><dd className="font-mono font-bold">{mut.lama.nop}</dd></div>
                <div><dt className="text-xs font-bold uppercase text-slate-600">Wajib Pajak</dt><dd className="font-extrabold uppercase">{mut.lama.nama_wp}</dd></div>
                <div><dt className="text-xs font-bold uppercase text-slate-600">Alamat</dt><dd className="font-bold uppercase">{mut.lama.alamat}</dd></div>
                <div><dt className="text-xs font-bold uppercase text-slate-600">Luas Tanah / Bangunan</dt>
                  <dd className="font-extrabold">{mut.lama.luas_tanah} m² / {mut.lama.luas_bangunan} m²</dd></div>
              </dl>
              :<div className="mt-3 grid gap-4 sm:grid-cols-2">
                <Field id="mut-lama-nop" label="NOP Lama" hint="18 digit, atau isi - bila belum ada.">
                  <input id="mut-lama-nop" className={inputCls('mut-lama-nop')} inputMode="numeric" value={mut.lama.nop}
                    onChange={e=>setLama('nop',nopClean(e.target.value))}/></Field>
                <Field id="mut-lama-nama" label="Nama WP Lama *">
                  <input id="mut-lama-nama" className={inputCls('mut-lama-nama')} maxLength={30} value={mut.lama.nama_wp}
                    onChange={e=>setLama('nama_wp',upper(e.target.value,30))}/></Field>
                <Field id="mut-lama-alamat" label="Alamat Objek Lama *" className="sm:col-span-2">
                  <input id="mut-lama-alamat" className={inputCls('mut-lama-alamat')} maxLength={100} value={mut.lama.alamat}
                    onChange={e=>setLama('alamat',upper(e.target.value,100))}/></Field>
                <Field id="mut-lama-luas-t" label="Luas Tanah Lama (m²) *">
                  <input id="mut-lama-luas-t" className={inputCls('mut-lama-luas-t')} type="number" min="0" inputMode="numeric"
                    value={mut.lama.luas_tanah} onChange={e=>setLama('luas_tanah',e.target.value)}/></Field>
                <Field id="mut-lama-luas-b" label="Luas Bangunan Lama (m²)">
                  <input id="mut-lama-luas-b" className={inputCls('mut-lama-luas-b')} type="number" min="0" inputMode="numeric"
                    value={mut.lama.luas_bangunan} onChange={e=>setLama('luas_bangunan',e.target.value)}/></Field>
              </div>}
          </section>

          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="font-extrabold">Detail Objek Baru</h2>
            <button id="mut-tambah" type="button" className="btn btn-light" onClick={addObjek}>
              + Tambah Objek{type==='MUTASI'?' (jadi Pecah)':''}</button>
          </div>
          <div className="grid gap-4 lg:grid-cols-2">
            {mut.baru.map((item,i)=><fieldset key={i} className="rounded-xl border-2 border-slate-200 bg-slate-50 p-4">
              <legend className="rounded-full bg-[#14532d] px-3 py-1 text-xs font-extrabold uppercase tracking-wide text-white">
                Objek Baru #{i+1}</legend>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field id={`mut-nop-${i}`} label="NOP Baru" hint="18 digit atau -.">
                  <input id={`mut-nop-${i}`} className={inputCls(`mut-nop-${i}`)} inputMode="numeric" value={item.nop}
                    onChange={e=>setBaruObjek(i,'nop',nopClean(e.target.value))}/></Field>
                <Field id={`mut-nama-${i}`} label="Nama Wajib Pajak *">
                  <input id={`mut-nama-${i}`} className={inputCls(`mut-nama-${i}`)} maxLength={30} value={item.nama_wp}
                    onChange={e=>setBaruObjek(i,'nama_wp',upper(e.target.value,30))}/></Field>
                <Field id={`mut-alamat-${i}`} label="Alamat *" className="sm:col-span-2">
                  <input id={`mut-alamat-${i}`} className={inputCls(`mut-alamat-${i}`)} maxLength={100} value={item.alamat}
                    onChange={e=>setBaruObjek(i,'alamat',upper(e.target.value,100))}/></Field>
                <Field id={`mut-luas-t-${i}`} label="Luas Tanah (m²) *">
                  <input id={`mut-luas-t-${i}`} className={inputCls(`mut-luas-t-${i}`)} type="number" min="0" inputMode="numeric"
                    value={item.luas_tanah} onChange={e=>setBaruObjek(i,'luas_tanah',e.target.value)}/></Field>
                <Field id={`mut-luas-b-${i}`} label="Luas Bangunan (m²)">
                  <input id={`mut-luas-b-${i}`} className={inputCls(`mut-luas-b-${i}`)} type="number" min="0" inputMode="numeric"
                    value={item.luas_bangunan} onChange={e=>setBaruObjek(i,'luas_bangunan',e.target.value)}/>
                  {num(item.luas_bangunan)>num(item.luas_tanah)&&
                    <p className="mt-1 text-xs font-bold text-rose-700">Melebihi luas tanah.</p>}</Field>
              </div>
              {mut.baru.length>minBaru&&<button type="button"
                className="action-link mt-2 text-sm text-rose-700" onClick={()=>removeObjek(i)}>
                <Trash2 size={16}/> Hapus objek ini</button>}
            </fieldset>)}
          </div>

          <div className="grid gap-4 rounded-xl border-2 border-dashed border-slate-300 p-4 sm:grid-cols-3">
            <Field id="mut-luas-seb" label="Sisa Luas Tanah (m²) *" hint="Terisi otomatis, bisa diedit.">
              <input id="mut-luas-seb" className={inputCls('mut-luas-seb')} placeholder="CONTOH: 540" value={mut.luas_sebenarnya}
                onChange={e=>setMutField('luas_sebenarnya',upper(e.target.value,20))}/></Field>
            <Field id="mut-sisa" label="Status Sisa Tanah" hint="Terisi otomatis, bisa diedit.">
              <input id="mut-sisa" className={inputCls('mut-sisa')} placeholder="HABIS / MASIH SISA" value={mut.sisa}
                onChange={e=>setMutField('sisa',upper(e.target.value,30))}/></Field>
            <div className={`rounded-xl p-4 ${luasLama>0&&totalBaru>luasLama?'border border-rose-300 bg-rose-50':'bg-emerald-50'}`}>
              <p className="text-xs font-extrabold uppercase text-slate-600">Validasi Total Luas Baru</p>
              <p className={`text-2xl font-extrabold ${luasLama>0&&totalBaru>luasLama?'text-rose-700':'text-emerald-800'}`}>{totalBaru} m²</p>
              <p className="text-xs font-bold text-slate-600">Sisa alokasi: {luasLama-totalBaru} m²</p>
            </div>
          </div>
        </div>}

        {/* ---------- SPOP langkah 1 ---------- */}
        {type==='SPOP'&&step===1&&<div className="mt-6 grid gap-4 sm:grid-cols-2">
          <div className="sm:col-span-2">
            <ChoiceGroup label="Jenis Transaksi" options={TRANSAKSI} value={spop.transactionType}
              onChange={v=>setSpopField('transactionType',v)}/></div>
          <Field id="spop-nop" label={spop.transactionType==='PEREKAMAN'?'NOP (Kosongkan jika Pengajuan Baru)':'NOP (Wajib Diisi) *'}
            hint="Minimal 13 digit sampai nomor blok.">
            <input id="spop-nop" className={inputCls('spop-nop')} inputMode="numeric" placeholder="3515... (Min. 13 digit)"
              value={spop.nop} onChange={e=>setSpopField('nop',digits(e.target.value,18))}/></Field>
          <Field id="spop-nop-bersama" label="NOP Bersama">
            <input id="spop-nop-bersama" className={inputCls('spop-nop-bersama')} inputMode="numeric" value={spop.nopBersama}
              onChange={e=>setSpopField('nopBersama',digits(e.target.value,18))}/></Field>
          <Field id="spop-nop-asal" label="NOP Asal">
            <input id="spop-nop-asal" className={inputCls('spop-nop-asal')} inputMode="numeric" value={spop.nopAsal}
              onChange={e=>setSpopField('nopAsal',digits(e.target.value,18))}/></Field>
          <Field id="spop-sppt-lama" label="No. SPPT Lama">
            <input id="spop-sppt-lama" className={inputCls('spop-sppt-lama')} inputMode="numeric" value={spop.noSpptLama}
              onChange={e=>setSpopField('noSpptLama',digits(e.target.value,18))}/></Field>
          <Field id="spop-jalan-objek" label="Nama Jalan Objek *">
            <input id="spop-jalan-objek" className={inputCls('spop-jalan-objek')} maxLength={42}
              placeholder="Contoh: JL. RAYA MAKMUR / DUSUN" value={spop.namaJalanObjek}
              onChange={e=>setSpopField('namaJalanObjek',upper(e.target.value,42))}/></Field>
          <Field id="spop-nomor-blok" label="Nomor / Blok Objek">
            <input id="spop-nomor-blok" className={inputCls('spop-nomor-blok')} maxLength={20} value={spop.nomorBlokObjek}
              onChange={e=>setSpopField('nomorBlokObjek',upper(e.target.value,20))}/></Field>
          <Field id="spop-desa-objek" label="Desa Objek *">
            <input id="spop-desa-objek" className={inputCls('spop-desa-objek')} maxLength={30} value={spop.desaObjek}
              onChange={e=>setSpopField('desaObjek',upper(e.target.value,30))}/></Field>
          <div className="grid grid-cols-2 gap-3">
            <Field id="spop-rw-objek" label="RW Objek *">
              <input id="spop-rw-objek" className={`${inputCls('spop-rw-objek')} text-center`} inputMode="numeric" maxLength={2}
                value={spop.rwObjek} onChange={e=>setSpopField('rwObjek',digits(e.target.value,2))}/></Field>
            <Field id="spop-rt-objek" label="RT Objek *">
              <input id="spop-rt-objek" className={`${inputCls('spop-rt-objek')} text-center`} inputMode="numeric" maxLength={2}
                value={spop.rtObjek} onChange={e=>setSpopField('rtObjek',digits(e.target.value,2))}/></Field>
          </div>
          <Field id="spop-luas-tanah" label="Luas Tanah (m²) *">
            <input id="spop-luas-tanah" className={inputCls('spop-luas-tanah')} inputMode="numeric" value={spop.luasTanah}
              onChange={e=>setSpopField('luasTanah',digits(e.target.value,10))}/></Field>
          <Field id="spop-zona" label="Zona Nilai Tanah (ZNT)">
            <input id="spop-zona" className={inputCls('spop-zona')} maxLength={10} value={spop.zonaNilaiTanah}
              onChange={e=>setSpopField('zonaNilaiTanah',upper(e.target.value,10))}/></Field>
          <div className="sm:col-span-2">
            <ChoiceGroup label="Jenis Tanah" cols="grid-cols-2 lg:grid-cols-4" options={JENIS_TANAH}
              value={spop.jenisTanah} onChange={v=>setSpopField('jenisTanah',v)}/>
            {spop.jenisTanah==='TANAH_KOSONG'&&
              <p className="mt-2 text-sm text-slate-600">Tanah kosong: langkah Data Bangunan dilewati.</p>}
          </div>
          <div className="sm:col-span-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <label htmlFor="spop-sket" className="text-sm font-bold text-slate-800">Sket / Denah Lokasi (Opsional)</label>
              {sketDataUri&&<button type="button" className="action-link text-sm text-rose-700" onClick={removeSket}>
                <Trash2 size={16}/> Hapus Gambar</button>}
            </div>
            {sketDataUri
              ?<div className="mt-1 overflow-hidden rounded-xl border-2 border-slate-200">
                <img src={sketDataUri} alt="Pratinjau sket lokasi yang diunggah" className="max-h-64 w-full bg-white object-contain"/>
                <label htmlFor="spop-sket" className="btn btn-light m-3 cursor-pointer"><Upload size={16}/> Ganti Gambar</label>
              </div>
              :<label htmlFor="spop-sket" className="mt-1 flex min-h-28 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-4 text-center hover:border-emerald-700">
                <Upload className="text-emerald-800" aria-hidden="true"/>
                <span className="text-sm font-extrabold uppercase tracking-wide">Klik untuk unggah denah</span>
                <span className="text-xs text-slate-600">PNG, JPG atau WEBP (Maks. 2MB)</span>
              </label>}
            <input key={sketKey} id="spop-sket" type="file" accept="image/*" className="sr-only" onChange={onSket}/>
          </div>
        </div>}

        {/* ---------- SPOP langkah 2 ---------- */}
        {type==='SPOP'&&step===2&&<div className="mt-6 grid gap-4 sm:grid-cols-2">
          <Field id="spop-nama-subjek" label="Nama Subjek Pajak (Wajib Pajak) *" className="sm:col-span-2"
            hint="Maksimal 21 karakter sesuai kotak formulir SPOP. Nama penandatangan mengikuti nama ini.">
            <input id="spop-nama-subjek" className={inputCls('spop-nama-subjek')} maxLength={21} value={spop.namaSubjekPajak}
              onChange={e=>{const v=upper(e.target.value,21);setSpop(s=>({...s,namaSubjekPajak:v,namaPenandatangan:v}))}}/></Field>
          <div className="sm:col-span-2">
            <ChoiceGroup label="Status Subjek" cols="grid-cols-2 sm:grid-cols-5" options={STATUS_SUBJEK}
              value={spop.statusSubjek} onChange={v=>setSpopField('statusSubjek',v)}/></div>
          <div className="sm:col-span-2">
            <ChoiceGroup label="Pekerjaan" cols="grid-cols-2 sm:grid-cols-5" options={PEKERJAAN}
              value={spop.pekerjaan} onChange={v=>setSpopField('pekerjaan',v)}/></div>
          <Field id="spop-ktp" label="NIK (Nomor KTP) *" hint="16 digit, atau isi 0 / - bila tidak ada.">
            <input id="spop-ktp" className={inputCls('spop-ktp')} inputMode="numeric" maxLength={16} value={spop.nomorKtp}
              onChange={e=>setSpopField('nomorKtp',e.target.value.replace(/[^0-9-]/g,'').slice(0,16))}/></Field>
          <Field id="spop-npwp" label="NPWP">
            <input id="spop-npwp" className={inputCls('spop-npwp')} inputMode="numeric" maxLength={14} value={spop.npwp}
              onChange={e=>setSpopField('npwp',digits(e.target.value,14))}/></Field>
          <Field id="spop-jalan-subjek" label="Alamat Subjek Pajak (Jalan/Dusun) *">
            <input id="spop-jalan-subjek" className={inputCls('spop-jalan-subjek')} maxLength={42}
              placeholder="DUSUN / JALAN" value={spop.namaJalanSubjek}
              onChange={e=>setSpopField('namaJalanSubjek',upper(e.target.value,42))}/></Field>
          <Field id="spop-blok-subjek" label="Blok / Nomor Subjek">
            <input id="spop-blok-subjek" className={inputCls('spop-blok-subjek')} maxLength={20} value={spop.blokSubjek}
              onChange={e=>setSpopField('blokSubjek',upper(e.target.value,20))}/></Field>
          <Field id="spop-desa-subjek" label="Desa / Kelurahan Subjek *">
            <input id="spop-desa-subjek" className={inputCls('spop-desa-subjek')} maxLength={30} value={spop.desaSubjek}
              onChange={e=>setSpopField('desaSubjek',upper(e.target.value,30))}/></Field>
          <div className="grid grid-cols-2 gap-3">
            <Field id="spop-rw-subjek" label="RW Subjek *">
              <input id="spop-rw-subjek" className={`${inputCls('spop-rw-subjek')} text-center`} inputMode="numeric" maxLength={2}
                value={spop.rwSubjek} onChange={e=>setSpopField('rwSubjek',digits(e.target.value,2))}/></Field>
            <Field id="spop-rt-subjek" label="RT Subjek *">
              <input id="spop-rt-subjek" className={`${inputCls('spop-rt-subjek')} text-center`} inputMode="numeric" maxLength={2}
                value={spop.rtSubjek} onChange={e=>setSpopField('rtSubjek',digits(e.target.value,2))}/></Field>
          </div>
          <Field id="spop-kabupaten" label="Kabupaten / Kota *">
            <input id="spop-kabupaten" className={inputCls('spop-kabupaten')} maxLength={30} value={spop.kabupaten}
              onChange={e=>setSpopField('kabupaten',upper(e.target.value,30))}/></Field>
          <Field id="spop-kode-pos" label="Kode Pos *">
            <input id="spop-kode-pos" className={`${inputCls('spop-kode-pos')} text-center`} inputMode="numeric" maxLength={5}
              value={spop.kodePosSubjek} onChange={e=>setSpopField('kodePosSubjek',digits(e.target.value,5))}/></Field>
          <Field id="spop-penandatangan" label="Nama Penandatangan *">
            <input id="spop-penandatangan" className={inputCls('spop-penandatangan')} maxLength={30} value={spop.namaPenandatangan}
              onChange={e=>setSpopField('namaPenandatangan',upper(e.target.value,30))}/></Field>
          <Field id="spop-tanggal" label="Tanggal Tanda Tangan">
            <input id="spop-tanggal" className={inputCls('spop-tanggal')} type="date" value={spop.tanggalTandaTangan}
              onChange={e=>setSpopField('tanggalTandaTangan',e.target.value)}/></Field>
          <Field id="spop-petugas" label="Petugas Pendata">
            <input id="spop-petugas" className={inputCls('spop-petugas')} maxLength={30} value={spop.petugasPendata}
              onChange={e=>setSpopField('petugasPendata',upper(e.target.value,30))}/></Field>
          <Field id="spop-nip-petugas" label="NIP Petugas Pendata">
            <input id="spop-nip-petugas" className={inputCls('spop-nip-petugas')} inputMode="numeric" maxLength={18} value={spop.nipPetugasPendata}
              onChange={e=>setSpopField('nipPetugasPendata',digits(e.target.value,18))}/></Field>
          <Field id="spop-pejabat" label="Pejabat Berwenang">
            <input id="spop-pejabat" className={inputCls('spop-pejabat')} maxLength={30} value={spop.pejabatBerwenang}
              onChange={e=>setSpopField('pejabatBerwenang',upper(e.target.value,30))}/></Field>
          <Field id="spop-nip-pejabat" label="NIP Pejabat Berwenang">
            <input id="spop-nip-pejabat" className={inputCls('spop-nip-pejabat')} inputMode="numeric" maxLength={18} value={spop.nipPejabatBerwenang}
              onChange={e=>setSpopField('nipPejabatBerwenang',digits(e.target.value,18))}/></Field>
        </div>}

        {/* ---------- SPOP langkah 3 ---------- */}
        {type==='SPOP'&&step===3&&<div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <Field id="spop-jumlah-bangunan" label="Jumlah Bangunan *">
            <input id="spop-jumlah-bangunan" className={inputCls('spop-jumlah-bangunan')} inputMode="numeric" maxLength={3}
              value={spop.jumlahBangunan} onChange={e=>setSpopField('jumlahBangunan',digits(e.target.value,3))}/></Field>
          <Field id="spop-bangunan-ke" label="Bangunan Ke- *">
            <input id="spop-bangunan-ke" className={inputCls('spop-bangunan-ke')} inputMode="numeric" maxLength={3}
              value={spop.bangunanKe} onChange={e=>setSpopField('bangunanKe',digits(e.target.value,3))}/></Field>
          <Field id="spop-luas-bangunan" label="Luas Bangunan (m²) *">
            <input id="spop-luas-bangunan" className={inputCls('spop-luas-bangunan')} inputMode="numeric"
              value={spop.luasBangunan} onChange={e=>setSpopField('luasBangunan',digits(e.target.value,10))}/></Field>
          <Field id="spop-jumlah-lantai" label="Jumlah Lantai *">
            <input id="spop-jumlah-lantai" className={inputCls('spop-jumlah-lantai')} inputMode="numeric" maxLength={3}
              value={spop.jumlahLantai} onChange={e=>setSpopField('jumlahLantai',digits(e.target.value,3))}/></Field>
          <Field id="spop-tahun-dibangun" label="Tahun Dibangun *">
            <input id="spop-tahun-dibangun" className={inputCls('spop-tahun-dibangun')} inputMode="numeric" maxLength={4}
              placeholder="Misal: 2015" value={spop.tahunDibangun}
              onChange={e=>setSpopField('tahunDibangun',digits(e.target.value,4))}/></Field>
          <Field id="spop-tahun-renovasi" label="Tahun Renovasi">
            <input id="spop-tahun-renovasi" className={inputCls('spop-tahun-renovasi')} inputMode="numeric" maxLength={4}
              placeholder="Bila pernah direnovasi" value={spop.tahunRenovasi}
              onChange={e=>setSpopField('tahunRenovasi',digits(e.target.value,4))}/></Field>
          <Field id="spop-daya-listrik" label="Daya Listrik (Watt) *">
            <input id="spop-daya-listrik" className={inputCls('spop-daya-listrik')} inputMode="numeric" maxLength={7}
              placeholder="Misal: 900" value={spop.dayaListrik}
              onChange={e=>setSpopField('dayaListrik',digits(e.target.value,7))}/></Field>
          <div className="sm:col-span-2 lg:col-span-3">
            <ChoiceGroup label="Jenis Bangunan" cols="grid-cols-2 md:grid-cols-4" options={JENIS_BANGUNAN}
              value={spop.jenisBangunan} onChange={v=>setSpopField('jenisBangunan',v)}/></div>
          {KATEGORI_BANGUNAN.map(cat=><div key={cat.id} className="sm:col-span-1 lg:col-span-1">
            <ChoiceGroup label={cat.label} cols="grid-cols-2" options={cat.options}
              value={spop[cat.id]} onChange={v=>setSpopField(cat.id,v)}/></div>)}
        </div>}

        {/* ---------- Preview ---------- */}
        {isPreview&&<div className="mt-6 space-y-4">
          <div className="flex items-start gap-3 rounded-xl border border-emerald-300 bg-emerald-50 p-4">
            <Check className="mt-0.5 shrink-0 text-emerald-800" aria-hidden="true"/>
            <div>
              <p className="font-extrabold uppercase tracking-wide text-emerald-900">
                {type==='SPOP'?'Preview SPOP / LSPOP':'Dokumen pengajuan tergenerate'}</p>
              <p className="text-sm text-emerald-900">
                Periksa dokumen di bawah. Cetak untuk dibawa ke kantor desa, lalu tekan Kirim ke Desa agar pengajuan tercatat.</p>
            </div>
          </div>
          {previewError&&<div role="alert" className="rounded-xl border border-rose-300 bg-rose-50 p-3 font-semibold text-rose-800">
            {previewError} <button type="button" className="action-link text-rose-800 underline" onClick={fetchPreview}>Coba lagi</button></div>}
          <div className="overflow-hidden rounded-xl border-2 border-slate-300 bg-white">
            {previewLoading
              ?<div className="flex h-[60vh] flex-col items-center justify-center gap-3" role="status">
                <span className="h-10 w-10 animate-spin rounded-full border-4 border-slate-300 border-t-emerald-800" aria-hidden="true"/>
                <p className="text-sm font-extrabold uppercase tracking-wide text-slate-600">Menyusun dokumen...</p></div>
              :previewHtml
                ?<iframe title={type==='SPOP'?'Preview SPOP':'Preview dokumen pengajuan'} srcDoc={previewHtml} className="h-[65vh] w-full border-none bg-white"/>
                :<div className="flex h-[40vh] items-center justify-center p-6 text-center text-sm font-semibold text-slate-600">
                  Preview belum tersedia. Tekan Coba lagi di atas, atau tetap kirim pengajuan ke desa.</div>}
          </div>
          {(type==='MUTASI'||type==='PECAH')&&
            <p className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
              Catatan: format dokumen mengikuti standar pengajuan mutasi SPPT PBB Bapenda setempat.
              Gunakan kertas Folio/F4 atau A4 dengan margin yang sesuai saat mencetak.</p>}
        </div>}

        {/* ---------- Navigasi langkah ---------- */}
        <div className="action-bar">
          {step>1&&<button type="button" className="btn btn-light" onClick={back}>
            <ChevronLeft size={18}/> Kembali</button>}
          <div className="flex flex-1 flex-wrap items-center justify-end gap-2">
            {!isPreview&&<button type="button" className="btn btn-green flex-1 sm:flex-none" onClick={next}>
              {type==='SPOP'
                ?(step===3||(step===2&&spop.jenisTanah==='TANAH_KOSONG')?'Preview SPOP':`Lanjut ke ${stepLabels[step]}`)
                :(step===2?'Preview Dokumen':'Lanjut ke Data Objek')}
              <ChevronRight size={18}/></button>}
            {isPreview&&<>
              <button type="button" className="btn btn-light flex-1 sm:flex-none" disabled={previewLoading} onClick={printPreview}>
                <Printer size={18}/> {type==='SPOP'?'Cetak SPOP / LSPOP':'Cetak'}</button>
              <button type="button" className="btn btn-green flex-1 sm:flex-none" disabled={sending} onClick={submit}>
                <Send size={18}/> {sending?'Mengirim...':'Kirim ke Desa'}</button>
            </>}
          </div>
        </div>
          </div>
        </section>
      </div>
    </main>

    {showAreaWarning&&<div role="dialog" aria-modal="true" aria-labelledby="peringatan-luas"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
      onClick={e=>e.target===e.currentTarget&&setShowAreaWarning(false)}>
      <div className="card w-full max-w-md p-6 text-center">
        <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-rose-100 text-rose-700">
          <TriangleAlert size={32} aria-hidden="true"/></div>
        <h2 id="peringatan-luas" className="mt-4 text-xl font-extrabold uppercase">Peringatan Luas Tanah!</h2>
        <p className="mt-2 text-sm text-slate-700">
          Total luas tanah baru (<b className="text-rose-700">{totalBaru} m²</b>) melebihi luas di sistem
          (<b> {luasLama} m²</b>). Apakah Anda yakin ingin melanjutkan dengan data ini?</p>
        <div className="mt-5 grid grid-cols-2 gap-2">
          <button type="button" className="btn btn-light" onClick={()=>setShowAreaWarning(false)}>Cek Ulang</button>
          <button type="button" className="btn btn-red" onClick={()=>{setShowAreaWarning(false);goPreview(3)}}>
            Ya, Lanjutkan</button>
        </div>
      </div>
    </div>}
  </div>
}
