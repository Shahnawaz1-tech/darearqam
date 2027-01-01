<?php

use App\Http\Controllers\Admin\AcademicReportController;
use App\Http\Controllers\Admin\AcademicSessionController;
use App\Http\Controllers\Admin\AdmissionApplicationController;
use App\Http\Controllers\Admin\AdmissionDocumentController;
use App\Http\Controllers\Admin\AdmissionFeeController;
use App\Http\Controllers\Admin\AdmissionMeetingController;
use App\Http\Controllers\Admin\AdmissionReportController;
use App\Http\Controllers\Admin\AdmissionSettingsController;
use App\Http\Controllers\Admin\AdmissionSetupController;
use App\Http\Controllers\Admin\AttendanceAlertSettingsController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\CashBookController;
use App\Http\Controllers\Admin\ChallanController;
use App\Http\Controllers\Admin\ClassController;
use App\Http\Controllers\Admin\ClearApplicationCachesController;
use App\Http\Controllers\Admin\ContactInquiryController;
use App\Http\Controllers\Admin\DashboardStatsController;
use App\Http\Controllers\Admin\DefaulterController;
use App\Http\Controllers\Admin\DemoDataController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DismissSetupController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\DonationController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\ExamController;
use App\Http\Controllers\Admin\ExamMarksController;
use App\Http\Controllers\Admin\ExamRecheckController;
use App\Http\Controllers\Admin\ExamTimetableController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\FeeController;
use App\Http\Controllers\Admin\FeePaymentController;
use App\Http\Controllers\Admin\FeeSetupController;
use App\Http\Controllers\Admin\GlobalSearchController;
use App\Http\Controllers\Admin\HifzController;
use App\Http\Controllers\Admin\HomepageController;
use App\Http\Controllers\Admin\MadrasaPlanController;
use App\Http\Controllers\Admin\NoticeController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PaymentAccountController;
use App\Http\Controllers\Admin\PlanCheckoutController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\SalaryController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffAttendanceController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentEnrollmentController;
use App\Http\Controllers\Admin\StudentLoginController;
use App\Http\Controllers\Admin\StudentProfileController;
use App\Http\Controllers\Admin\StudentSectionController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\SyllabusController;
use App\Http\Controllers\Admin\TeacherAssignmentController;
use App\Http\Controllers\Admin\UserApprovalController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\WhatsAppSettingsController;
use App\Http\Controllers\Admin\WhatsAppTestMessageController;
use App\Http\Controllers\Admin\WifaqController;
use App\Http\Controllers\Attendance\ClassReportController;
use App\Http\Controllers\Attendance\CorrectionController;
use App\Http\Controllers\Attendance\DashboardController as AttendanceDashboardController;
use App\Http\Controllers\Attendance\HistoryController as AttendanceHistoryController;
use App\Http\Controllers\Attendance\MyAttendanceController;
use App\Http\Controllers\Attendance\OfflineStatusController;
use App\Http\Controllers\Attendance\ParentReportController;
use App\Http\Controllers\Attendance\ReportController as AttendanceReportController;
use App\Http\Controllers\Attendance\SettingsController as AttendanceSettingsController;
use App\Http\Controllers\AttendanceQrController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\MadrasaApplicationController;
use App\Http\Controllers\Auth\PasswordSetupController;
use App\Http\Controllers\Auth\RegistrationSuccessController;
use App\Http\Controllers\ClassDiaryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscussionController;
use App\Http\Controllers\DocumentVerificationController;
use App\Http\Controllers\HomeworkController;
use App\Http\Controllers\HostelController;
use App\Http\Controllers\HostelGatePassController;
use App\Http\Controllers\HostelHealthVisitController;
use App\Http\Controllers\HostelPrayerAttendanceController;
use App\Http\Controllers\HostelRollCallController;
use App\Http\Controllers\HostelVisitController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LibraryLoanController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MadrasaClosedController;
use App\Http\Controllers\MyHostelController;
use App\Http\Controllers\MyLibraryController;
use App\Http\Controllers\MySalaryController;
use App\Http\Controllers\NotificationInboxController;
use App\Http\Controllers\OfflineAccessController;
use App\Http\Controllers\ParentMessageController;
use App\Http\Controllers\ParentPortalController;
use App\Http\Controllers\Platform\ActivityController;
use App\Http\Controllers\Platform\DemoRequestController as PlatformDemoRequestController;
use App\Http\Controllers\Platform\DomainController;
use App\Http\Controllers\Platform\MadrasaAdministratorController;
use App\Http\Controllers\Platform\MadrasaController as PlatformMadrasaController;
use App\Http\Controllers\Platform\MadrasaDatabaseController;
use App\Http\Controllers\Platform\MadrasaErasureController;
use App\Http\Controllers\Platform\OverviewController;
use App\Http\Controllers\Platform\PaymentGatewayController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\PlanInvoiceController;
use App\Http\Controllers\Platform\PlanPaymentController;
use App\Http\Controllers\Platform\PlatformAccountController;
use App\Http\Controllers\Platform\PlatformStaffController;
use App\Http\Controllers\Platform\ReportController as PlatformReportController;
use App\Http\Controllers\Platform\ServerController;
use App\Http\Controllers\Platform\SiteSettingsController;
use App\Http\Controllers\Platform\SubscriptionController;
use App\Http\Controllers\Public\AdmissionApplyController;
use App\Http\Controllers\Public\CrawlerController;
use App\Http\Controllers\Public\DemoRequestController as PublicDemoRequestController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\LegalController;
use App\Http\Controllers\Public\MadrasaSiteController;
use App\Http\Controllers\Public\ManifestController;
use App\Http\Controllers\RemarkController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\SharedAttendanceReportController;
use App\Http\Controllers\Student\AttendanceReportController as StudentAttendanceReportController;
use App\Http\Controllers\Student\DashboardController as StudentDashboardController;
use App\Http\Controllers\Student\DiscussionController as StudentDiscussionController;
use App\Http\Controllers\Student\PrivateStudentFileController;
use App\Http\Controllers\Student\ProfileController as StudentPortalProfileController;
use App\Http\Controllers\Student\StudentActionController;
use App\Http\Controllers\Student\StudentDocumentController;
use App\Http\Controllers\Syllabus\LessonPlanController;
use App\Http\Controllers\Syllabus\MiqdarController;
use App\Http\Controllers\Syllabus\SyllabusAssignmentController;
use App\Http\Controllers\Syllabus\SyllabusItemController;
use App\Http\Controllers\Syllabus\SyllabusLibraryController;
use App\Http\Controllers\Syllabus\SyllabusReportController;
use App\Http\Controllers\Syllabus\SyllabusSettingsController;
use App\Http\Controllers\Syllabus\TeachingEntryController;
use App\Http\Controllers\SyllabusCoverageController;
use App\Http\Controllers\Teacher\ActionController as TeacherActionController;
use App\Http\Controllers\Teacher\ClassController as TeacherClassController;
use App\Http\Controllers\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Teacher\HifzController as TeacherHifzController;
use App\Http\Controllers\Teacher\NoticeController as TeacherNoticeController;
use App\Http\Controllers\Teacher\PerformanceController as TeacherPerformanceController;
use App\Http\Controllers\Teacher\SubjectController as TeacherSubjectController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\OpenMadrasaSite;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\RequireTenantRole;
use Illuminate\Support\Facades\Route;

// "/" is the configured madrasa's website (also at /madrasa), or the software page
// when none is configured. The software page is always at /software.
Route::get('/', HomeController::class)->name('home');
Route::get('software', [HomeController::class, 'product'])->name('product');
Route::get('madrasa', WelcomeController::class)->name('madrasa.site');
Route::get('madrasa/search', [MadrasaSiteController::class, 'search'])->middleware('throttle:30,1')->name('madrasa.search');
Route::get('madrasa/page/{page}', [MadrasaSiteController::class, 'page'])->name('madrasa.page');
Route::get('madrasa/library/{entry}/file/{mode}', [MadrasaSiteController::class, 'file'])
    ->whereNumber('entry')->whereIn('mode', ['read', 'download'])->middleware('throttle:30,1')->name('madrasa.file');
Route::get('madrasa/apply', [AdmissionApplyController::class, 'create'])->name('madrasa.apply');
Route::post('madrasa/apply', [AdmissionApplyController::class, 'store'])->middleware('throttle:admission-apply')->name('madrasa.apply.store');
Route::get('madrasa/apply/status', [AdmissionApplyController::class, 'status'])->name('madrasa.apply.status');
Route::post('madrasa/apply/status', [AdmissionApplyController::class, 'find'])->middleware('throttle:admission-status')->name('madrasa.apply.find');
Route::delete('madrasa/apply/status', [AdmissionApplyController::class, 'forget'])->name('madrasa.apply.forget');
Route::post('madrasa/apply/status/reply', [AdmissionApplyController::class, 'reply'])->middleware('throttle:admission-apply')->name('madrasa.apply.reply');
Route::get('madrasa/{section}', [MadrasaSiteController::class, 'section'])->name('madrasa.section');
Route::get('madrasa/{section}/{entry}', [MadrasaSiteController::class, 'show'])->name('madrasa.show');
Route::post('demo-request', PublicDemoRequestController::class)
    ->middleware('throttle:demo-request')
    ->name('demo-requests.store');
