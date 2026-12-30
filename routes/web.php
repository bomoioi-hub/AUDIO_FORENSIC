<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

Route::get('/install/{step?}', [C\InstallController::class, 'show'])->where('step', '[1-9]|10|11')->name('install');
Route::post('/install/{step}', [C\InstallController::class, 'store'])->where('step', '[1-9]|10')->name('install.store');

// Publik
Route::view('/', 'public.landing')->name('landing');
Route::view('/kebijakan-privasi', 'public.privacy')->name('privacy');
Route::get('/aset/{kind}', C\AssetController::class)->where('kind', 'logo|favicon')->name('asset');

Route::controller(C\RegistrationController::class)->group(function () {
    Route::get('/registrasi', 'create')->name('register');
    Route::post('/registrasi', 'store')->middleware('throttle:register')->name('register.store');
    Route::middleware('throttle:upload')->group(function () {
        Route::post('/registrasi/unggah', 'uploadStart')->name('upload.start');
        Route::post('/registrasi/unggah/{uuid}/potongan', 'uploadChunk')->whereUuid('uuid')->name('upload.chunk');
        Route::post('/registrasi/unggah/{uuid}/selesai', 'uploadFinish')->whereUuid('uuid')->name('upload.finish');
        Route::delete('/registrasi/unggah/{uuid}', 'uploadDiscard')->whereUuid('uuid')->name('upload.discard');
    });
    Route::get('/registrasi/{registration}/bukti', 'receipt')->name('register.receipt');
    Route::get('/registrasi/{registration}/bukti.pdf', 'receiptPdf')->name('register.receipt.pdf');
});

Route::controller(C\StatusController::class)->prefix('status')->group(function () {
    Route::get('/', 'form')->name('status.form');
    Route::post('/', 'open')->name('status.open');
    Route::post('/keluar', 'close')->name('status.close');
    Route::get('/{registration}', 'show')->name('status.show');
    Route::get('/{registration}/data', 'data')->name('status.data');
    Route::post('/{registration}/privasi', 'privacy')->middleware('throttle:10,60')->name('status.privacy');
});

Route::controller(C\VerificationController::class)->middleware('throttle:verify')->prefix('verifikasi')->group(function () {
    Route::get('/registrasi/{registration}', 'registration')->name('verify.registration');
    Route::get('/laporan/{verification}', 'report')->name('verify.report');
    Route::post('/laporan/{verification}/hash', 'hash')->middleware('auth')->name('verify.hash');
});

Route::controller(C\AuthController::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', 'form')->name('login');
        Route::post('/login', 'login')->name('login.store');
        Route::get('/login/verifikasi', 'challenge')->name('2fa');
        Route::post('/login/verifikasi', 'verify')->middleware('throttle:10,5')->name('2fa.store');
        Route::get('/lupa-kata-sandi', 'forgot')->name('password.request');
        Route::post('/lupa-kata-sandi', 'sendReset')->middleware('throttle:5,15')->name('password.email');
        Route::get('/atur-ulang/{token}', 'reset')->name('password.reset');
        Route::post('/atur-ulang', 'updatePassword')->middleware('throttle:10,15')->name('password.update');
    });
    Route::post('/logout', 'logout')->middleware('auth')->name('logout');
});

// Hasil pemeriksaan: dapat dibuka petugas maupun pemohon; setiap metode memeriksa EvidencePolicy.
Route::controller(C\EvidenceController::class)->prefix('pemeriksaan/{evidence}')->group(function () {
    Route::get('/', 'show')->name('evidence.show');
    Route::get('/audio', 'stream')->name('evidence.stream');
    Route::get('/turunan/{derivative}', 'derivative')->scopeBindings()->name('evidence.derivative');
    Route::get('/ekspor/{format}', 'export')->name('evidence.export');
});
Route::get('/laporan/{report}/unduh', [C\ReportController::class, 'download'])->name('reports.download');

