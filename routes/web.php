<?php
use App\Http\Controllers\{AppNotificationController,AssignmentController,AuthController,BackupController,DashboardController,EspptController,PortalController,ProfileController,PushController,ReceiptController,ReportController,SettingsController,TaxDataController,UserController,ModuleController,InstallController};
use Illuminate\Support\Facades\Route;

Route::get('/install',[InstallController::class,'index'])->name('install');
Route::post('/install',[InstallController::class,'store'])->middleware('throttle:5,1')->name('install.store');
Route::get('/', [PortalController::class,'index'])->name('portal');
Route::redirect('/portal', '/');
Route::post('/cek', [PortalController::class,'search'])->middleware('throttle:30,1')->name('portal.search');
Route::get('/api-peta/publik', [PortalController::class,'publicMap'])->middleware('throttle:30,1')->name('portal.map');
Route::post('/cek/pin', [PortalController::class,'pin'])->middleware('throttle:10,1')->name('portal.pin');
Route::get('/kwitansi/{tax}', ReceiptController::class)->name('receipt');
Route::get('/kwitansi/{tax}/pdf', [ReceiptController::class,'pdf'])->name('receipt.pdf');
Route::get('/esppt/{tax}/unduh', [EspptController::class,'download'])->middleware('throttle:10,1')->name('esppt.download');
Route::get('/tanda-tangan/{user}', [ProfileController::class,'showSignature'])->middleware('throttle:30,1')->name('profile.signature.show');
Route::get('/spop',[ModuleController::class,'submissionForm'])->name('spop');
Route::get('/pengajuan',[ModuleController::class,'submissionForm'])->name('pengajuan');
Route::post('/pengajuan',[ModuleController::class,'submissionStore'])->middleware('throttle:10,1')->name('submission.store');

