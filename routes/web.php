<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DashboardOPDController;
use App\Http\Controllers\Web\DashboardClaimController;
use App\Http\Controllers\Web\DashboardReferController;
use App\Http\Controllers\Web\DashboardOperationController;
use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Auth\BmsAutoLoginController;

// หน้าแรก (รองรับทั้ง Redirect ปกติ และ HOSxP Dashboard Launch ด้วย bms-session-id)
Route::get('/', function (\Illuminate\Http\Request $request) {
    if ($request->has('bms-session-id') || $request->has('bms_session_id') || $request->has('session_id') || $request->has('session') || $request->has('code')) {
        return app(BmsAutoLoginController::class)->handleLaunch($request);
    }
    return redirect()->to(url('web')); 
});

// BMS Launch Route (สำหรับเปิดโมดูล A-EMR จาก Dashboard URL และ Patient Add-on ใน HOSxP)
Route::get('/bms/aemr', [BmsAutoLoginController::class, 'handleLaunch'])->name('bms.aemr');

// หน้า web หลัก
Route::match(['get','post'],'web', [DashboardController::class, 'index'])->name('web.index');
Route::get('web/bed_dep/{hospcode}', [DashboardController::class, 'bed_dep']);
Route::match(['get','post'],'web/opd', [DashboardOPDController::class, 'index'])->name('web.opd');
Route::get('web/opd/waiting', [\App\Http\Controllers\Web\DashboardOpdWaitingController::class, 'index'])->name('web.opd.waiting');
Route::get('web/opd/waiting-data', [\App\Http\Controllers\Web\DashboardOpdWaitingController::class, 'data'])->name('web.opd.waiting-data');
Route::get('web/opd/waiting-room-data', [\App\Http\Controllers\Web\DashboardOpdWaitingController::class, 'roomData'])->name('web.opd.waiting-room-data');
Route::match(['get','post'],'web/claim', [DashboardClaimController::class, 'index']);
Route::match(['get','post'],'web/refer', [DashboardReferController::class, 'index']);
Route::match(['get','post'],'web/operation', [DashboardOperationController::class, 'index']);
Route::match(['get','post'],'web/opoh', [\App\Http\Controllers\Web\DashboardOpohController::class, 'index'])->name('web.opoh');
Route::get('web/opoh/drug-usage', [\App\Http\Controllers\Web\OpohDrugReportController::class, 'publicReport'])->name('web.opoh.drug-usage');

use App\Http\Controllers\Auth\ProviderIdAuthController;
use App\Http\Controllers\Auth\MophAlert2FAController;

// Login (สำหรับ Modal login)
Route::get('/login', function () {
    return redirect()->to(url('web'));
})->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');

// 2FA MOPH Alert Routes
Route::get('/login/verify-2fa', [MophAlert2FAController::class, 'index'])->name('auth.2fa.index');
Route::post('/login/verify-2fa', [MophAlert2FAController::class, 'verifyOTP'])->middleware('throttle:10,1')->name('auth.2fa.verify');
Route::post('/login/resend-2fa', [MophAlert2FAController::class, 'resendOTP'])->middleware('throttle:5,1')->name('auth.2fa.resend');

// Health ID & Provider ID Routes
Route::prefix('auth/health-id')->name('auth.health-id.')->group(function () {
    Route::get('/redirect', [ProviderIdAuthController::class, 'redirectToProvider'])->name('redirect');
    Route::get('/callback', [ProviderIdAuthController::class, 'handleProviderCallback'])->name('callback');
});

// Logout
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// ถ้าคุณต้องการ page /dashboard ให้ล็อกอินก่อน
Route::middleware('auth:web')->group(function () {
    Route::get('/dashboard', function () {
        return redirect()->to(url('web')); 
    });
    Route::post('/change-password', [LoginController::class, 'changePassword'])->name('change-password');
});