Route::middleware('auth')->group(function () {
    Route::get('/beranda', [C\AccountController::class, 'home'])->name('home.user');
    Route::get('/riwayat', [C\AccountController::class, 'history'])->middleware('can:applicant.access')->name('history');
    Route::post('/riwayat/tautkan/{registration}', [C\AccountController::class, 'link'])->middleware('can:applicant.access')->name('history.link');
    Route::controller(C\AccountController::class)->prefix('akun')->name('account.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->name('update');
        Route::put('/kata-sandi', 'password')->name('password');
        Route::post('/dua-langkah', 'enable2fa')->name('2fa.enable');
        Route::put('/dua-langkah', 'confirm2fa')->middleware('throttle:10,5')->name('2fa.confirm');
        Route::delete('/dua-langkah', 'disable2fa')->name('2fa.disable');
        Route::post('/token', 'createToken')->name('token.create');
        Route::delete('/token/{id}', 'deleteToken')->whereNumber('id')->name('token.delete');
        Route::get('/tanda-tangan', 'signature')->name('signature');
    });
    Route::get('/notifikasi', [C\AccountController::class, 'notifications'])->name('notifications');
    Route::get('/notifikasi/jumlah', [C\AccountController::class, 'unread'])->name('notifications.unread');
    Route::post('/notifikasi/baca', [C\AccountController::class, 'readAll'])->name('notifications.read');
    Route::get('/notifikasi/{id}', [C\AccountController::class, 'openNotification'])->whereUuid('id')->name('notifications.open');
});