Route::get('privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('terms', [LegalController::class, 'terms'])->name('legal.terms');
// Every other madrasa's website, once its owner has turned it on. Same pages as /madrasa.
Route::prefix('m/{site}')->where(['site' => '[a-z0-9-]+'])->middleware(OpenMadrasaSite::class)->name('madrasa-site.')->group(function (): void {
    Route::get('/', WelcomeController::class)->name('home');
    Route::get('search', [MadrasaSiteController::class, 'search'])->middleware('throttle:30,1')->name('search');
    Route::get('page/{page}', [MadrasaSiteController::class, 'page'])->name('page');
    Route::post('contact', ContactController::class)->middleware('throttle:10,1')->name('contact');
    Route::post('results/internal', [ResultController::class, 'internal'])->middleware(['throttle:10,1', 'throttle:result-roll'])->name('results.internal');
    Route::post('results/wifaq', [ResultController::class, 'wifaq'])->middleware(['throttle:10,1', 'throttle:result-roll'])->name('results.wifaq');
    Route::get('library/{entry}/file/{mode}', [MadrasaSiteController::class, 'file'])
        ->whereNumber('entry')->whereIn('mode', ['read', 'download'])->middleware('throttle:30,1')->name('file');
    Route::get('apply', [AdmissionApplyController::class, 'create'])->name('apply');
    Route::post('apply', [AdmissionApplyController::class, 'store'])->middleware('throttle:admission-apply')->name('apply.store');
    Route::get('apply/status', [AdmissionApplyController::class, 'status'])->name('apply.status');
    Route::post('apply/status', [AdmissionApplyController::class, 'find'])->middleware('throttle:admission-status')->name('apply.find');
    Route::delete('apply/status', [AdmissionApplyController::class, 'forget'])->name('apply.forget');
    Route::post('apply/status/reply', [AdmissionApplyController::class, 'reply'])->middleware('throttle:admission-apply')->name('apply.reply');
    Route::get('{section}', [MadrasaSiteController::class, 'section'])->name('section');
    Route::get('{section}/{entry}', [MadrasaSiteController::class, 'show'])->name('show');
});
Route::get('robots.txt', [CrawlerController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [CrawlerController::class, 'sitemap'])->name('sitemap');
Route::get('app.webmanifest', ManifestController::class)->name('madrasa.manifest');
Route::middleware('guest')->group(function (): void {
    Route::get('register/madrasa', [MadrasaApplicationController::class, 'create'])->name('madrasa-application.create');
    Route::post('register/madrasa', [MadrasaApplicationController::class, 'store'])
        ->middleware('throttle:madrasa-application')->name('madrasa-application.store');
    Route::get('password-setup/{user}', [PasswordSetupController::class, 'show'])
        ->middleware('throttle:30,1')->whereNumber('user')->name('password-setup.show');
    Route::post('password-setup/{user}', [PasswordSetupController::class, 'store'])
        ->middleware('throttle:10,1')->whereNumber('user')->name('password-setup.store');
});
Route::get('registration/success', RegistrationSuccessController::class)->name('registration.success');
Route::get('email/verify/{id}/{hash}', EmailVerificationController::class)
    ->middleware(['signed:relative', 'throttle:6,1'])
    ->name('verification.verify');

// Public form endpoints — no auth required
Route::post('contact', ContactController::class)->middleware('throttle:10,1')->name('contact.send');
Route::post('results/internal', [ResultController::class, 'internal'])->middleware(['throttle:10,1', 'throttle:result-roll'])->name('results.internal');
Route::post('results/wifaq', [ResultController::class, 'wifaq'])->middleware(['throttle:10,1', 'throttle:result-roll'])->name('results.wifaq');
Route::post('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');
Route::get('offline-shell', fn () => response()->view('offline-shell')->header('Cache-Control', 'no-store'))
    ->name('offline.shell');
Route::get('documents/verify-certificate/{token}', [DocumentVerificationController::class, 'certificate'])
    ->middleware('throttle:30,1')
    ->name('documents.verify-certificate');
// Keep existing printed QR codes working after moving to the clearer document URL.
Route::get('verify/certificate/{token}', [DocumentVerificationController::class, 'certificate'])
    ->middleware('throttle:30,1')
    ->name('documents.verify-certificate.legacy');
Route::get('verify/id-card/{token}', [DocumentVerificationController::class, 'idCard'])
    ->middleware('throttle:30,1')
    ->name('documents.verify-id-card');
// The attendance report a parent got in a message. Only the signed link opens it.
Route::get('attendance-report/{student}/{kind}/{from}', SharedAttendanceReportController::class)
    ->whereNumber('student')->whereIn('kind', ['week', 'month', 'year', 'custom'])->where('from', '\d{4}-\d{2}-\d{2}')
    // The same link also gives the file.
    ->middleware(['throttle:30,1', 'signed:relative,format'])
    ->name('attendance.shared-report');

Route::middleware(['auth', EnsureActiveAccount::class, 'verified', RequirePasswordChange::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant,staff,member,student,parent')->group(function (): void {
        Route::get('offline/setup', [OfflineAccessController::class, 'edit'])->name('offline.setup');
        Route::post('offline/enroll', [OfflineAccessController::class, 'enroll'])->middleware('throttle:5,1')->name('offline.enroll');
        Route::get('offline/devices/{deviceId}/copy', [OfflineAccessController::class, 'copy'])->middleware('throttle:30,1')->name('offline.devices.copy');
        Route::patch('offline/devices/{deviceId}', [OfflineAccessController::class, 'rename'])->middleware('throttle:20,1')->name('offline.devices.rename');
        Route::delete('offline/devices/{deviceId}', [OfflineAccessController::class, 'revoke'])->middleware('throttle:10,1')->name('offline.devices.revoke');
    });
    // The own notifications, for everybody who belongs to the madrasa.
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant,computer_operator,staff,member,student,parent')->prefix('notifications')->name('notifications.')->group(function (): void {
        Route::get('/', [NotificationInboxController::class, 'index'])->name('index');
        Route::get('recent', [NotificationInboxController::class, 'recent'])->name('recent');
        Route::post('read-all', [NotificationInboxController::class, 'readAll'])->name('read-all');
        Route::post('{id}/read', [NotificationInboxController::class, 'read'])->where('id', '[A-Za-z0-9-]{1,64}')->name('read');
        Route::delete('{id}', [NotificationInboxController::class, 'destroy'])->where('id', '[A-Za-z0-9-]{1,64}')->name('destroy');
    });
    Route::get('student-files/students/{student}/photo', [PrivateStudentFileController::class, 'photo'])
        ->name('student-files.students.photo');

    // ── Admin-only module routes ──────────────────────────────────────────
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin')->group(function () {
        Route::post('clear', ClearApplicationCachesController::class)
            ->middleware('throttle:5,1')
            ->name('maintenance.clear');
        Route::redirect('admin/student', '/admin/students')->name('admin.student.redirect');
        // Admin stats dashboard
        Route::get('admin/reports', ReportsController::class)->name('admin.reports.index');
        Route::get('admin/documents/{section}', [DocumentController::class, 'index'])->name('admin.documents.index');
        Route::post('admin/documents/certificates', [DocumentController::class, 'storeCertificate'])->name('admin.documents.certificates.store');
        Route::get('admin/documents/result-cards/{exam}/{student}/print', [DocumentController::class, 'printResultCard'])->name('admin.documents.result-cards.print');
        Route::get('admin/documents/certificates/{certificate}/print', [DocumentController::class, 'printCertificate'])->name('admin.documents.certificates.print');
        Route::get('admin/dashboard', DashboardStatsController::class)
            ->name('admin.dashboard');
        Route::post('admin/setup/dismiss', DismissSetupController::class)->name('admin.setup.dismiss');
        Route::get('admin/settings', SettingsController::class)->name('admin.settings.index');
        Route::get('admin/settings/madrasa', [BrandingController::class, 'edit'])
            ->name('admin.settings.edit');
        Route::get('admin/admission-settings', [AdmissionSettingsController::class, 'index'])
            ->name('admin.admission-settings.index');
        // One set of admission rules for the whole madrasa: a branch admin only reads it.
        Route::middleware(RequireTenantRole::class.':owner,admin')->group(function (): void {
            Route::post('admin/admission-settings/{catalog}', [AdmissionSettingsController::class, 'store'])
                ->name('admin.admission-settings.store');
            Route::patch('admin/admission-settings/{catalog}/{record}', [AdmissionSettingsController::class, 'update'])
                ->name('admin.admission-settings.update');
            Route::delete('admin/admission-settings/{catalog}/{record}', [AdmissionSettingsController::class, 'destroy'])
                ->name('admin.admission-settings.destroy');
            Route::put('admin/admission-settings/options/{section}', [AdmissionSetupController::class, 'options'])->name('admin.admission-settings.options');
            Route::put('admin/admission-settings/form', [AdmissionSetupController::class, 'form'])->name('admin.admission-settings.form');
            Route::post('admin/admission-tests', [AdmissionSetupController::class, 'storeTemplate'])->name('admin.admission-tests.store');
            Route::put('admin/admission-tests/{template}', [AdmissionSetupController::class, 'updateTemplate'])->name('admin.admission-tests.update');
            Route::delete('admin/admission-tests/{template}', [AdmissionSetupController::class, 'destroyTemplate'])->name('admin.admission-tests.destroy');
        });
        Route::patch('admin/settings/madrasa', [BrandingController::class, 'update'])
            ->name('admin.settings.update');
        Route::post('admin/settings/logo', [BrandingController::class, 'updateLogo'])
            ->name('admin.settings.logo.update');
        Route::delete('admin/settings/logo', [BrandingController::class, 'removeLogo'])
            ->name('admin.settings.logo.remove');
        Route::get('admin/settings/attendance-alerts', [AttendanceAlertSettingsController::class, 'edit'])
            ->name('admin.settings.attendance-alerts.edit');
        Route::patch('admin/settings/attendance-alerts', [AttendanceAlertSettingsController::class, 'update'])
            ->name('admin.settings.attendance-alerts.update');
        Route::get('admin/settings/whatsapp', [WhatsAppSettingsController::class, 'edit'])->name('admin.settings.whatsapp.edit');
        Route::put('admin/settings/whatsapp', [WhatsAppSettingsController::class, 'update'])->name('admin.settings.whatsapp.update');
        Route::post('admin/settings/whatsapp/check', [WhatsAppSettingsController::class, 'check'])->middleware('throttle:10,1')->name('admin.settings.whatsapp.check');
        Route::post('admin/settings/whatsapp/test-message', WhatsAppTestMessageController::class)->middleware('throttle:10,1')->name('admin.settings.whatsapp.test-message');
        Route::delete('admin/settings/whatsapp', [WhatsAppSettingsController::class, 'destroy'])->name('admin.settings.whatsapp.destroy');
        Route::post('admin/settings/attendance-alerts/{alert}/retry', [AttendanceAlertSettingsController::class, 'retry'])
            ->middleware('throttle:30,1')->name('admin.settings.attendance-alerts.retry');

        // Demo data management (owner-only enforced inside controller)
        Route::get('admin/settings/demo-data', [DemoDataController::class, 'index'])
            ->name('admin.settings.demo-data.index');
        Route::get('admin/settings/demo-data/status', [DemoDataController::class, 'status'])
            ->name('admin.settings.demo-data.status');
        Route::post('admin/settings/demo-data/generate', [DemoDataController::class, 'generate'])
            ->middleware('throttle:3,1')
            ->name('admin.settings.demo-data.generate');
        Route::delete('admin/settings/demo-data', [DemoDataController::class, 'destroy'])
            ->name('admin.settings.demo-data.destroy');
        Route::get('admin/attendance/id-cards', [AttendanceQrController::class, 'index'])->name('admin.attendance.id-cards');
        Route::post('admin/attendance/id-cards/{type}/{subjectId}/reissue', [AttendanceQrController::class, 'reissue'])
            ->middleware('throttle:10,1')->name('admin.attendance.id-cards.reissue');
        Route::post('admin/attendance/id-cards/{type}/{subjectId}/block', [AttendanceQrController::class, 'block'])
            ->middleware('throttle:30,1')->name('admin.attendance.id-cards.block');

        // Global search & real-time notifications
        Route::get('admin/search', GlobalSearchController::class)->name('admin.search');
        Route::get('admin/notifications', [NotificationController::class, 'index'])->name('admin.notifications.index');
        Route::post('admin/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('admin.notifications.read');
        Route::post('admin/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('admin.notifications.mark-all-read');
        Route::delete('admin/notifications/{id}', [NotificationController::class, 'destroy'])->name('admin.notifications.destroy');

        // Students
        Route::post('admin/students', [StudentController::class, 'store'])->name('admin.students.store');
        Route::get('admin/students/{student}/edit', [StudentController::class, 'edit'])->name('admin.students.edit');
        Route::get('admin/students/{student}/admission-form', [StudentProfileController::class, 'printAdmissionForm'])->name('admin.students.admission-form');
        Route::post('admin/students/{student}/account', [StudentController::class, 'account'])->name('admin.students.account');
        Route::get('admin/students/{student}/logins', [StudentLoginController::class, 'index'])->middleware('throttle:60,1')->name('admin.students.logins.index');
        Route::post('admin/students/{student}/logins', [StudentLoginController::class, 'store'])->middleware('throttle:30,1')->name('admin.students.logins.store');
        Route::delete('admin/students/{student}/logins/student', [StudentLoginController::class, 'destroyStudent'])->name('admin.students.logins.destroy-student');
        Route::delete('admin/students/{student}/logins/parents/{guardian}', [StudentLoginController::class, 'destroyParent'])->name('admin.students.logins.destroy-parent');
        Route::patch('admin/students/{student}', [StudentController::class, 'update'])->name('admin.students.update');
        Route::delete('admin/students/{student}', [StudentController::class, 'destroy'])->name('admin.students.destroy');
        Route::post('admin/students/{student}/restore', [StudentController::class, 'restore'])->name('admin.students.restore');
        Route::post('admin/students/{student}/documents', [StudentProfileController::class, 'storeDocument'])->name('admin.students.documents.store');
        Route::delete('admin/students/{student}/documents/{document}', [StudentProfileController::class, 'destroyDocument'])->name('admin.students.documents.destroy');
        Route::get('admin/students/{student}/documents/{document}/download', [StudentProfileController::class, 'downloadDocument'])->name('admin.students.documents.download');
        Route::post('admin/students/{student}/promote', [StudentEnrollmentController::class, 'promote'])->name('admin.students.promote');
        Route::post('admin/students/{student}/transfer', [StudentEnrollmentController::class, 'transfer'])->name('admin.students.transfer');
        Route::post('admin/students/{student}/re-admit', [StudentEnrollmentController::class, 'reAdmit'])->name('admin.students.re-admit');
        Route::post('admin/students/bulk-promote', [StudentEnrollmentController::class, 'bulkPromote'])->name('admin.students.bulk-promote');
        Route::get('admin/exams', [ExamController::class, 'index'])->name('admin.exams.index');
        Route::get('admin/exams/rules', [ExamController::class, 'editRules'])->name('admin.exams.rules.edit');
        Route::patch('admin/exams/rules', [ExamController::class, 'updateRules'])->name('admin.exams.rules.update');
        Route::post('admin/exams', [ExamController::class, 'store'])->name('admin.exams.store');
        Route::get('admin/exam-timetable', [ExamTimetableController::class, 'index'])->name('admin.exam-timetable.index');
        Route::post('admin/exam-timetable', [ExamTimetableController::class, 'store'])->name('admin.exam-timetable.store');
        Route::patch('admin/exam-timetable/{paper}', [ExamTimetableController::class, 'update'])->name('admin.exam-timetable.update');
        Route::delete('admin/exam-timetable/{paper}', [ExamTimetableController::class, 'destroy'])->name('admin.exam-timetable.destroy');
        Route::get('admin/exams/{exam}', [ExamController::class, 'show'])->name('admin.exams.show');
        Route::patch('admin/exams/{exam}', [ExamController::class, 'update'])->name('admin.exams.update');
        Route::delete('admin/exams/{exam}', [ExamController::class, 'destroy'])->name('admin.exams.destroy');
        Route::post('admin/exams/{exam}/cancel', [ExamController::class, 'cancel'])->name('admin.exams.cancel');
        Route::post('admin/exams/{exam}/reopen', [ExamController::class, 'reopen'])->name('admin.exams.reopen');
        Route::put('admin/exams/{exam}/date-sheet', [ExamController::class, 'updatePapers'])->name('admin.exams.date-sheet.update');
        Route::post('admin/exams/{exam}/announce', [ExamController::class, 'announce'])->name('admin.exams.announce');
        Route::get('admin/exams/{exam}/date-sheet/print', [ExamController::class, 'printDateSheet'])->name('admin.exams.date-sheet.print');
        Route::post('admin/exams/{exam}/marks', [ExamController::class, 'saveMarks'])->name('admin.exams.marks.store');
        Route::get('admin/exams/{exam}/export', [ExamController::class, 'export'])->name('admin.exams.export');
        Route::get('admin/exams/{exam}/result-cards/print', [ExamController::class, 'printCards'])->name('admin.exams.result-cards.print');
        Route::get('admin/exams/{exam}/result-sheet/print', [ExamController::class, 'printResultSheet'])->name('admin.exams.result-sheet.print');
        Route::get('admin/exams/{exam}/marks-sheet/print', [ExamController::class, 'printMarksSheet'])->name('admin.exams.marks-sheet.print');
        Route::post('admin/exams/{exam}/results', [ExamController::class, 'storeResult'])->name('admin.exams.results.store');
        Route::post('admin/exams/{exam}/papers/{subject}/reopen', [ExamMarksController::class, 'reopen'])->name('admin.exams.papers.reopen');
        Route::get('admin/rechecks', [ExamRecheckController::class, 'index'])->name('admin.rechecks.index');
        Route::patch('admin/rechecks/{recheck}', [ExamRecheckController::class, 'update'])->name('admin.rechecks.update');
        Route::post('admin/exams/{exam}/publish', [ExamController::class, 'publish'])->name('admin.exams.publish');
        Route::post('admin/exams/{exam}/unpublish', [ExamController::class, 'unpublish'])->name('admin.exams.unpublish');
        Route::get('admin/exams/{exam}/students/{student}/report-card', [ExamController::class, 'reportCard'])->name('admin.exams.report-card');

        // Wifaq ul Madaris: admission lists, roll numbers and results.
        Route::get('admin/wifaq', [WifaqController::class, 'index'])->name('admin.wifaq.index');
        Route::post('admin/wifaq', [WifaqController::class, 'store'])->name('admin.wifaq.store');
        Route::put('admin/wifaq/sheet', [WifaqController::class, 'save'])->name('admin.wifaq.save');
        Route::put('admin/wifaq/papers', [WifaqController::class, 'papers'])->name('admin.wifaq.papers');
        Route::post('admin/wifaq/publish', [WifaqController::class, 'publish'])->name('admin.wifaq.publish');
        Route::get('admin/wifaq/export', [WifaqController::class, 'export'])->name('admin.wifaq.export');
        Route::post('admin/wifaq/import', [WifaqController::class, 'import'])->name('admin.wifaq.import');
        Route::get('admin/wifaq/print', [WifaqController::class, 'print'])->name('admin.wifaq.print');
        Route::get('admin/wifaq/{entry}/card', [WifaqController::class, 'card'])->name('admin.wifaq.card');
        Route::delete('admin/wifaq/{entry}', [WifaqController::class, 'destroy'])->name('admin.wifaq.destroy');
        Route::patch('admin/students/{student}/hifz/enrollment', [HifzController::class, 'updateEnrollment'])->name('admin.students.hifz.enrollment');
        Route::post('admin/students/{student}/hifz/logs', [HifzController::class, 'storeLog'])->name('admin.students.hifz.logs.store');
        Route::patch('admin/hifz/settings', [HifzController::class, 'updateSettings'])->name('admin.hifz.settings.update');
        Route::get('admin/hifz', [HifzController::class, 'index'])->name('admin.hifz.index');
        Route::get('admin/hifz/export', [HifzController::class, 'export'])->name('admin.hifz.export');

        // Staff / teacher assignments
        Route::get('admin/staff', [StaffController::class, 'index'])->name('admin.staff.index');
        Route::post('admin/staff', [StaffController::class, 'store'])->name('admin.staff.store');
        Route::patch('admin/staff/{staff}', [StaffController::class, 'update'])->name('admin.staff.update');
        Route::delete('admin/staff/{staff}', [StaffController::class, 'destroy'])->name('admin.staff.destroy');

        // Academics. What a branch admin may only read is decided by the policies.
        Route::get('admin/academics', [AcademicReportController::class, 'dashboard'])->name('admin.academics.index');
        Route::get('admin/academics/reports', [AcademicReportController::class, 'index'])->name('admin.academics.reports');
        Route::get('admin/academics/reports/export', [AcademicReportController::class, 'export'])->name('admin.academics.reports.export');
        Route::get('admin/academics/reports/print', [AcademicReportController::class, 'print'])->name('admin.academics.reports.print');

        Route::get('admin/departments', [DepartmentController::class, 'index'])->name('admin.departments.index');
        Route::post('admin/departments', [DepartmentController::class, 'store'])->name('admin.departments.store');
        Route::patch('admin/departments/{department}', [DepartmentController::class, 'update'])->name('admin.departments.update');
        Route::delete('admin/departments/{department}', [DepartmentController::class, 'destroy'])->name('admin.departments.destroy');

        // Classes
        Route::get('admin/classes', [ClassController::class, 'index'])->name('admin.classes.index');
        Route::get('admin/classes/create', [ClassController::class, 'create'])->name('admin.classes.create');
        Route::post('admin/classes', [ClassController::class, 'store'])->name('admin.classes.store');
        Route::get('admin/classes/{class}', [ClassController::class, 'show'])->name('admin.classes.show');
        Route::get('admin/classes/{class}/edit', [ClassController::class, 'edit'])->name('admin.classes.edit');
        Route::patch('admin/classes/{class}', [ClassController::class, 'update'])->name('admin.classes.update');
        Route::delete('admin/classes/{class}', [ClassController::class, 'destroy'])->name('admin.classes.destroy');
        Route::post('admin/classes/{class}/archive', [ClassController::class, 'archive'])->name('admin.classes.archive');
        Route::post('admin/classes/{class}/restore', [ClassController::class, 'restore'])->name('admin.classes.restore');
        Route::get('admin/classes/{class}/subjects', [ClassController::class, 'subjects'])->name('admin.classes.subjects');

        Route::get('admin/sections', [StudentSectionController::class, 'index'])->name('admin.sections.index');
        Route::get('admin/sections/create', [StudentSectionController::class, 'create'])->name('admin.sections.create');
        Route::post('admin/sections', [StudentSectionController::class, 'store'])->name('admin.sections.store');
        Route::get('admin/sections/{section}', [StudentSectionController::class, 'show'])->name('admin.sections.show');
        Route::get('admin/sections/{section}/edit', [StudentSectionController::class, 'edit'])->name('admin.sections.edit');
        Route::patch('admin/sections/{section}', [StudentSectionController::class, 'update'])->name('admin.sections.update');
        Route::delete('admin/sections/{section}', [StudentSectionController::class, 'destroy'])->name('admin.sections.destroy');
        Route::post('admin/sections/{section}/archive', [StudentSectionController::class, 'archive'])->name('admin.sections.archive');
        Route::post('admin/sections/{section}/restore', [StudentSectionController::class, 'restore'])->name('admin.sections.restore');
        Route::post('admin/sections/{section}/move-students', [StudentSectionController::class, 'moveStudents'])->name('admin.sections.move-students');

        // Subjects
        Route::get('admin/subjects', [SubjectController::class, 'index'])->name('admin.subjects.index');
        Route::get('admin/subjects/create', [SubjectController::class, 'create'])->name('admin.subjects.create');
        Route::post('admin/subjects', [SubjectController::class, 'store'])->name('admin.subjects.store');
        Route::get('admin/subjects/{subject}', [SubjectController::class, 'show'])->name('admin.subjects.show');
        Route::get('admin/subjects/{subject}/edit', [SubjectController::class, 'edit'])->name('admin.subjects.edit');
        Route::patch('admin/subjects/{subject}', [SubjectController::class, 'update'])->name('admin.subjects.update');
        Route::delete('admin/subjects/{subject}', [SubjectController::class, 'destroy'])->name('admin.subjects.destroy');
        Route::post('admin/subjects/{subject}/archive', [SubjectController::class, 'archive'])->name('admin.subjects.archive');
        Route::post('admin/subjects/{subject}/restore', [SubjectController::class, 'restore'])->name('admin.subjects.restore');

        // Academic sessions
        Route::get('admin/academic-sessions', [AcademicSessionController::class, 'index'])->name('admin.academic-sessions.index');
        Route::get('admin/academic-sessions/options', [AcademicSessionController::class, 'options'])->name('admin.academic-sessions.options');
        Route::get('admin/academic-sessions/create', [AcademicSessionController::class, 'create'])->name('admin.academic-sessions.create');
        Route::post('admin/academic-sessions', [AcademicSessionController::class, 'store'])->name('admin.academic-sessions.store');
        Route::get('admin/academic-sessions/{session}', [AcademicSessionController::class, 'show'])->name('admin.academic-sessions.show');
        Route::get('admin/academic-sessions/{session}/edit', [AcademicSessionController::class, 'edit'])->name('admin.academic-sessions.edit');
        Route::patch('admin/academic-sessions/{session}', [AcademicSessionController::class, 'update'])->name('admin.academic-sessions.update');
        Route::delete('admin/academic-sessions/{session}', [AcademicSessionController::class, 'destroy'])->name('admin.academic-sessions.destroy');
        Route::post('admin/academic-sessions/{session}/current', [AcademicSessionController::class, 'current'])->name('admin.academic-sessions.current');
        Route::post('admin/academic-sessions/{session}/close', [AcademicSessionController::class, 'close'])->name('admin.academic-sessions.close');
        Route::post('admin/academic-sessions/{session}/reopen', [AcademicSessionController::class, 'reopen'])->name('admin.academic-sessions.reopen');
        Route::post('admin/academic-sessions/{session}/archive', [AcademicSessionController::class, 'archive'])->name('admin.academic-sessions.archive');
        Route::post('admin/academic-sessions/{session}/restore', [AcademicSessionController::class, 'restore'])->name('admin.academic-sessions.restore');
        Route::post('admin/academic-sessions/{session}/prepare', [AcademicSessionController::class, 'prepare'])->name('admin.academic-sessions.prepare');
        Route::get('admin/academic-sessions/{session}/classes', [AcademicSessionController::class, 'classes'])->name('admin.academic-sessions.classes');

        // Who has which place, and who goes where at the end of a session
        Route::get('admin/enrollments', [EnrollmentController::class, 'index'])->name('admin.enrollments.index');
        Route::post('admin/enrollments/{student}/place', [EnrollmentController::class, 'place'])->name('admin.enrollments.place');
        Route::post('admin/enrollments/{student}/section', [EnrollmentController::class, 'section'])->name('admin.enrollments.section');
        Route::post('admin/enrollments/{student}/withdraw', [EnrollmentController::class, 'withdraw'])->name('admin.enrollments.withdraw');
        Route::get('admin/promotions', [PromotionController::class, 'index'])->name('admin.promotions.index');
        Route::post('admin/promotions', [PromotionController::class, 'plan'])->name('admin.promotions.plan');
        Route::get('admin/promotions/review/{key}', [PromotionController::class, 'review'])->whereUuid('key')->name('admin.promotions.review');
        Route::post('admin/promotions/review/{key}', [PromotionController::class, 'confirm'])->whereUuid('key')->name('admin.promotions.confirm');
        Route::get('admin/promotions/{batch}', [PromotionController::class, 'show'])->whereUuid('batch')->name('admin.promotions.show');

        Route::get('admin/teacher-assignments', [TeacherAssignmentController::class, 'index'])->name('admin.teacher-assignments.index');
        Route::post('admin/teacher-assignments', [TeacherAssignmentController::class, 'store'])->name('admin.teacher-assignments.store');
        Route::post('admin/teacher-assignments/assign', [TeacherAssignmentController::class, 'assign'])->name('admin.teacher-assignments.assign');
        Route::delete('admin/teacher-assignments/{class}/{teacher}', [TeacherAssignmentController::class, 'withdraw'])->name('admin.teacher-assignments.withdraw');

        // Miqdar-e-Khawandagi: what is taught from which syllabus. The policies
        // decide which syllabi a branch admin may change.
        Route::prefix('admin/miqdar')->name('admin.miqdar.')->group(function (): void {
            Route::get('syllabi', [SyllabusLibraryController::class, 'index'])->name('syllabi.index');
            Route::get('syllabi/create', [SyllabusLibraryController::class, 'create'])->name('syllabi.create');
            Route::post('syllabi', [SyllabusLibraryController::class, 'store'])->name('syllabi.store');
            Route::get('syllabi/{syllabus}', [SyllabusLibraryController::class, 'show'])->whereNumber('syllabus')->name('syllabi.show');
            Route::get('syllabi/{syllabus}/edit', [SyllabusLibraryController::class, 'edit'])->name('syllabi.edit');
            Route::patch('syllabi/{syllabus}', [SyllabusLibraryController::class, 'update'])->name('syllabi.update');
            Route::delete('syllabi/{syllabus}', [SyllabusLibraryController::class, 'destroy'])->name('syllabi.destroy');
            Route::post('syllabi/{syllabus}/revise', [SyllabusLibraryController::class, 'revise'])->name('syllabi.revise');
            Route::post('syllabi/{syllabus}/archive', [SyllabusLibraryController::class, 'archive'])->name('syllabi.archive');
            Route::post('syllabi/{syllabus}/restore', [SyllabusLibraryController::class, 'restore'])->name('syllabi.restore');
            Route::post('syllabi/{syllabus}/classes', [SyllabusAssignmentController::class, 'store'])->name('assignments.store');

            Route::post('versions/{version}/publish', [SyllabusLibraryController::class, 'publish'])->name('versions.publish');
            Route::post('versions/{version}/spread', [SyllabusLibraryController::class, 'spread'])->name('versions.spread');
            Route::delete('versions/{version}', [SyllabusLibraryController::class, 'discard'])->name('versions.discard');
            Route::post('versions/{version}/items', [SyllabusItemController::class, 'store'])->name('items.store');
            Route::post('versions/{version}/items/many', [SyllabusItemController::class, 'storeMany'])->name('items.many');
            Route::patch('items/{item}', [SyllabusItemController::class, 'update'])->name('items.update');
            Route::post('items/{item}/move', [SyllabusItemController::class, 'move'])->name('items.move');
            Route::post('items/{item}/toggle', [SyllabusItemController::class, 'toggle'])->name('items.toggle');
            Route::delete('items/{item}', [SyllabusItemController::class, 'destroy'])->name('items.destroy');

            Route::patch('assignments/{assignment}', [SyllabusAssignmentController::class, 'update'])->name('assignments.update');
            Route::post('assignments/{assignment}/end', [SyllabusAssignmentController::class, 'end'])->name('assignments.end');
            Route::post('assignments/{assignment}/reopen', [SyllabusAssignmentController::class, 'reopen'])->name('assignments.reopen');

            Route::get('settings', [SyllabusSettingsController::class, 'edit'])->name('settings.edit');
            Route::patch('settings', [SyllabusSettingsController::class, 'update'])->name('settings.update');
            Route::post('holidays', [SyllabusSettingsController::class, 'storeHoliday'])->name('holidays.store');
            Route::delete('holidays/{holiday}', [SyllabusSettingsController::class, 'destroyHoliday'])->name('holidays.destroy');
            Route::post('programs', [SyllabusSettingsController::class, 'storeProgram'])->name('programs.store');
            Route::post('programs/{program}/toggle', [SyllabusSettingsController::class, 'toggleProgram'])->name('programs.toggle');
        });

        Route::get('admin/syllabus', [SyllabusController::class, 'index'])->name('admin.syllabus.index');
        Route::patch('admin/syllabus/terms/{year}/{term}/lock', [SyllabusController::class, 'lockTerm'])->name('admin.syllabus.terms.lock');
        Route::patch('admin/syllabus/terms/{year}/{term}/unlock', [SyllabusController::class, 'unlockTerm'])->name('admin.syllabus.terms.unlock');
        Route::post('admin/syllabus/targets', [SyllabusController::class, 'store'])->name('admin.syllabus.targets.store');
        Route::patch('admin/syllabus/targets/{target}', [SyllabusController::class, 'update'])->name('admin.syllabus.targets.update');
        Route::delete('admin/syllabus/targets/{target}', [SyllabusController::class, 'destroy'])->name('admin.syllabus.targets.destroy');
        Route::patch('admin/syllabus/targets/{target}/lock', [SyllabusController::class, 'lock'])->name('admin.syllabus.targets.lock');
        Route::patch('admin/syllabus/targets/{target}/unlock', [SyllabusController::class, 'unlock'])->name('admin.syllabus.targets.unlock');
        Route::post('admin/syllabus/targets/{target}/remind', [SyllabusCoverageController::class, 'reminder'])->name('admin.syllabus.targets.remind');
        Route::post('admin/syllabus/copy', [SyllabusController::class, 'copy'])->name('admin.syllabus.copy');
        Route::get('admin/syllabus/export', [SyllabusController::class, 'export'])->name('admin.syllabus.export');

        // Attendance
        Route::get('admin/attendance', [AttendanceController::class, 'index'])->name('admin.attendance.index');
        Route::post('admin/attendance', [AttendanceController::class, 'store'])->name('admin.attendance.store');
        Route::post('admin/attendance/remind', [AttendanceController::class, 'remind'])->middleware('throttle:20,1')->name('admin.attendance.remind');
        Route::get('admin/attendance/export', [AttendanceController::class, 'exportReport'])->name('admin.attendance.export');
        Route::get('admin/attendance/sections', [AttendanceController::class, 'sections'])->name('admin.attendance.sections');
        Route::get('admin/attendance/students/{student}/history', [AttendanceController::class, 'studentHistory'])->name('admin.attendance.student.history');
        Route::delete('admin/attendance/{attendance}', [AttendanceController::class, 'destroy'])
            ->name('admin.attendance.destroy');
        Route::post('admin/attendance/staff', [StaffAttendanceController::class, 'store'])
            ->name('admin.attendance.staff.store');
        Route::delete('admin/attendance/staff/{staffAttendance}', [StaffAttendanceController::class, 'destroy'])
            ->name('admin.attendance.staff.destroy');
        Route::get('admin/attendance/settings', [AttendanceSettingsController::class, 'edit'])->name('admin.attendance.settings');
        Route::put('admin/attendance/settings', [AttendanceSettingsController::class, 'update'])->name('admin.attendance.settings.update');
        Route::patch('admin/attendance/corrections/{correction}', [CorrectionController::class, 'update'])->name('admin.attendance.corrections.update');

        // Branches and who works in them: owners and admins only.
        Route::middleware(RequireTenantRole::class.':owner,admin')->prefix('admin/branches')->name('admin.branches.')->group(function (): void {
            Route::get('/', [BranchController::class, 'index'])->name('index');
            Route::post('/', [BranchController::class, 'store'])->name('store');
            Route::patch('classes/{class}', [BranchController::class, 'moveClass'])->name('classes.update');
            Route::patch('people/{user}', [BranchController::class, 'assignPerson'])->name('people.update');
            Route::patch('{branch}', [BranchController::class, 'update'])->name('update');
            Route::delete('{branch}', [BranchController::class, 'destroy'])->name('destroy');
        });

        // The madrasa's plan with the software office: owners and admins only.
        Route::middleware(RequireTenantRole::class.':owner,admin')->prefix('admin/plan')->name('admin.plan.')->group(function (): void {
            Route::get('/', [MadrasaPlanController::class, 'index'])->name('index');
            Route::post('payments', [MadrasaPlanController::class, 'pay'])->middleware('throttle:10,1')->name('pay');
            Route::get('payments/{payment}/proof', [MadrasaPlanController::class, 'proof'])->whereNumber('payment')->name('proof');
            Route::get('invoices/{invoice}/print', [MadrasaPlanController::class, 'invoice'])->whereNumber('invoice')->name('invoice');
            Route::post('invoices/{invoice}/online', [PlanCheckoutController::class, 'store'])->whereNumber('invoice')->middleware('throttle:10,1')->name('online.store');
            Route::get('online/{reference}', [PlanCheckoutController::class, 'open'])->name('online.open');
            Route::post('online/{reference}/check', [PlanCheckoutController::class, 'check'])->middleware('throttle:20,1')->name('online.check');
        });

        // Weekly timetable
        Route::prefix('admin/timetable')->name('admin.timetable.')->group(function (): void {
            Route::get('/', [TimetableController::class, 'index'])->name('index');
            Route::post('/', [TimetableController::class, 'store'])->name('store');
            Route::patch('{slot}', [TimetableController::class, 'update'])->name('update');
            Route::delete('{slot}', [TimetableController::class, 'destroy'])->name('destroy');
        });

        // Public website content: owners and admins only, not branch admins.
        Route::middleware(RequireTenantRole::class.':owner,admin')->prefix('admin/homepage')->name('admin.homepage.')->group(function (): void {
            Route::get('/', [HomepageController::class, 'index'])->name('index');
            Route::put('settings', [HomepageController::class, 'updateSettings'])->name('settings');
            Route::put('website', [HomepageController::class, 'publish'])->name('website');
            Route::post('settings/images/{slot}', [HomepageController::class, 'updateImage'])->name('image');
            Route::post('starter', [HomepageController::class, 'starter'])->name('starter');
            Route::post('entries/{type}', [HomepageController::class, 'store'])->name('entries.store');
            Route::post('entries/{type}/{id}', [HomepageController::class, 'update'])->whereNumber('id')->name('entries.update');
            Route::patch('entries/{type}/{id}/publish', [HomepageController::class, 'publishEntry'])->whereNumber('id')->name('entries.publish');
            Route::patch('entries/{type}/{id}/move', [HomepageController::class, 'move'])->whereNumber('id')->name('entries.move');
            Route::delete('entries/{type}/{id}', [HomepageController::class, 'destroy'])->whereNumber('id')->name('entries.destroy');
        });

        // Admission applications, from the website and from the office
        Route::get('admin/admissions', [AdmissionReportController::class, 'dashboard'])->name('admin.admissions.dashboard');
        Route::get('admin/admissions/reports', [AdmissionReportController::class, 'index'])->name('admin.admissions.reports');
        Route::get('admin/admissions/reports/export', [AdmissionReportController::class, 'export'])->name('admin.admissions.export');
        Route::prefix('admin/admission-applications')->name('admin.admission-applications.')->group(function (): void {
            Route::get('/', [AdmissionApplicationController::class, 'index'])->name('index');
            Route::put('online', [AdmissionApplicationController::class, 'toggle'])->middleware(RequireTenantRole::class.':owner,admin')->name('online');
            Route::get('create', [AdmissionApplicationController::class, 'create'])->name('create');
            Route::post('/', [AdmissionApplicationController::class, 'store'])->name('store');
            Route::prefix('{application}')->whereNumber(['application', 'document', 'message', 'meeting'])->group(function (): void {
                Route::get('/', [AdmissionApplicationController::class, 'show'])->name('show');
                Route::get('edit', [AdmissionApplicationController::class, 'edit'])->name('edit');
                Route::patch('/', [AdmissionApplicationController::class, 'update'])->name('update');
                Route::patch('status', [AdmissionApplicationController::class, 'status'])->name('status');
                Route::post('accept', [AdmissionApplicationController::class, 'accept'])->name('accept');
                Route::post('confirm', [AdmissionApplicationController::class, 'confirm'])->name('confirm');
                Route::post('challan', AdmissionFeeController::class)->name('challan');
                Route::post('messages/{message}', [AdmissionApplicationController::class, 'resend'])->name('messages.resend');
                Route::get('print', [AdmissionApplicationController::class, 'print'])->name('print');
                Route::get('documents/{document}', [AdmissionDocumentController::class, 'show'])->name('document');
                Route::post('documents', [AdmissionDocumentController::class, 'store'])->name('documents.store');
                Route::patch('documents/{document}', [AdmissionDocumentController::class, 'update'])->name('documents.update');
                Route::whereIn('type', ['assessments', 'interviews'])->group(function (): void {
                    Route::post('{type}', [AdmissionMeetingController::class, 'store'])->name('meetings.store');
                    Route::put('{type}/{meeting}', [AdmissionMeetingController::class, 'update'])->name('meetings.update');
                    Route::delete('{type}/{meeting}', [AdmissionMeetingController::class, 'cancel'])->name('meetings.cancel');
                });
            });
        });

        // Notices
        Route::get('admin/notices', [NoticeController::class, 'index'])->name('admin.notices.index');
        Route::get('admin/contact-inquiries', [ContactInquiryController::class, 'index'])->name('admin.contact-inquiries.index');
        Route::patch('admin/contact-inquiries/{inquiry}', [ContactInquiryController::class, 'update'])->name('admin.contact-inquiries.update');
        Route::post('admin/notices', [NoticeController::class, 'store'])->name('admin.notices.store');
        Route::patch('admin/notices/{notice}', [NoticeController::class, 'update'])->name('admin.notices.update');
        Route::delete('admin/notices/{notice}', [NoticeController::class, 'destroy'])->name('admin.notices.destroy');
    });

    // Darul Iqama. Who may open which hostel is decided in the controllers:
    // a warden can be any staff member.
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant,staff,member,computer_operator')->group(function (): void {
        Route::get('hostel', [HostelController::class, 'index'])->name('hostel.index');
        Route::post('hostel', [HostelController::class, 'store'])->name('hostel.store');
        Route::put('hostel/rooms/{room}', [HostelController::class, 'updateRoom'])->whereNumber('room')->name('hostel.rooms.update');
        Route::delete('hostel/rooms/{room}', [HostelController::class, 'destroyRoom'])->whereNumber('room')->name('hostel.rooms.destroy');
        Route::post('hostel/residents/{residency}/move', [HostelController::class, 'move'])->whereNumber('residency')->name('hostel.residents.move');
        Route::post('hostel/residents/{residency}/leave', [HostelController::class, 'leave'])->whereNumber('residency')->name('hostel.residents.leave');
        Route::get('hostel/{hostel}', [HostelController::class, 'show'])->whereNumber('hostel')->name('hostel.show');
        Route::put('hostel/{hostel}', [HostelController::class, 'update'])->whereNumber('hostel')->name('hostel.update');
        Route::delete('hostel/{hostel}', [HostelController::class, 'destroy'])->whereNumber('hostel')->name('hostel.destroy');
        Route::post('hostel/{hostel}/rooms', [HostelController::class, 'storeRoom'])->whereNumber('hostel')->name('hostel.rooms.store');
        Route::post('hostel/{hostel}/residents', [HostelController::class, 'place'])->whereNumber('hostel')->name('hostel.residents.store');
        Route::get('hostel/{hostel}/roll-call', [HostelRollCallController::class, 'show'])->whereNumber('hostel')->name('hostel.roll-call.show');
        Route::post('hostel/{hostel}/roll-call', [HostelRollCallController::class, 'store'])->whereNumber('hostel')->name('hostel.roll-call.store');
        Route::get('hostel/{hostel}/gate-passes', [HostelGatePassController::class, 'show'])->whereNumber('hostel')->name('hostel.gate-passes.show');
        Route::post('hostel/{hostel}/gate-passes', [HostelGatePassController::class, 'store'])->whereNumber('hostel')->name('hostel.gate-passes.store');
        Route::post('hostel/{hostel}/gate-passes/{pass}/return', [HostelGatePassController::class, 'returned'])->whereNumber(['hostel', 'pass'])->name('hostel.gate-passes.return');
        Route::get('hostel/{hostel}/visits', [HostelVisitController::class, 'show'])->whereNumber('hostel')->name('hostel.visits.show');
        Route::post('hostel/{hostel}/visits', [HostelVisitController::class, 'store'])->whereNumber('hostel')->name('hostel.visits.store');
        Route::post('hostel/{hostel}/visits/{visit}/depart', [HostelVisitController::class, 'departed'])->whereNumber(['hostel', 'visit'])->name('hostel.visits.depart');
        Route::get('hostel/{hostel}/prayer-attendance', [HostelPrayerAttendanceController::class, 'show'])->whereNumber('hostel')->name('hostel.prayer-attendance.show');
        Route::post('hostel/{hostel}/prayer-attendance', [HostelPrayerAttendanceController::class, 'store'])->whereNumber('hostel')->name('hostel.prayer-attendance.store');
        Route::get('hostel/{hostel}/health-visits', [HostelHealthVisitController::class, 'show'])->whereNumber('hostel')->name('hostel.health-visits.show');
        Route::post('hostel/{hostel}/health-visits', [HostelHealthVisitController::class, 'store'])->whereNumber('hostel')->name('hostel.health-visits.store');
        Route::post('hostel/{hostel}/health-visits/{visit}/complete', [HostelHealthVisitController::class, 'complete'])->whereNumber(['hostel', 'visit'])->name('hostel.health-visits.complete');
    });

    // Kutub Khana: owners, admins, branch admins and named librarians. The
    // controllers decide.
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant,staff,member,computer_operator')->group(function (): void {
        Route::get('library', [LibraryController::class, 'index'])->name('library.index');
        Route::post('library/books', [LibraryController::class, 'store'])->name('library.books.store');
        Route::get('library/books/{book}', [LibraryController::class, 'show'])->whereNumber('book')->name('library.books.show');
        Route::put('library/books/{book}', [LibraryController::class, 'update'])->whereNumber('book')->name('library.books.update');
        Route::delete('library/books/{book}', [LibraryController::class, 'destroy'])->whereNumber('book')->name('library.books.destroy');
        Route::post('library/books/{book}/copies', [LibraryController::class, 'storeCopies'])->whereNumber('book')->name('library.copies.store');
        Route::put('library/copies/{copy}', [LibraryController::class, 'updateCopy'])->whereNumber('copy')->name('library.copies.update');
        Route::delete('library/copies/{copy}', [LibraryController::class, 'destroyCopy'])->whereNumber('copy')->name('library.copies.destroy');
        Route::get('library/loans', [LibraryLoanController::class, 'index'])->name('library.loans.index');
        Route::post('library/loans', [LibraryLoanController::class, 'store'])->name('library.loans.store');
        Route::post('library/loans/{loan}/return', [LibraryLoanController::class, 'giveBack'])->whereNumber('loan')->name('library.loans.return');
        Route::post('library/loans/{loan}/lost', [LibraryLoanController::class, 'lost'])->whereNumber('loan')->name('library.loans.lost');
        Route::post('library/librarians', [LibraryController::class, 'storeLibrarian'])->name('library.librarians.store');
        Route::delete('library/librarians/{librarian}', [LibraryController::class, 'destroyLibrarian'])->whereNumber('librarian')->name('library.librarians.destroy');
    });

    // A person's own room and books.
    Route::get('my/hostel', [MyHostelController::class, 'index'])
        ->middleware(RequireTenantRole::class.':student,parent')->name('my.hostel');
    Route::get('my/library', [MyLibraryController::class, 'index'])
        ->middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant,staff,member,computer_operator,student')->name('my.library');

    // The paper sent with a leave request. The controller asks whose it is.
    Route::get('leave-requests/{leave}/document', [LeaveRequestController::class, 'document'])
        ->middleware(RequireTenantRole::class.':owner,admin,branch_admin,staff,member,student,parent')->name('leave.document');

    // Whoever is paid here reads their own slips.
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant,staff,member,computer_operator')->group(function (): void {
        Route::get('my/salary', [MySalaryController::class, 'index'])->name('my.salary.index');
        Route::get('my/salary/{slip}/print', [MySalaryController::class, 'print'])->whereNumber('slip')->name('my.salary.print');
    });

    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,staff,member')->group(function (): void {
        Route::get('attendance/scan', [AttendanceQrController::class, 'scanPage'])->name('attendance.qr.scan-page');
        // One scan a second, so a queue of students is not blocked.
        Route::post('attendance/qr/scan', [AttendanceQrController::class, 'scan'])->middleware('throttle:60,1')->name('attendance.qr.scan');
        Route::post('attendance/qr/manual', [AttendanceQrController::class, 'manual'])->middleware('throttle:60,1')->name('attendance.qr.manual');
        Route::get('staff/id-card', [AttendanceQrController::class, 'staffCard'])->name('staff.id-card');
        Route::get('admin/users', [UserManagementController::class, 'index'])->name('admin.users.index');
        Route::post('admin/users', [UserManagementController::class, 'store'])->name('admin.users.store');
        Route::patch('admin/users/{user}', [UserManagementController::class, 'update'])->name('admin.users.update');
        Route::patch('admin/users/{user}/access', [UserManagementController::class, 'access'])->name('admin.users.access');
        Route::delete('admin/users/{user}', [UserManagementController::class, 'destroy'])->name('admin.users.destroy');
        Route::delete('admin/invitations/{invitation}', [UserManagementController::class, 'cancelInvitation'])->name('admin.invitations.destroy');

        Route::get('admin/user-approvals', [UserApprovalController::class, 'index'])->name('admin.user-approvals.index');
        Route::get('admin/user-approvals/{user}', [UserApprovalController::class, 'show'])->name('admin.user-approvals.show');
        Route::patch('admin/user-approvals/{user}', [UserApprovalController::class, 'update'])->name('admin.user-approvals.update');
    });

    // Student reads are shared with accountants; their write routes remain in
    // the owner/admin/branch-admin group above.
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant')->group(function (): void {
        Route::get('admin/students', [StudentController::class, 'index'])->name('admin.students.index');
        Route::get('admin/admission', [StudentController::class, 'index'])->name('admin.admission.create');
        Route::get('admin/students/{student}', [StudentProfileController::class, 'show'])->name('admin.students.show');
    });

    // Accountants can manage fees, but cannot access unrelated admin modules.
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,accountant')->group(function (): void {
        Route::get('admin/fees', [FeeController::class, 'index'])->name('admin.fees.index');
        Route::post('admin/fees', [FeeController::class, 'store'])->name('admin.fees.store');
        Route::get('admin/fees/export', [FeeController::class, 'exportReport'])->name('admin.fees.export');
        Route::get('admin/fees/setup', [FeeSetupController::class, 'index'])->name('admin.fees.setup');
        Route::get('admin/fees/defaulters', [DefaulterController::class, 'index'])->name('admin.fees.defaulters.index');
        Route::get('admin/fees/defaulters/export', [DefaulterController::class, 'export'])->name('admin.fees.defaulters.export');
        Route::get('admin/fees/defaulters/print', [DefaulterController::class, 'print'])->name('admin.fees.defaulters.print');
        Route::post('admin/fees/structures', [FeeSetupController::class, 'store'])->name('admin.fees.structures.store');
        Route::put('admin/fees/structures/{structure}', [FeeSetupController::class, 'update'])->name('admin.fees.structures.update');
        Route::delete('admin/fees/structures/{structure}', [FeeSetupController::class, 'destroy'])->name('admin.fees.structures.destroy');
        Route::post('admin/fees/concessions', [FeeSetupController::class, 'storeConcession'])->name('admin.fees.concessions.store');
        Route::put('admin/fees/concessions/{concession}', [FeeSetupController::class, 'updateConcession'])->name('admin.fees.concessions.update');
        Route::post('admin/fees/concessions/{concession}/end', [FeeSetupController::class, 'endConcession'])->name('admin.fees.concessions.end');
        Route::put('admin/fees/settings', [FeeSetupController::class, 'settings'])->name('admin.fees.settings.update');
        // Throttled because each asks for the password.
        Route::post('admin/fees/payment-accounts', [PaymentAccountController::class, 'store'])->middleware('throttle:10,1,payment-account')->name('admin.fees.payment-accounts.store');
        Route::delete('admin/fees/payment-accounts/{account}', [PaymentAccountController::class, 'destroy'])->middleware('throttle:10,1,payment-account')->name('admin.fees.payment-accounts.destroy');
        Route::post('admin/fees/challans', [ChallanController::class, 'store'])->name('admin.fees.challans.store');
        Route::get('admin/cash-book', [CashBookController::class, 'index'])->name('admin.cash-book.index');
        Route::get('admin/cash-book/export', [CashBookController::class, 'export'])->name('admin.cash-book.export');
        Route::get('admin/cash-book/print', [CashBookController::class, 'print'])->name('admin.cash-book.print');
        Route::post('admin/cash-book/transfers', [CashBookController::class, 'store'])->name('admin.cash-book.transfers.store');
        Route::post('admin/cash-book/transfers/{transfer}/cancel', [CashBookController::class, 'cancel'])->name('admin.cash-book.transfers.cancel');
        Route::get('admin/donations', [DonationController::class, 'index'])->name('admin.donations.index');
        Route::post('admin/donations', [DonationController::class, 'store'])->name('admin.donations.store');
        Route::get('admin/donations/export', [DonationController::class, 'export'])->name('admin.donations.export');
        Route::put('admin/donations/opening', [DonationController::class, 'opening'])->name('admin.donations.opening.update');
        Route::put('admin/donations/{donation}', [DonationController::class, 'update'])->whereNumber('donation')->name('admin.donations.update');
        Route::post('admin/donations/{donation}/cancel', [DonationController::class, 'cancel'])->name('admin.donations.cancel');
        Route::get('admin/donations/{donation}/receipt', [DonationController::class, 'receipt'])->name('admin.donations.receipt');
        Route::get('admin/salaries', [SalaryController::class, 'index'])->name('admin.salaries.index');
        Route::get('admin/salaries/export', [SalaryController::class, 'export'])->name('admin.salaries.export');
        Route::get('admin/salaries/print', [SalaryController::class, 'print'])->name('admin.salaries.print');
        Route::post('admin/salaries/people', [SalaryController::class, 'storePerson'])->name('admin.salaries.people.store');
        Route::put('admin/salaries/people/{person}', [SalaryController::class, 'updatePerson'])->name('admin.salaries.people.update');
        Route::delete('admin/salaries/people/{person}', [SalaryController::class, 'destroyPerson'])->name('admin.salaries.people.destroy');
        Route::post('admin/salaries/slips', [SalaryController::class, 'store'])->name('admin.salaries.slips.store');
        Route::post('admin/salaries/pay', [SalaryController::class, 'payAll'])->name('admin.salaries.pay');
        Route::put('admin/salaries/slips/{slip}', [SalaryController::class, 'update'])->name('admin.salaries.slips.update');
        Route::post('admin/salaries/slips/{slip}/pay', [SalaryController::class, 'pay'])->name('admin.salaries.slips.pay');
        Route::post('admin/salaries/slips/{slip}/cancel', [SalaryController::class, 'cancel'])->name('admin.salaries.slips.cancel');
        Route::get('admin/salaries/slips/{slip}/print', [SalaryController::class, 'printSlip'])->name('admin.salaries.slips.print');
        Route::get('admin/expenses', [ExpenseController::class, 'index'])->name('admin.expenses.index');
        Route::post('admin/expenses', [ExpenseController::class, 'store'])->name('admin.expenses.store');
        Route::get('admin/expenses/export', [ExpenseController::class, 'export'])->name('admin.expenses.export');
        Route::get('admin/expenses/print', [ExpenseController::class, 'print'])->name('admin.expenses.print');
        Route::post('admin/expenses/{expense}', [ExpenseController::class, 'update'])->name('admin.expenses.update');
        Route::post('admin/expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->name('admin.expenses.cancel');
        Route::get('admin/expenses/{expense}/bill', [ExpenseController::class, 'bill'])->name('admin.expenses.bill');
        Route::get('admin/fees/challans/print', [ChallanController::class, 'print'])->name('admin.fees.challans.print');
        Route::get('admin/fees/invoices/{invoice}', [FeeController::class, 'show'])->name('admin.fees.show');
        Route::patch('admin/fees/invoices/{invoice}', [FeeController::class, 'update'])->name('admin.fees.update');
        Route::post('admin/fees/invoices/{invoice}/cancel', [FeeController::class, 'cancel'])->name('admin.fees.cancel');
        Route::post('admin/fees/invoices/{invoice}/payments', [FeePaymentController::class, 'store'])->name('admin.fees.payments.store');
        Route::post('admin/fees/invoices/{invoice}/discount', [FeePaymentController::class, 'discount'])->name('admin.fees.discounts.store');
        Route::post('admin/fees/discounts/{discount}/cancel', [FeePaymentController::class, 'cancelDiscount'])->name('admin.fees.discounts.cancel');
        Route::post('admin/fees/payments/{payment}/reverse', [FeePaymentController::class, 'reverse'])->name('admin.fees.payments.reverse');
        Route::post('admin/fees/students/{student}/payments', [FeePaymentController::class, 'storeForStudent'])->whereNumber('student')->name('admin.fees.students.payments.store');
        Route::get('admin/documents/fee-vouchers/{invoice}/print', [DocumentController::class, 'printVoucher'])->name('admin.documents.fee-vouchers.print');
        Route::get('admin/documents/fee-receipts/{payment}/print', [DocumentController::class, 'printReceipt'])->name('admin.documents.fee-receipts.print');
    });

    // The day to day work of a class. Admins and teachers share the pages; each
    // person reaches only the classes they may work in (App\Support\ClassAccess).
    foreach (['admin' => 'owner,admin,branch_admin', 'teacher' => 'staff,member'] as $area => $roles) {
        Route::middleware(RequireTenantRole::class.':'.$roles)->prefix($area)->name($area.'.')->group(function (): void {
            Route::get('homework', [HomeworkController::class, 'index'])->name('homework.index');
            Route::post('homework', [HomeworkController::class, 'store'])->name('homework.store');
            Route::get('homework/{homework}', [HomeworkController::class, 'show'])->name('homework.show');
            Route::patch('homework/{homework}', [HomeworkController::class, 'update'])->name('homework.update');
            Route::delete('homework/{homework}', [HomeworkController::class, 'destroy'])->name('homework.destroy');
            Route::put('homework/{homework}/students', [HomeworkController::class, 'check'])->name('homework.check');
            Route::get('homework/{homework}/attachment', [PrivateStudentFileController::class, 'staffHomeworkAttachment'])->name('homework.attachment');
            Route::get('homework-submissions/{submission}/download', [PrivateStudentFileController::class, 'teacherSubmission'])->name('homework-submissions.download');

            Route::get('leave-requests', [LeaveRequestController::class, 'index'])->name('leave.index');
            Route::patch('leave-requests/{leave}', [LeaveRequestController::class, 'update'])->name('leave.update');

            Route::get('messages', [ParentMessageController::class, 'index'])->name('messages.index');
            Route::post('messages', [ParentMessageController::class, 'store'])->name('messages.store');
            Route::get('messages/{message}', [ParentMessageController::class, 'show'])->name('messages.show');
            Route::post('messages/{message}/reply', [ParentMessageController::class, 'reply'])->whereNumber('message')->name('messages.reply');

            Route::get('remarks', [RemarkController::class, 'index'])->name('remarks.index');
            Route::post('remarks', [RemarkController::class, 'store'])->name('remarks.store');
            Route::patch('remarks/{remark}', [RemarkController::class, 'update'])->name('remarks.update');
            Route::delete('remarks/{remark}', [RemarkController::class, 'destroy'])->name('remarks.destroy');

            Route::get('class-diary', [ClassDiaryController::class, 'index'])->name('class-diary.index');
            Route::post('class-diary', [ClassDiaryController::class, 'store'])->name('class-diary.store');
            Route::patch('class-diary/{entry}', [ClassDiaryController::class, 'update'])->name('class-diary.update');
            Route::delete('class-diary/{entry}', [ClassDiaryController::class, 'destroy'])->name('class-diary.destroy');

            Route::get('discussions', [DiscussionController::class, 'index'])->name('discussions.index');
            Route::post('discussions', [DiscussionController::class, 'store'])->name('discussions.store');
            Route::get('discussions/{thread}', [DiscussionController::class, 'show'])->name('discussions.show');
            Route::post('discussions/{thread}/reply', [DiscussionController::class, 'reply'])->name('discussions.reply');
            Route::delete('discussions/{thread}', [DiscussionController::class, 'destroy'])->name('discussions.destroy');
            Route::delete('discussions/{thread}/messages/{message}', [DiscussionController::class, 'destroyMessage'])->name('discussions.messages.destroy');
        });
    }

    // Miqdar-e-Khawandagi: the office, teachers and (if the madrasa allows it)
    // computer operators read the same pages. App\Services\Syllabus\Tracks
    // decides which classes each of them reaches.
    foreach (['admin' => 'owner,admin,branch_admin', 'teacher' => 'staff,member', 'operator' => 'computer_operator'] as $area => $roles) {
        Route::middleware(RequireTenantRole::class.':'.$roles)->prefix($area.'/miqdar')->name($area.'.miqdar.')->group(function () use ($area): void {
            Route::get('dashboard', [MiqdarController::class, 'dashboard'])->name('dashboard');
            Route::get('classes', [MiqdarController::class, 'classes'])->name('classes');
            Route::get('subjects', [MiqdarController::class, 'subjects'])->name('subjects');
            Route::get('progress/{assignment}/{section?}', [MiqdarController::class, 'progress'])->whereNumber(['assignment', 'section'])->name('progress');
            Route::get('analytics', [MiqdarController::class, 'analytics'])->name('analytics');
            Route::get('planner', [LessonPlanController::class, 'index'])->name('planner');
            Route::get('history', [TeachingEntryController::class, 'index'])->name('history');
            Route::get('reports', [SyllabusReportController::class, 'index'])->name('reports');
            Route::get('reports/export', [SyllabusReportController::class, 'export'])->name('reports.export');
            Route::get('reports/print', [SyllabusReportController::class, 'print'])->name('reports.print');
            if ($area === 'operator') {
                return;
            }

            Route::get('teach', [TeachingEntryController::class, 'create'])->name('teach');
            Route::post('entries', [TeachingEntryController::class, 'store'])->name('entries.store');
            Route::patch('entries/{entry}', [TeachingEntryController::class, 'update'])->name('entries.update');
            Route::post('entries/{entry}/cancel', [TeachingEntryController::class, 'void'])->name('entries.cancel');
            Route::post('plans', [LessonPlanController::class, 'store'])->name('plans.store');
            Route::post('plans/fill', [LessonPlanController::class, 'fill'])->name('plans.fill');
            Route::patch('plans/{plan}', [LessonPlanController::class, 'update'])->name('plans.update');
            Route::post('plans/{plan}/missed', [LessonPlanController::class, 'missed'])->name('plans.missed');
            Route::delete('plans/{plan}', [LessonPlanController::class, 'destroy'])->name('plans.destroy');
            Route::post('alerts/{alert}/read', [TeachingEntryController::class, 'readAlert'])->name('alerts.read');
        });
    }

    // Attendance: the office and the teachers open the same pages. A teacher
    // reaches only the own classes (App\Support\StudentAccess).
    foreach (['admin' => 'owner,admin,branch_admin', 'teacher' => 'staff,member'] as $area => $roles) {
        Route::middleware(RequireTenantRole::class.':'.$roles)->prefix($area.'/attendance')->name($area.'.attendance.')->group(function () use ($area): void {
            Route::get('dashboard', AttendanceDashboardController::class)->name('dashboard');
            Route::get('history', AttendanceHistoryController::class)->name('history');
            Route::get('corrections', [CorrectionController::class, 'index'])->name('corrections');
            Route::post('corrections', [CorrectionController::class, 'store'])->middleware('throttle:60,1')->name('corrections.store');
            Route::delete('corrections/{correction}', [CorrectionController::class, 'destroy'])->name('corrections.destroy');
            Route::get('reports', [AttendanceReportController::class, 'index'])->name('reports');
            Route::get('reports/export', [AttendanceReportController::class, 'export'])->middleware('throttle:30,1')->name('reports.export');
            Route::get('reports/print', [AttendanceReportController::class, 'print'])->middleware('throttle:30,1')->name('reports.print');
            Route::get('class-report', [ClassReportController::class, 'index'])->name('class-report');
            Route::get('class-report/pdf', [ClassReportController::class, 'pdf'])->middleware('throttle:30,1')->name('class-report.pdf');
            Route::get('parent-reports', [ParentReportController::class, 'index'])->name('parent-reports');
            Route::get('parent-reports/print', [ParentReportController::class, 'print'])->middleware('throttle:30,1')->name('parent-reports.print');
            Route::get('offline', [OfflineStatusController::class, 'index'])->name('offline');
            Route::delete('offline/{device}', [OfflineStatusController::class, 'destroy'])->whereNumber('device')->name('offline.revoke');
            if ($area === 'admin') {
                Route::post('parent-reports/send', [ParentReportController::class, 'send'])->middleware('throttle:60,1')->name('parent-reports.send');
            }
            if ($area === 'teacher') {
                Route::get('/', [AttendanceController::class, 'index'])->name('index');
                Route::post('register', [AttendanceController::class, 'store'])->name('register');
                Route::get('students/{student}/history', [AttendanceController::class, 'studentHistory'])->name('student.history');
            }
        });
    }

    // Admission tests and interviews: the person named for one enters its result.
    Route::middleware(RequireTenantRole::class.':owner,admin,branch_admin,staff,member')->group(function (): void {
        Route::get('admission-meetings', [AdmissionMeetingController::class, 'index'])->name('admission-meetings.index');
        Route::patch('admission-meetings/{type}/{meeting}', [AdmissionMeetingController::class, 'record'])
            ->whereIn('type', ['assessments', 'interviews'])->whereNumber('meeting')->name('admission-meetings.record');
    });

    Route::get('staff/dashboard', TeacherDashboardController::class)
        ->middleware(RequireTenantRole::class.':staff,member')
        ->name('staff.dashboard');
    Route::middleware(RequireTenantRole::class.':staff,member')->group(function (): void {
        Route::get('staff/attendance', [MyAttendanceController::class, 'index'])->name('staff.attendance');
        Route::post('staff/attendance/leave', [MyAttendanceController::class, 'askLeave'])->middleware('throttle:10,1')->name('staff.attendance.leave.store');
        Route::delete('staff/attendance/leave/{leave}', [MyAttendanceController::class, 'withdrawLeave'])->name('staff.attendance.leave.destroy');
        Route::get('teacher/exams', [ExamController::class, 'index'])->name('teacher.exams.index');
        Route::get('teacher/exams/{exam}', [ExamController::class, 'show'])->name('teacher.exams.show');
        Route::post('teacher/exams/{exam}/marks', [ExamController::class, 'saveMarks'])->name('teacher.exams.marks.store');
        Route::post('teacher/exams/{exam}/papers/{subject}/submit', [ExamMarksController::class, 'submit'])->name('teacher.exams.papers.submit');
        Route::post('teacher/exams/{exam}/rechecks', [ExamRecheckController::class, 'store'])->middleware('throttle:60,1')->name('teacher.exams.rechecks.store');
        Route::get('teacher/rechecks', [ExamRecheckController::class, 'index'])->name('teacher.rechecks.index');
        Route::post('teacher/rechecks/{recheck}/correct', [ExamRecheckController::class, 'correct'])->name('teacher.rechecks.correct');
        Route::delete('teacher/rechecks/{recheck}', [ExamRecheckController::class, 'destroy'])->name('teacher.rechecks.destroy');
        Route::get('teacher/exams/{exam}/export', [ExamController::class, 'export'])->name('teacher.exams.export');
        Route::get('teacher/exams/{exam}/date-sheet/print', [ExamController::class, 'printDateSheet'])->name('teacher.exams.date-sheet.print');
        Route::get('teacher/exams/{exam}/result-sheet/print', [ExamController::class, 'printResultSheet'])->name('teacher.exams.result-sheet.print');
        Route::get('teacher/exams/{exam}/marks-sheet/print', [ExamController::class, 'printMarksSheet'])->name('teacher.exams.marks-sheet.print');
        Route::get('teacher/timetable', [TimetableController::class, 'mine'])->name('teacher.timetable.index');
        Route::get('teacher/classes', [TeacherClassController::class, 'index'])->name('teacher.classes.index');
        Route::get('teacher/classes/{class}', [TeacherClassController::class, 'show'])->whereNumber('class')->name('teacher.classes.show');
        Route::get('teacher/performance', TeacherPerformanceController::class)->name('teacher.performance');
        Route::get('teacher/notices', TeacherNoticeController::class)->name('teacher.notices');
        Route::get('teacher/hifz', [TeacherHifzController::class, 'index'])->name('teacher.hifz.index');
        Route::get('teacher/subjects', [TeacherSubjectController::class, 'index'])->name('teacher.subjects.index');
        Route::get('teacher/syllabus', [SyllabusCoverageController::class, 'teacher'])->middleware(RequireTenantRole::class.':staff')->name('teacher.syllabus.index');
        Route::post('teacher/syllabus/targets/{target}/coverage', [SyllabusCoverageController::class, 'storeOwn'])->middleware(RequireTenantRole::class.':staff')->name('teacher.syllabus.coverage.store');
        Route::get('teacher/subjects/{subject}/students', [TeacherSubjectController::class, 'students'])->name('teacher.subjects.students');
        Route::patch('teacher/subjects/{subject}', [TeacherSubjectController::class, 'update'])->name('teacher.subjects.update');
        Route::post('teacher/attendance', [TeacherActionController::class, 'attendance'])->name('teacher.attendance.store');
        Route::post('teacher/marks', [TeacherActionController::class, 'marks'])->name('teacher.marks.store');
        Route::post('teacher/hifz', [TeacherActionController::class, 'hifz'])->name('teacher.hifz.store');
        Route::get('teacher/export/attendance', [TeacherActionController::class, 'exportAttendance'])->name('teacher.export.attendance');
    });
    Route::middleware(RequireTenantRole::class.':computer_operator')->group(function (): void {
        Route::get('operator/syllabus', [SyllabusCoverageController::class, 'operator'])->name('operator.syllabus.index');
        Route::post('operator/syllabus/targets/{target}/teachers/{teacher}/coverage', [SyllabusCoverageController::class, 'storeForTeacher'])->name('operator.syllabus.coverage.store');
    });
    Route::get('student/dashboard', StudentDashboardController::class)
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.dashboard');
    Route::get('student/courses', [StudentDashboardController::class, 'courses'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.courses');
    Route::get('student/timetable', [StudentDashboardController::class, 'timetable'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.timetable');
    Route::get('student/attendance', [StudentDashboardController::class, 'attendance'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.attendance');
    Route::get('student/attendance-report', StudentAttendanceReportController::class)
        ->middleware([RequireTenantRole::class.':student', 'throttle:30,1'])
        ->name('student.attendance-report');
    Route::post('student/attendance/check-in', [AttendanceQrController::class, 'studentCheckIn'])
        ->middleware(['throttle:10,1', RequireTenantRole::class.':student'])
        ->name('student.attendance.check-in');
    Route::get('student/hifz', [StudentDashboardController::class, 'hifz'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.hifz');
    Route::get('student/homework', [StudentDashboardController::class, 'homework'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.homework');
    Route::get('student/results', [StudentDashboardController::class, 'results'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.results');
    Route::get('student/exams/{exam}/report-card', [ExamController::class, 'reportCardForStudent'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.exams.report-card');
    Route::get('student/fees', [StudentDashboardController::class, 'fees'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.fees');
    Route::get('student/notices', [StudentDashboardController::class, 'notices'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.notices');
    Route::get('student/profile', [StudentPortalProfileController::class, 'show'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.profile');
    Route::patch('student/profile', [StudentPortalProfileController::class, 'update'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.profile.update');
    Route::post('student/profile/photo', [StudentPortalProfileController::class, 'storePhoto'])
        ->middleware([RequireTenantRole::class.':student', 'throttle:20,1'])
        ->name('student.profile.photo.store');
    Route::delete('student/profile/photo', [StudentPortalProfileController::class, 'destroyPhoto'])
        ->middleware([RequireTenantRole::class.':student', 'throttle:20,1'])
        ->name('student.profile.photo.destroy');
    Route::post('student/homework/{homework}/submit', [StudentActionController::class, 'submitHomework'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.homework.submit');
    Route::get('student/homework-submissions/{submission}/download', [StudentActionController::class, 'downloadHomeworkSubmission'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.homework-submissions.download');
    Route::get('student/homework/{homework}/attachment', [PrivateStudentFileController::class, 'homeworkAttachment'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.homework.attachment');
    Route::post('student/leave-requests', [StudentActionController::class, 'createLeave'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.leave.store');
    Route::get('student/leave-requests', [StudentDashboardController::class, 'leave'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.leave');
    Route::delete('student/leave-requests/{leave}', [StudentActionController::class, 'withdrawLeave'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.leave.destroy');
    Route::get('student/class-diary', [StudentDashboardController::class, 'diary'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.diary');
    Route::get('student/remarks', [StudentDashboardController::class, 'remarks'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.remarks');
    Route::get('student/discussions', [StudentDiscussionController::class, 'index'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.discussions.index');
    Route::get('student/discussions/{thread}', [StudentDiscussionController::class, 'show'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.discussions.show');
    Route::post('student/threads/{thread}/reply', [StudentActionController::class, 'reply'])
        ->middleware([RequireTenantRole::class.':student', 'throttle:20,1'])
        ->name('student.thread.reply');
    Route::get('student/id-card', [StudentPortalProfileController::class, 'idCard'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.id-card');
    Route::get('student/result/{exam}/print', [StudentDocumentController::class, 'result'])
        ->middleware(RequireTenantRole::class.':student')
        ->name('student.result.print');
    Route::get('parent/dashboard', [ParentPortalController::class, 'index'])
        ->middleware(RequireTenantRole::class.':parent')
        ->name('parent.dashboard');
    Route::post('parent/attendance-news/read', [ParentPortalController::class, 'readNews'])
        ->middleware(RequireTenantRole::class.':parent')
        ->name('parent.attendance-news.read');
    Route::get('parent/children/{student}', [ParentPortalController::class, 'show'])
        ->middleware(RequireTenantRole::class.':parent')
        ->name('parent.children.show');
    Route::get('parent/children/{student}/attendance-report', [ParentPortalController::class, 'attendanceReport'])
        ->middleware([RequireTenantRole::class.':parent', 'throttle:30,1'])
        ->name('parent.children.attendance-report');
    Route::get('parent/children/{student}/homework/{homework}/attachment', [PrivateStudentFileController::class, 'childHomeworkAttachment'])
        ->middleware(RequireTenantRole::class.':parent')
        ->name('parent.children.homework.attachment');
    Route::post('parent/children/{student}/leave-requests', [ParentPortalController::class, 'askLeave'])
        ->middleware(RequireTenantRole::class.':parent')
        ->name('parent.children.leave.store');
    Route::delete('parent/children/{student}/leave-requests/{leave}', [ParentPortalController::class, 'withdrawLeave'])
        ->middleware(RequireTenantRole::class.':parent')
        ->name('parent.children.leave.destroy');
    Route::prefix('parent/children/{student}/messages')->name('parent.children.messages.')
        ->middleware(RequireTenantRole::class.':parent')
        ->group(function (): void {
            Route::get('/', [ParentPortalController::class, 'messages'])->name('index');
            Route::post('/', [ParentPortalController::class, 'sendMessage'])->middleware('throttle:20,1')->name('store');
            Route::get('{message}', [ParentPortalController::class, 'message'])->name('show');
            Route::post('{message}/reply', [ParentPortalController::class, 'replyMessage'])->middleware('throttle:20,1')->name('reply');
        });

    Route::get('parent/children/{student}/results/{exam}/print', [ParentPortalController::class, 'resultCard'])
        ->middleware(RequireTenantRole::class.':parent')
        ->name('parent.children.result-card');

    Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
    Route::post('invitations/{invitation}/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitations.accept');
    Route::post('invitations/{invitation}/decline', [InvitationController::class, 'decline'])->middleware('throttle:10,1')->name('invitations.decline');

    Route::get('madrasa-closed', MadrasaClosedController::class)->name('madrasa.closed');
    Route::post('tenants', [TenantController::class, 'store'])->middleware('throttle:10,1')->name('tenants.store');
    Route::post('tenants/{tenant}/switch', [TenantController::class, 'switchTenant'])
        ->name('tenants.switch');
    Route::post('tenants/{tenant}/members', [TenantController::class, 'storeMember'])
        ->middleware('throttle:20,1')
        ->name('tenants.members.store');
    Route::patch('tenants/{tenant}/members/{user}', [TenantController::class, 'updateMember'])
        ->name('tenants.members.update');
    Route::delete('tenants/{tenant}/members/{user}', [TenantController::class, 'destroyMember'])
        ->name('tenants.members.destroy');
});

// Platform administration: not tied to any madrasa membership. A new route is
// open to the owner only, until PlatformRole names it for someone else.
Route::middleware(['auth', EnsureActiveAccount::class, 'verified', RequirePasswordChange::class, EnsurePlatformAdmin::class])
    ->prefix('platform')
    ->name('platform.')
    ->group(function (): void {
        Route::get('/', OverviewController::class)->name('home');
        Route::get('madrasas', [PlatformMadrasaController::class, 'index'])->name('madrasas.index');
        Route::get('madrasas/create', [PlatformMadrasaController::class, 'create'])->name('madrasas.create');
        Route::post('madrasas', [PlatformMadrasaController::class, 'store'])->middleware('throttle:30,1')->name('madrasas.store');
        Route::get('madrasas/{tenant}', [PlatformMadrasaController::class, 'show'])->name('madrasas.show');
        Route::get('madrasas/{tenant}/edit', [PlatformMadrasaController::class, 'edit'])->name('madrasas.edit');
        Route::patch('madrasas/{tenant}', [PlatformMadrasaController::class, 'update'])->name('madrasas.update');
        Route::delete('madrasas/{tenant}', [PlatformMadrasaController::class, 'destroy'])->name('madrasas.destroy');
        Route::post('madrasas/{tenant}/restore', [PlatformMadrasaController::class, 'restore'])->name('madrasas.restore');
        Route::post('madrasas/{tenant}/erase', [MadrasaErasureController::class, 'store'])->middleware('throttle:10,1')->name('madrasas.erase');
        Route::post('madrasas/{tenant}/erase/again', [MadrasaErasureController::class, 'again'])->middleware('throttle:10,1')->name('madrasas.erase.again');
        Route::post('madrasas/{tenant}/administrator', [MadrasaAdministratorController::class, 'store'])->middleware('throttle:30,1')->name('madrasas.administrator.store');
        Route::post('madrasas/{tenant}/administrator/{user}/link', [MadrasaAdministratorController::class, 'link'])->middleware('throttle:30,1')->name('madrasas.administrator.link');
        Route::patch('madrasas/{tenant}/status', [PlatformMadrasaController::class, 'status'])->name('madrasas.status');
        Route::post('madrasas/{tenant}/database', MadrasaDatabaseController::class)->middleware('throttle:10,1')->name('madrasas.database');
        Route::put('madrasas/{tenant}/subscription', [SubscriptionController::class, 'update'])->name('madrasas.subscription');
        Route::post('madrasas/{tenant}/subscription/renew', [SubscriptionController::class, 'renew'])->name('madrasas.subscription.renew');
        Route::post('madrasas/{tenant}/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('madrasas.subscription.cancel');
        Route::post('madrasas/{tenant}/subscription/resume', [SubscriptionController::class, 'resume'])->name('madrasas.subscription.resume');
        Route::post('madrasas/{tenant}/payments', [PlanPaymentController::class, 'store'])->name('madrasas.payments.store');
        Route::get('payments', [PlanPaymentController::class, 'index'])->name('payments.index');
        Route::post('payments/{planPayment}/verify', [PlanPaymentController::class, 'verify'])->name('payments.verify');
        Route::post('payments/{planPayment}/refuse', [PlanPaymentController::class, 'refuse'])->name('payments.refuse');
        Route::post('payments/{planPayment}/cancel', [PlanPaymentController::class, 'cancel'])->name('payments.cancel');
        Route::post('payments/{planPayment}/refund', [PlanPaymentController::class, 'refund'])->name('payments.refund');
        Route::get('payments/{planPayment}/proof', [PlanPaymentController::class, 'proof'])->name('payments.proof');
        Route::post('refunds/{planRefund}/cancel', [PlanPaymentController::class, 'cancelRefund'])->name('refunds.cancel');
        Route::post('madrasas/{tenant}/invoices', [PlanInvoiceController::class, 'store'])->name('madrasas.invoices.store');
        Route::get('invoices', [PlanInvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{planInvoice}/print', [PlanInvoiceController::class, 'print'])->name('invoices.print');
        Route::post('invoices/{planInvoice}/cancel', [PlanInvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::get('payment-accounts', [PlatformAccountController::class, 'index'])->name('accounts.index');
        Route::post('payment-accounts', [PlatformAccountController::class, 'store'])->middleware('throttle:10,1')->name('accounts.store');
        Route::patch('payment-accounts/{platformAccount}', [PlatformAccountController::class, 'update'])->middleware('throttle:10,1')->name('accounts.update');
        Route::delete('payment-accounts/{platformAccount}', [PlatformAccountController::class, 'destroy'])->middleware('throttle:10,1')->name('accounts.destroy');
        Route::put('payment-gateways/{gateway}', [PaymentGatewayController::class, 'update'])->middleware('throttle:10,1')->name('accounts.gateways.update');
        Route::patch('payment-gateways/{gateway}', [PaymentGatewayController::class, 'toggle'])->middleware('throttle:10,1')->name('accounts.gateways.toggle');
        Route::post('payment-gateways/{gateway}/test', [PaymentGatewayController::class, 'test'])->middleware('throttle:10,1')->name('accounts.gateways.test');
        Route::get('online-payments/{reference}', [PaymentGatewayController::class, 'open'])->name('accounts.gateways.open');
        Route::post('online-payments/{reference}/check', [PaymentGatewayController::class, 'check'])->middleware('throttle:20,1')->name('accounts.gateways.check');
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/settings', [PlanController::class, 'settings'])->name('plans.settings');
        Route::patch('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
        Route::get('demo-requests', [PlatformDemoRequestController::class, 'index'])->name('demo-requests.index');
        Route::patch('demo-requests/{demoRequest}', [PlatformDemoRequestController::class, 'update'])->name('demo-requests.update');
        Route::get('site', [SiteSettingsController::class, 'edit'])->name('site.edit');
        Route::put('site', [SiteSettingsController::class, 'update'])->name('site.update');
        Route::get('reports', [PlatformReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [PlatformReportController::class, 'export'])->middleware('throttle:20,1')->name('reports.export');
        Route::get('domains', [DomainController::class, 'index'])->name('domains.index');
        Route::post('domains', [DomainController::class, 'store'])->middleware('throttle:20,1')->name('domains.store');
        // Each check asks a DNS server, which can take seconds.
        Route::post('domains/{tenantDomain}/check', [DomainController::class, 'check'])->middleware('throttle:10,1')->name('domains.check');
        Route::patch('domains/{tenantDomain}', [DomainController::class, 'update'])->name('domains.update');
        Route::delete('domains/{tenantDomain}', [DomainController::class, 'destroy'])->name('domains.destroy');
        Route::get('activity', ActivityController::class)->name('activity');
        Route::get('server', [ServerController::class, 'index'])->name('server');
        Route::post('server/backup', [ServerController::class, 'backup'])->middleware('throttle:10,1')->name('server.backup');
        Route::post('server/email', [ServerController::class, 'email'])->middleware('throttle:5,1')->name('server.email');
        Route::get('staff', [PlatformStaffController::class, 'index'])->name('staff.index');
        Route::post('staff', [PlatformStaffController::class, 'store'])->middleware('throttle:10,1')->name('staff.store');
        Route::patch('staff/{user}', [PlatformStaffController::class, 'update'])->middleware('throttle:10,1')->name('staff.update');
        Route::delete('staff/{user}', [PlatformStaffController::class, 'destroy'])->middleware('throttle:10,1')->name('staff.destroy');
        Route::post('staff/{user}/link', [PlatformStaffController::class, 'link'])->middleware('throttle:10,1')->name('staff.link');
        Route::delete('staff/{user}/two-factor', [PlatformStaffController::class, 'twoFactor'])->middleware('throttle:10,1')->name('staff.two-factor');
    });

require __DIR__.'/settings.php';