// Manage Area Protected Routes (Admin Only)
Route::middleware(['auth:web', 'admin'])->group(function () {
    Route::get('/manage/settings', [AdminController::class, 'settings'])->name('manage.settings');
    Route::get('/manage/monitor', [AdminController::class, 'monitor'])->name('manage.monitor');
    // ปฏิทินวันหยุด (แท็บในหน้าตั้งค่าระบบ)
    Route::get('/manage/settings/holidays', [\App\Http\Controllers\Web\HolidayController::class, 'index'])->name('manage.holidays.index');
    Route::get('/manage/settings/holidays/preview', [\App\Http\Controllers\Web\HolidayController::class, 'preview'])->name('manage.holidays.preview');
    Route::post('/manage/settings/holidays', [\App\Http\Controllers\Web\HolidayController::class, 'store'])->name('manage.holidays.store');
    Route::post('/manage/settings/holidays/import', [\App\Http\Controllers\Web\HolidayController::class, 'import'])->name('manage.holidays.import');
    Route::delete('/manage/settings/holidays/{date}', [\App\Http\Controllers\Web\HolidayController::class, 'destroy'])->name('manage.holidays.destroy');

    // สำรองและกู้คืนฐานข้อมูล (แท็บในหน้าตั้งค่าระบบ)
    Route::get('/manage/settings/backups', [\App\Http\Controllers\Web\BackupController::class, 'index'])->name('manage.backup.index');
    Route::post('/manage/settings/backups', [\App\Http\Controllers\Web\BackupController::class, 'store'])->name('manage.backup.store');
    Route::get('/manage/settings/backups/{filename}/download', [\App\Http\Controllers\Web\BackupController::class, 'download'])->name('manage.backup.download');
    Route::post('/manage/settings/backups/{filename}/restore', [\App\Http\Controllers\Web\BackupController::class, 'restore'])->name('manage.backup.restore');
    Route::delete('/manage/settings/backups/{filename}', [\App\Http\Controllers\Web\BackupController::class, 'destroy'])->name('manage.backup.destroy');

    // Log ระบบ (แท็บในหน้าตั้งค่าระบบ)
    Route::get('/manage/settings/logs', [\App\Http\Controllers\Web\SystemLogController::class, 'index'])->name('manage.logs.index');
    Route::get('/manage/settings/logs/download', [\App\Http\Controllers\Web\SystemLogController::class, 'download'])->name('manage.logs.download');
    Route::delete('/manage/settings/logs', [\App\Http\Controllers\Web\SystemLogController::class, 'clear'])->name('manage.logs.clear');
    Route::post('/manage/settings/moph', [AdminController::class, 'updateMophSettings'])->name('manage.settings.moph');
    Route::post('/manage/settings/smart-emr', [AdminController::class, 'updateSmartEmrSettings'])->name('manage.settings.smart-emr');
    Route::post('/manage/settings/smart-emr/test', [AdminController::class, 'testSmartEmrConnection'])->middleware('throttle:20,1')->name('manage.settings.smart-emr.test');
    Route::get('/manage/settings/upgrade-stream', [AdminController::class, 'upgradeStructureStream'])->name('manage.settings.upgrade-stream');
    Route::post('/manage/settings/upgrade-structure', [AdminController::class, 'upgradeStructure'])->name('manage.settings.upgrade-structure');
    Route::post('/manage/settings/git-pull', [AdminController::class, 'gitPull'])->name('manage.git-pull');
    Route::put('/manage/settings/hospitals/{hospcode}/hosxp-version', [AdminController::class, 'updateHosxpVersion'])->name('manage.settings.hospitals.hosxp-version');
    Route::post('/manage/settings/bed-types', [AdminController::class, 'createBedType'])->name('manage.settings.bed-types.create');
    Route::put('/manage/settings/bed-types/{bed_code}', [AdminController::class, 'updateBedType'])->name('manage.settings.bed-types.update');
    Route::delete('/manage/settings/bed-types/{bed_code}', [AdminController::class, 'deleteBedType'])->name('manage.settings.bed-types.delete');

    // User Management Routes
    Route::get('/manage/users', [AdminController::class, 'users'])->name('manage.users');
    Route::get('/manage/users/search-doctors', [AdminController::class, 'searchDoctors'])->name('manage.users.search-doctors');
    Route::post('/manage/users', [AdminController::class, 'createUser'])->name('manage.users.create');
    Route::put('/manage/users/{user}', [AdminController::class, 'updateUser'])->name('manage.users.update');
    Route::delete('/manage/users/{user}', [AdminController::class, 'deleteUser'])->name('manage.users.delete');
    Route::post('/manage/users/{user}/reset-password', [AdminController::class, 'resetPassword'])->name('manage.users.reset-password');

    // จับคู่ห้องตรวจกับคลินิก (ปุ่ม "ห้องตรวจ" ในหน้าจัดการ Agent)
    Route::get('/manage/clinics/departments', [\App\Http\Controllers\Web\ClinicController::class, 'departments'])->name('manage.clinics.departments');
    Route::put('/manage/clinics/departments', [\App\Http\Controllers\Web\ClinicController::class, 'saveDepartments'])->name('manage.clinics.departments.save');
    Route::post('/manage/clinics/groups', [\App\Http\Controllers\Web\ClinicController::class, 'storeGroup'])->name('manage.clinics.groups.store');
    Route::put('/manage/clinics/groups/{code}', [\App\Http\Controllers\Web\ClinicController::class, 'updateGroup'])->name('manage.clinics.groups.update');
    Route::delete('/manage/clinics/groups/{code}', [\App\Http\Controllers\Web\ClinicController::class, 'destroyGroup'])->name('manage.clinics.groups.destroy');
    Route::put('/manage/clinics/report', [\App\Http\Controllers\Web\ClinicController::class, 'setReport'])->name('manage.clinics.report');

    // ดูข้อมูลพื้นฐานรายโรงพยาบาล (master_drugitems, master_labitems, master_pttype, master_doctor)
    Route::get('/manage/master/{type}', [\App\Http\Controllers\Web\MasterDataWebController::class, 'list'])->name('manage.master.list');

    // Hospital Agent Management Routes
    Route::get('/manage/agents', [\App\Http\Controllers\Web\AgentWebController::class, 'index'])->name('manage.agents');
    Route::post('/manage/agents/remote-sync', [\App\Http\Controllers\Web\AgentWebController::class, 'dispatchRemoteSync'])->name('manage.agents.remote-sync');
    Route::post('/manage/agents/remote-update', [\App\Http\Controllers\Web\AgentWebController::class, 'dispatchRemoteUpdate'])->name('manage.agents.remote-update');
    Route::post('/manage/agents/queries', [\App\Http\Controllers\Web\AgentWebController::class, 'updateQueries'])->name('manage.agents.update-queries');
    Route::post('/manage/agents/queries/reset', [\App\Http\Controllers\Web\AgentWebController::class, 'resetQueries'])->name('manage.agents.reset-queries');
    Route::get('/manage/agents/sql-catalog', [\App\Http\Controllers\Web\AgentWebController::class, 'sqlCatalog'])->name('manage.agents.sql-catalog');
    Route::post('/manage/agents/sql-preview', [\App\Http\Controllers\Web\AgentWebController::class, 'sqlPreview'])->name('manage.agents.sql-preview');
    Route::post('/manage/agents/lookup-icd10', [\App\Http\Controllers\Web\AgentWebController::class, 'updatePpIcd10'])->name('manage.agents.update-icd10');
    Route::post('/manage/agents/lookup-icd10/reset', [\App\Http\Controllers\Web\AgentWebController::class, 'resetPpIcd10'])->name('manage.agents.reset-icd10');
    Route::post('/manage/agents/{hcode}/token', [\App\Http\Controllers\Web\AgentWebController::class, 'issueToken'])->name('manage.agents.issue-token');
    Route::post('/manage/agents/{hcode}/token/reveal', [\App\Http\Controllers\Web\AgentWebController::class, 'revealToken'])->middleware('throttle:30,1')->name('manage.agents.reveal-token');
    Route::post('/manage/agents/schedule', [\App\Http\Controllers\Web\AgentWebController::class, 'updateSchedule'])->name('manage.agents.update-schedule');
    Route::get('/manage/agents/download-exe', [\App\Http\Controllers\Web\AgentWebController::class, 'downloadExe'])->name('manage.agents.download-exe');
    Route::get('/manage/agents/{hcode}/status-logs', [\App\Http\Controllers\Web\AgentWebController::class, 'getAgentStatusLogs'])->name('manage.agents.status-logs');
    Route::post('/manage/agents/{hcode}/clear-error', [\App\Http\Controllers\Web\AgentWebController::class, 'clearAgentError'])->name('manage.agents.clear-error');
});