Route::middleware(['auth', 'staff'])->group(function () {
    Route::get('/dasbor', C\DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');

    Route::controller(C\RegistrationAdminController::class)->middleware('can:registrations.manage')->prefix('data-registrasi')->name('registrations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{registration}', 'show')->name('show');
        Route::post('/{registration}/kode', 'reissue')->name('reissue');
    });
    Route::resource('institusi', C\InstitutionController::class)->except(['show', 'destroy', 'create', 'edit'])->parameters(['institusi' => 'institution'])->names('institutions')->middleware('can:institutions.manage');

    Route::controller(C\CaseController::class)->prefix('kasus')->name('cases.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{case}', 'show')->name('show');
        Route::put('/{case}', 'update')->name('update');
        Route::post('/{case}/status', 'status')->name('status');
        Route::post('/{case}/tugas', 'assign')->middleware('can:cases.assign')->name('assign');
        Route::delete('/{case}/tugas/{assignment}', 'unassign')->middleware('can:cases.assign')->name('unassign');
        Route::post('/{case}/rilis', 'release')->name('release');
        Route::post('/{case}/barang-bukti', 'addEvidence')->middleware('can:evidence.manage')->name('evidence');
        Route::post('/{case}/custody', 'custody')->middleware('can:custody.record')->name('custody');
    });

    Route::get('/barang-bukti', [C\EvidenceController::class, 'index'])->name('evidence.index');
    Route::controller(C\EvidenceController::class)->prefix('pemeriksaan/{evidence}')->name('evidence.')->group(function () {
        Route::get('/asli', 'original')->name('original');
        Route::post('/verifikasi', 'verify')->name('verify');
        Route::post('/penahanan', 'hold')->middleware('can:evidence.manage')->name('hold');
        Route::delete('/isi', 'purge')->middleware('can:evidence.purge')->name('purge');
    });
    Route::controller(C\ExaminationController::class)->prefix('pemeriksaan/{evidence}')->name('exam.')->group(function () {
        Route::post('/proses', 'run')->name('run');
        Route::get('/proses/{job}', 'job')->scopeBindings()->name('job');
        Route::put('/segmen/{segment}', 'segment')->whereNumber('segment')->name('segment');
        Route::get('/segmen/{segment}/riwayat', 'revisions')->whereNumber('segment')->name('revisions');
        Route::post('/transkripsi/validasi', 'validateTranscript')->name('transcript.validate');
        Route::put('/pembicara/{speaker}', 'speaker')->whereNumber('speaker')->name('speaker');
        Route::post('/pembicara/gabung', 'mergeSpeakers')->name('speaker.merge');
        Route::post('/pembicara/pisah', 'splitSpeaker')->name('speaker.split');
        Route::post('/anotasi', 'annotate')->name('annotate');
        Route::post('/anotasi/{annotation}/validasi', 'validateAnnotation')->name('annotation.validate');
        Route::delete('/anotasi/{annotation}', 'withdrawAnnotation')->name('annotation.withdraw');
        Route::get('/anotasi/{annotation}/lampiran', 'attachment')->name('annotation.attachment');
        Route::post('/penanda', 'bookmark')->name('bookmark');
        Route::delete('/penanda/{bookmark}', 'deleteBookmark')->whereNumber('bookmark')->name('bookmark.delete');
        Route::put('/temuan/{finding}', 'finding')->whereNumber('finding')->name('finding');
        Route::post('/asisten', 'assistant')->name('assistant');
    });

    Route::controller(C\JobController::class)->middleware('can:jobs.monitor')->prefix('proses-ai')->name('jobs.')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    Route::post('/proses-ai/{job}/lanjutkan', [C\JobController::class, 'resume'])->name('jobs.resume');
    Route::post('/proses-ai/{job}/batalkan', [C\JobController::class, 'cancel'])->name('jobs.cancel');

    Route::controller(C\ReportController::class)->group(function () {
        Route::get('/laporan', 'index')->name('reports.index');
        Route::post('/kasus/{case}/laporan', 'store')->name('reports.store');
        Route::prefix('laporan/{report}')->name('reports.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::get('/pratinjau/{kind}', 'preview')->where('kind', 'lengkap|ringkas')->name('preview');
            Route::get('/docx', 'docx')->name('docx');
            Route::post('/ajukan', 'submit')->name('submit');
            Route::post('/tinjau', 'review')->name('review');
            Route::post('/terbitkan', 'publish')->name('publish');
            Route::post('/cabut', 'revoke')->name('revoke');
        });
    });

    Route::resource('evaluasi', C\EvaluationController::class)->only(['index', 'store'])->names('evaluations')->middleware('can:evaluation.manage');
    Route::controller(C\PrivacyController::class)->middleware('can:privacy.manage')->prefix('permintaan-privasi')->name('privacy.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/{privacyRequest}', 'update')->name('update');
    });

    Route::controller(C\UserController::class)->middleware('can:users.manage')->prefix('pengguna')->name('users.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/baru', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{user}', 'edit')->name('edit');
        Route::put('/{user}', 'update')->name('update');
        Route::delete('/{user}/dua-langkah', 'reset2fa')->name('2fa.reset');
    });
    Route::controller(C\RoleController::class)->middleware('can:roles.manage')->prefix('role')->name('roles.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{role}', 'update')->whereNumber('role')->name('update');
        Route::delete('/{role}', 'destroy')->whereNumber('role')->name('destroy');
    });
    Route::controller(C\TemplateController::class)->middleware('can:templates.manage')->prefix('template-laporan')->name('templates.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{template}', 'update')->whereNumber('template')->name('update');
    });
    Route::get('/audit', [C\AuditController::class, 'index'])->middleware('can:audit.view')->name('audit.index');
    Route::post('/audit/verifikasi', [C\AuditController::class, 'verify'])->middleware('can:audit.view')->name('audit.verify');

    Route::controller(C\SettingController::class)->middleware('can:settings.manage')->prefix('pengaturan')->name('settings.')->group(function () {
        Route::get('/instansi', 'institution')->name('institution');
        Route::put('/instansi', 'saveInstitution')->name('institution.save');
        Route::get('/model', 'models')->name('models');
        Route::put('/model/{model}', 'saveModel')->whereNumber('model')->name('models.save');
        Route::get('/sistem', 'system')->name('system');
        Route::post('/uji/{service}', 'test')->where('service', 'python|database|ffmpeg|storage|queue')->name('test');
        Route::get('/{group?}', 'edit')->name('edit');
        Route::put('/{group}', 'update')->name('update');
    });
    Route::controller(C\BackupController::class)->middleware('can:backup.manage')->prefix('cadangan')->name('backups.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{backup}/verifikasi', 'verify')->name('verify');
        Route::get('/{backup}/unduh', 'download')->name('download');
        Route::post('/{backup}/pulihkan', 'restore')->middleware('can:backup.restore')->name('restore');
    });
});