Route::middleware('guest')->group(function(){
    Route::get('/login',[AuthController::class,'login'])->name('login');
    Route::post('/login',[AuthController::class,'attempt'])->middleware('throttle:10,1');
});
Route::middleware('auth')->group(function(){
    Route::post('/logout',[AuthController::class,'logout'])->name('logout');
    Route::get('/ganti-password',[AuthController::class,'changePassword'])->name('password.change');
    Route::post('/ganti-password',[AuthController::class,'updatePassword'])->name('password.update');
    Route::middleware('password.changed')->group(function(){
        Route::get('/dashboard',DashboardController::class)->name('dashboard');
        Route::get('/data-pajak',[TaxDataController::class,'index'])->name('tax.index');
        Route::get('/data-pajak/{tax}',[TaxDataController::class,'show'])->name('tax.show');
        Route::get('/data-pajak-export',[TaxDataController::class,'export'])->name('tax.export');
        Route::middleware('role:ADMIN,PENARIK')->group(function(){
            Route::post('/data-pajak/{tax}/pembayaran',[TaxDataController::class,'payment'])->name('tax.payment');
            Route::post('/data-pajak-bulk-lunas',[TaxDataController::class,'bulkLunas'])->name('tax.bulk');
        });
        Route::get('/peta',[ModuleController::class,'gis'])->name('gis');
        Route::get('/api-peta/wp',[ModuleController::class,'gisData'])->name('gis.data');
        Route::get('/arsip',[ModuleController::class,'archive'])->name('archive');
        Route::get('/arsip/{archive}/unduh',[ModuleController::class,'archiveDownload'])->name('archive.download');
        Route::get('/transfer',[ModuleController::class,'transfers'])->name('transfers');
        Route::get('/notifikasi',[PushController::class,'index'])->name('notifications');
        Route::post('/notifikasi/baca-semua',[AppNotificationController::class,'markAllRead'])->name('notifications.readAll');
        Route::post('/notifikasi/{notification}/baca',[AppNotificationController::class,'markRead'])->name('notifications.read');
        Route::get('/profil',[ProfileController::class,'index'])->name('profile');
        Route::put('/profil',[ProfileController::class,'update'])->name('profile.update');
        Route::post('/profil/password',[ProfileController::class,'password'])->name('profile.password');
        Route::post('/profil/avatar',[ProfileController::class,'avatar'])->name('profile.avatar');
        Route::delete('/profil/avatar',[ProfileController::class,'destroyAvatar'])->name('profile.avatar.destroy');
        Route::post('/profil/tanda-tangan',[ProfileController::class,'signature'])->name('profile.signature');
        Route::delete('/profil/tanda-tangan',[ProfileController::class,'destroySignature'])->name('profile.signature.destroy');
        Route::get('/avatar/{user}',[ProfileController::class,'showAvatar'])->name('profile.avatar.show');
        Route::post('/notifikasi/langganan',[PushController::class,'subscribe'])->name('push.subscribe');
        Route::delete('/notifikasi/langganan',[PushController::class,'unsubscribe'])->name('push.unsubscribe');
        Route::post('/notifikasi/uji',[PushController::class,'test'])->name('push.test');
        Route::middleware('role:ADMIN,PENARIK')->group(function(){
            Route::get('/laporan',[ReportController::class,'index'])->name('report');
            Route::get('/laporan/excel',[ReportController::class,'xlsx'])->name('report.xlsx');
            Route::get('/laporan/pdf',[ReportController::class,'pdf'])->name('report.pdf');
        });
        Route::middleware('role:ADMIN,PENARIK')->group(function(){
            Route::post('/transfer',[ModuleController::class,'transferStore'])->name('transfer.store');
            Route::post('/transfer/{transfer}/respons',[ModuleController::class,'transferRespond'])->name('transfer.respond');
            Route::post('/bapenda/sinkron',[ModuleController::class,'bapendaBulk'])->name('bapenda.bulk');
        });
        Route::middleware('role:ADMIN')->group(function(){
            Route::get('/penugasan-wilayah',[AssignmentController::class,'index'])->name('assignment.index');
            Route::post('/penugasan-wilayah',[AssignmentController::class,'store'])->name('assignment.store');
            Route::get('/pengajuan-masuk',[ModuleController::class,'submissions'])->name('submissions');
            Route::post('/pengajuan-masuk/{submission}',[ModuleController::class,'submissionProcess'])->name('submission.process');
            Route::post('/peta/upload',[ModuleController::class,'gisUpload'])->name('gis.upload');
            Route::put('/peta/poligon',[ModuleController::class,'gisUpdate'])->name('gis.update');
            Route::post('/arsip',[ModuleController::class,'archiveUpload'])->name('archive.upload');
            Route::post('/arsip-massal',[ModuleController::class,'archiveBulk'])->name('archive.bulk');
            Route::delete('/arsip/{archive}',[ModuleController::class,'archiveDestroy'])->name('archive.destroy');
            Route::post('/arsip/{archive}/pindai-ulang',[ModuleController::class,'archiveRescan'])->name('archive.rescan');
            Route::post('/arsip/{archive}/konfirmasi',[ModuleController::class,'archiveConfirm'])->name('archive.confirm');
            Route::get('/log-aktivitas',[ModuleController::class,'activityLog'])->name('activity');
            Route::post('/data-pajak',[TaxDataController::class,'store'])->name('tax.store');
            Route::put('/data-pajak/{tax}',[TaxDataController::class,'update'])->name('tax.update');
            Route::delete('/data-pajak/{tax}',[TaxDataController::class,'destroy'])->name('tax.destroy');
            Route::post('/data-pajak-import',[TaxDataController::class,'import'])->name('tax.import');
            Route::get('/pengguna',[UserController::class,'index'])->name('users.index');
            Route::post('/pengguna',[UserController::class,'store'])->name('users.store');
            Route::put('/pengguna/{user}',[UserController::class,'update'])->name('users.update');
            Route::delete('/pengguna/{user}',[UserController::class,'destroy'])->name('users.destroy');
            Route::get('/pengaturan',[SettingsController::class,'index'])->name('settings');
            Route::post('/pengaturan',[SettingsController::class,'update'])->name('settings.update');
            Route::get('/backup',[BackupController::class,'index'])->name('backup');
            Route::get('/backup/unduh',[BackupController::class,'download'])->name('backup.download');
            Route::post('/backup/restore',[BackupController::class,'restore'])->name('backup.restore');
        });
    });
});