// A-EMR Routes (รองรับทั้ง Web Authentication ปกติ และ HOSxP BMS Session โดยตรวจสิทธิ์ใน Controller)
Route::post('/manage/aemr/search', [\App\Http\Controllers\Web\AemrWebController::class, 'search'])->middleware('throttle:60,1')->name('manage.aemr.search');
Route::post('/manage/aemr/visit-detail', [\App\Http\Controllers\Web\AemrWebController::class, 'visitDetail'])->middleware('throttle:60,1')->name('manage.aemr.visit-detail');
Route::get('/aemr/hosxp-viewer', [\App\Http\Controllers\Web\AemrWebController::class, 'hosxpViewer'])->name('aemr.hosxp.viewer');
Route::get('/bms/aemr/viewer', [\App\Http\Controllers\Web\AemrWebController::class, 'hosxpViewer'])->name('bms.aemr.viewer');

// Manage Data Routes (Requires Web Authentication, access checked in Controller)
Route::middleware(['auth:web'])->group(function () {
    Route::get('/manage', [AdminController::class, 'index'])->name('manage.index');
    
    // A-EMR Web Manage Routes
    Route::get('/manage/aemr', [\App\Http\Controllers\Web\AemrWebController::class, 'index'])->name('manage.aemr.index');
    Route::get('/manage/aemr/logs', [\App\Http\Controllers\Web\AemrWebController::class, 'logs'])->name('manage.aemr.logs');
    Route::post('/manage/aemr/test-bms', [\App\Http\Controllers\Web\AemrWebController::class, 'testBmsConnection'])->middleware('throttle:20,1')->name('manage.aemr.test-bms');


    Route::get('/manage/death-data', [\App\Http\Controllers\Web\DeathDataController::class, 'index'])->name('manage.death-data.index');
    Route::post('/manage/death-data/import', [\App\Http\Controllers\Web\DeathDataController::class, 'import'])->name('manage.death-data.import');
    Route::get('/manage/birth-data', [\App\Http\Controllers\Web\BirthDataController::class, 'index'])->name('manage.birth-data.index');
    Route::post('/manage/birth-data/import', [\App\Http\Controllers\Web\BirthDataController::class, 'import'])->name('manage.birth-data.import');

    // OPOH Doctor Management Routes
    Route::get('/manage/opoh', [\App\Http\Controllers\Web\DashboardOpohController::class, 'manageIndex'])->name('manage.opoh.index');
    Route::get('/manage/opoh/doctors-list', [\App\Http\Controllers\Web\DashboardOpohController::class, 'getDoctorsList'])->name('manage.opoh.doctors.list');
    Route::post('/manage/opoh/doctors', [\App\Http\Controllers\Web\DashboardOpohController::class, 'storeDoctor'])->name('manage.opoh.doctors.store');
    Route::match(['put', 'post'], '/manage/opoh/doctors/{id}', [\App\Http\Controllers\Web\DashboardOpohController::class, 'updateDoctor'])->name('manage.opoh.doctors.update');
    Route::delete('/manage/opoh/doctors/{id}', [\App\Http\Controllers\Web\DashboardOpohController::class, 'deleteDoctor'])->name('manage.opoh.doctors.delete');
    Route::post('/manage/opoh/doctors/{id}/toggle', [\App\Http\Controllers\Web\DashboardOpohController::class, 'toggleDoctorStatus'])->name('manage.opoh.doctors.toggle');
    Route::get('/manage/opoh/doctors/{id}/income-categories', [\App\Http\Controllers\Web\DashboardOpohController::class, 'getDoctorIncomeCategories'])->name('manage.opoh.doctors.income-categories');
    // จัดการสาขาเฉพาะทาง OPOH (opoh_specialties)
    Route::get('/manage/opoh/specialties', [\App\Http\Controllers\Web\DashboardOpohController::class, 'getSpecialties'])->name('manage.opoh.specialties.list');
    Route::post('/manage/opoh/specialties', [\App\Http\Controllers\Web\DashboardOpohController::class, 'storeSpecialty'])->name('manage.opoh.specialties.store');
    Route::match(['put', 'post'], '/manage/opoh/specialties/{code}', [\App\Http\Controllers\Web\DashboardOpohController::class, 'updateSpecialty'])->name('manage.opoh.specialties.update');
    Route::delete('/manage/opoh/specialties/{code}', [\App\Http\Controllers\Web\DashboardOpohController::class, 'deleteSpecialty'])->name('manage.opoh.specialties.delete');
    // รายเคสของแพทย์ (ข้อมูลระบุตัวผู้ป่วย - เฉพาะ allow_opoh, ดึงสดผ่าน agent)
    Route::get('/manage/opoh/doctor-records', [\App\Http\Controllers\Web\DashboardOpohController::class, 'getDoctorRecords'])->name('manage.opoh.doctor-records');
    Route::get('/manage/opoh/doctor-records/export', [\App\Http\Controllers\Web\DashboardOpohController::class, 'exportDoctorRecords'])->name('manage.opoh.doctor-records.export');
    Route::get('/manage/opoh/indiv-export', [\App\Http\Controllers\Web\DashboardOpohController::class, 'exportIndiv'])->name('manage.opoh.indiv-export');
    Route::get('/manage/opoh/drug-records', [\App\Http\Controllers\Web\OpohDrugReportController::class, 'liveRecords'])->name('manage.opoh.drug-records');
    Route::get('/manage/opoh/drug-records/export', [\App\Http\Controllers\Web\OpohDrugReportController::class, 'exportLiveRecords'])->name('manage.opoh.drug-records.export');

    // จัดการบัญชียากลาง OPOH และจับคู่รายการยาแต่ละ รพ. (Admin หรือผู้มีสิทธิ์ OPOH)
    Route::get('/manage/opoh-drugs', [\App\Http\Controllers\Web\OpohDrugController::class, 'index'])->name('manage.opoh-drugs.index');
    Route::get('/manage/opoh-drugs/suggest', [\App\Http\Controllers\Web\OpohDrugController::class, 'suggestNames'])->name('manage.opoh-drugs.suggest');
    Route::get('/manage/opoh-drugs/hospital-drugs', [\App\Http\Controllers\Web\OpohDrugController::class, 'hospitalDrugs'])->name('manage.opoh-drugs.hospital-drugs');
    Route::post('/manage/opoh-drugs', [\App\Http\Controllers\Web\OpohDrugController::class, 'store'])->name('manage.opoh-drugs.store');
    Route::put('/manage/opoh-drugs/map', [\App\Http\Controllers\Web\OpohDrugController::class, 'saveMappings'])->name('manage.opoh-drugs.map');
    Route::post('/manage/opoh-drugs/{code}/auto-map-gpu', [\App\Http\Controllers\Web\OpohDrugController::class, 'autoMapByGpu'])->name('manage.opoh-drugs.auto-map-gpu');
    Route::put('/manage/opoh-drugs/{code}', [\App\Http\Controllers\Web\OpohDrugController::class, 'update'])->name('manage.opoh-drugs.update');
    Route::delete('/manage/opoh-drugs/{code}', [\App\Http\Controllers\Web\OpohDrugController::class, 'destroy'])->name('manage.opoh-drugs.destroy');
});