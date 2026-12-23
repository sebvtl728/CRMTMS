<?php

use App\Modules\Sessions\Archive\SessionArchiveController;
use App\Modules\Sessions\Attendance\AttendanceController;
use App\Modules\Sessions\Attendance\AttendanceProofController;
use App\Modules\Sessions\Attendance\AttendanceSheetController;
use App\Modules\Sessions\Attendance\Signing\CatchUpController;
use App\Modules\Sessions\Attendance\Signing\GroupCatchUpController;
use App\Modules\Sessions\Attendance\Signing\PublicSigningController;
use App\Modules\Sessions\Attendance\Signing\SignatureDrawingController;
use App\Modules\Sessions\Attendance\Signing\SignedSheetController;
use App\Modules\Sessions\Attendance\Signing\SigningController;
use App\Modules\Sessions\Booklets\FollowUpBookletController;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\Journal\GroupVisaController;
use App\Modules\Sessions\Booklets\Journal\SeanceBookletController;
use App\Modules\Sessions\Booklets\Opening\BookletOpeningController;
use App\Modules\Sessions\Booklets\Opening\GroupOpeningController;
use App\Modules\Sessions\Booklets\Opening\OpeningMail;
use App\Modules\Sessions\Booklets\Opening\PublicOpeningController;
use App\Modules\Sessions\Booklets\PublicFollowUpBookletController;
use App\Modules\Sessions\Booklets\Templates\BookletTemplateController;
use App\Modules\Sessions\Booklets\Templates\TrainingBookletController;
use App\Modules\Sessions\Dossiers\DossierController;
use App\Modules\Sessions\Dossiers\DossierFromQuoteController;
use App\Modules\Sessions\Dossiers\IndividualDossierController;
use App\Modules\Sessions\Enrolments\EnrolmentController;
use App\Modules\Sessions\Enrolments\EnrolmentFollowUpController;
use App\Modules\Sessions\Fundings\FundingController;
use App\Modules\Sessions\Modules\SessionModuleController;
use App\Modules\Sessions\Notes\SessionNoteController;
use App\Modules\Sessions\Planning\IndividualPlanningController;
use App\Modules\Sessions\Planning\PlacementController;
use App\Modules\Sessions\Planning\PlanningController;
use App\Modules\Sessions\Planning\SeanceController;
use App\Modules\Sessions\Resources\ResourceSettingsController;
use App\Modules\Sessions\Sessions\SessionController;
use App\Modules\Sessions\Sessions\SessionExportController;
use App\Modules\Sessions\Sessions\SessionStatusController;
use App\Modules\Sessions\Settings\AbandonRuleController;
use App\Modules\Sessions\Trainers\MyLearnersController;
use App\Modules\Sessions\Trainers\MyPlanningController;
use App\Modules\Sessions\Trainers\TrainerApprovalController;
use App\Modules\Sessions\Trainers\TrainerController;
use App\Modules\Sessions\Trainers\UnavailabilityApprovalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:sessions.settings'])->prefix('admin/abandon-rule')->name('admin.abandon-rule.')->group(function () {
    Route::get('/', [AbandonRuleController::class, 'edit'])->name('edit');
    Route::put('/', [AbandonRuleController::class, 'update'])->name('update');
    Route::put('trainer-follow-up', [AbandonRuleController::class, 'updateTrainerFollowUp'])->name('trainer-follow-up');
});

// Identity searches (people with their birth date, entreprises): the named
// limiter sessions-trainees, answers never cached (Cache-Control: no-store).
// Training sessions (intra / inter): scoped rights sessions.sessions.* (SessionPolicy).
Route::middleware(['auth'])->prefix('sessions')->name('sessions.')->group(function () {
    Route::get('/', [SessionController::class, 'index'])->middleware('can:sessions.sessions.view')->name('index');
    Route::get('export', [SessionExportController::class, 'export'])->middleware(['can:sessions.sessions.view', 'can:crm.export', 'throttle:crm-export'])->name('export');
    Route::get('export/check', [SessionExportController::class, 'check'])->middleware(['can:sessions.sessions.view', 'can:crm.export', 'throttle:crm-export'])->name('export.check');
    Route::get('calendar', [SessionController::class, 'calendar'])->middleware('can:sessions.sessions.view')->name('calendar');
    // Sessions → Planning: the séances of the scope of sessions.seances.view, month or week.
    Route::get('planning', [PlanningController::class, 'index'])->middleware('can:sessions.seances.view')->name('planning');
    Route::get('create', [SessionController::class, 'create'])->middleware('can:sessions.sessions.update')->name('create');
    Route::get('organisations', [SessionController::class, 'organisations'])->middleware(['can:sessions.sessions.update', 'throttle:sessions-trainees'])->name('organisations');
    Route::post('/', [SessionController::class, 'store'])->middleware('can:sessions.sessions.update')->name('store');
    Route::get('{trainingSession}', [SessionController::class, 'show'])->middleware('can:sessions.sessions.view')->name('show');
    Route::get('{trainingSession}/archive', [SessionArchiveController::class, 'show'])->middleware('can:sessions.archive.export')->name('archive.show');
    Route::post('{trainingSession}/archive', [SessionArchiveController::class, 'store'])->middleware(['can:sessions.archive.export', 'throttle:sessions-archive'])->name('archive.store');
    Route::get('{trainingSession}/archive/{archive}', [SessionArchiveController::class, 'download'])->whereUuid('archive')->middleware('can:sessions.archive.export')->name('archive.download');
    Route::get('{trainingSession}/edit', [SessionController::class, 'edit'])->middleware('can:sessions.sessions.update')->name('edit');
    Route::put('{trainingSession}', [SessionController::class, 'update'])->middleware('can:sessions.sessions.update')->name('update');
    Route::post('{trainingSession}/status', SessionStatusController::class)->middleware('can:sessions.sessions.update')->name('status');
    Route::post('{trainingSession}/cancel', [SessionController::class, 'cancel'])->middleware('can:sessions.sessions.update')->name('cancel');
    Route::delete('{trainingSession}', [SessionController::class, 'destroy'])->middleware('can:sessions.sessions.delete')->name('destroy');
    Route::post('{trainingSession}/restore', [SessionController::class, 'restore'])->middleware('can:sessions.sessions.delete')->name('restore');
    // Enrolments: sessions.sessions.update on the session (SessionPolicy).
    Route::get('{trainingSession}/trainees', [EnrolmentController::class, 'trainees'])->middleware(['can:sessions.sessions.update', 'throttle:sessions-trainees'])->name('trainees');
    Route::post('{trainingSession}/trainees', [EnrolmentController::class, 'createTrainee'])->middleware(['can:sessions.sessions.update', 'throttle:sessions-trainees'])->name('trainees.store');
    // « Suivi » of an enrolled trainee (planning, attendance, signatures).
    Route::get('{trainingSession}/stagiaires/{enrolment}/suivi', EnrolmentFollowUpController::class)->middleware('can:sessions.sessions.view')->name('enrolments.follow-up');
    Route::post('{trainingSession}/enrolments', [EnrolmentController::class, 'store'])->middleware('can:sessions.sessions.update')->name('enrolments.store');
    Route::get('{trainingSession}/rattrapages/demi-journees', [GroupCatchUpController::class, 'halves'])->middleware('can:sessions.attendance.manage')->name('catch-ups.halves');
    Route::post('{trainingSession}/rattrapages/groupe', [GroupCatchUpController::class, 'send'])->middleware(['can:sessions.attendance.manage', 'throttle:attendance-signing-open'])->name('catch-ups.group');
    Route::post('{trainingSession}/rattrapages/confirmer-tout', [GroupCatchUpController::class, 'confirmAll'])->middleware('can:sessions.attendance.manage')->name('catch-ups.confirm-all');
    Route::post('{trainingSession}/enrolments/group', [EnrolmentController::class, 'storeGroup'])->middleware(['can:sessions.sessions.update', 'throttle:sessions-trainees'])->name('enrolments.group');
    // « Inscrire des particuliers »: one dossier per person (IndividualDossiers), both rights.
    Route::post('{trainingSession}/particuliers', IndividualDossierController::class)->middleware(['can:sessions.sessions.update', 'can:sessions.dossiers.update', 'throttle:sessions-trainees'])->name('individual-dossiers');
    // Modules of the « Planning » tab: sessions.sessions.update on the session (SessionPolicy).
    Route::post('{trainingSession}/modules', [SessionModuleController::class, 'store'])->middleware('can:sessions.sessions.update')->name('modules.store');
    Route::put('{trainingSession}/modules/{sessionModule}', [SessionModuleController::class, 'update'])->middleware('can:sessions.sessions.update')->name('modules.update');
    Route::delete('{trainingSession}/modules/{sessionModule}', [SessionModuleController::class, 'destroy'])->middleware('can:sessions.sessions.update')->name('modules.destroy');
    // « Reprendre les modules de la formation »: preview, then replace (409 once a module has activity).
    Route::get('{trainingSession}/modules/catalogue', [SessionModuleController::class, 'catalogue'])->middleware('can:sessions.sessions.update')->name('modules.catalogue');
    Route::post('{trainingSession}/modules/catalogue', [SessionModuleController::class, 'fromCatalogue'])->middleware('can:sessions.sessions.update')->name('modules.from-catalogue');
    Route::post('{trainingSession}/modules/{sessionModule}/mode', [SessionModuleController::class, 'mode'])->middleware('can:sessions.sessions.update')->name('modules.mode');
    // Tasks and notes of the « Synthèse »: seen with the session, written with the update right (checked by SessionNotes).
    Route::post('{trainingSession}/tasks', [SessionNoteController::class, 'storeTask'])->middleware('can:sessions.sessions.view')->name('tasks.store');
    Route::put('{trainingSession}/tasks/{sessionTask}', [SessionNoteController::class, 'updateTask'])->middleware('can:sessions.sessions.view')->name('tasks.update');
    Route::post('{trainingSession}/tasks/{sessionTask}/toggle', [SessionNoteController::class, 'toggleTask'])->middleware('can:sessions.sessions.view')->name('tasks.toggle');
    Route::delete('{trainingSession}/tasks/{sessionTask}', [SessionNoteController::class, 'destroyTask'])->middleware('can:sessions.sessions.view')->name('tasks.destroy');
    Route::post('{trainingSession}/notes', [SessionNoteController::class, 'storeNote'])->middleware('can:sessions.sessions.view')->name('notes.store');
    Route::put('{trainingSession}/notes/{sessionNote}', [SessionNoteController::class, 'updateNote'])->middleware('can:sessions.sessions.view')->name('notes.update');
    Route::delete('{trainingSession}/notes/{sessionNote}', [SessionNoteController::class, 'destroyNote'])->middleware('can:sessions.sessions.view')->name('notes.destroy');
    // Séances, the generation assistant and placements: sessions.seances.manage and its scope on the session.
    Route::middleware('can:sessions.seances.manage')->group(function () {
        Route::post('{trainingSession}/end/align', [SeanceController::class, 'alignEnd'])->name('end.align');
        Route::post('{trainingSession}/seances', [SeanceController::class, 'store'])->name('seances.store');
        Route::post('{trainingSession}/seances/check', [SeanceController::class, 'check'])->name('seances.check');
        Route::post('{trainingSession}/seances/batch', [SeanceController::class, 'batchUpdate'])->name('seances.batch');
        Route::post('{trainingSession}/seances/batch-cancel', [SeanceController::class, 'batchCancel'])->name('seances.batch-cancel');
        Route::post('{trainingSession}/seances/batch-delete', [SeanceController::class, 'batchDelete'])->name('seances.batch-delete');
        Route::put('{trainingSession}/seances/{seance}', [SeanceController::class, 'update'])->name('seances.update');
        Route::post('{trainingSession}/seances/{seance}/cancel', [SeanceController::class, 'cancel'])->name('seances.cancel');
        Route::delete('{trainingSession}/seances/{seance}', [SeanceController::class, 'destroy'])->name('seances.destroy');
        Route::post('{trainingSession}/modules/{sessionModule}/seances/preview', [SeanceController::class, 'preview'])->name('seances.preview');
        Route::post('{trainingSession}/modules/{sessionModule}/seances/generate', [SeanceController::class, 'generate'])->name('seances.generate');
        Route::get('{trainingSession}/placements/organisations', [PlacementController::class, 'organisations'])->middleware('throttle:sessions-trainees')->name('placements.organisations');
        Route::post('{trainingSession}/placements/organisations', [PlacementController::class, 'storeOrganisation'])->middleware('throttle:sessions-trainees')->name('placements.organisations.store');
        Route::get('{trainingSession}/placements/people', [PlacementController::class, 'people'])->middleware('throttle:sessions-trainees')->name('placements.people');
        Route::post('{trainingSession}/placements/people', [PlacementController::class, 'storePerson'])->middleware('throttle:sessions-trainees')->name('placements.people.store');
        Route::post('{trainingSession}/placements', [PlacementController::class, 'store'])->name('placements.store');
        Route::put('{trainingSession}/placements/{placementPeriod}', [PlacementController::class, 'update'])->name('placements.update');
        Route::delete('{trainingSession}/placements/{placementPeriod}', [PlacementController::class, 'destroy'])->name('placements.destroy');
        Route::put('{trainingSession}/placements/{placementPeriod}/hosts/{enrolment}', [PlacementController::class, 'host'])->name('placements.hosts.update');
        Route::delete('{trainingSession}/placements/{placementPeriod}/hosts/{enrolment}', [PlacementController::class, 'removeHost'])->name('placements.hosts.destroy');
        Route::post('{trainingSession}/placements/{placementPeriod}/cancel-seances', [PlacementController::class, 'cancelSeances'])->name('placements.cancel-seances');
        Route::post('{trainingSession}/placements/{placementPeriod}/hosts/{enrolment}/exempt-seances', [PlacementController::class, 'exemptSeances'])->name('placements.hosts.exempt-seances');
        Route::post('{trainingSession}/inscriptions/{enrolment}/stages', [PlacementController::class, 'storeIndividual'])->name('placements.individual.store');
        Route::put('{trainingSession}/stages/{placementPeriod}', [PlacementController::class, 'updateIndividual'])->name('placements.individual.update');
        Route::post('{trainingSession}/stages/{placementPeriod}/exempt-seances', [PlacementController::class, 'exemptIndividual'])->name('placements.individual.exempt-seances');
    });
    // « Présences » tab: sessions.attendance.manage or .close on the session (JSON).
    Route::get('{trainingSession}/attendance', [AttendanceController::class, 'session'])->name('attendance');
    Route::post('{trainingSession}/monthly-hours', [AttendanceController::class, 'monthly'])->middleware('can:sessions.attendance.manage')->name('monthly-hours');
    Route::post('{trainingSession}/closures', [AttendanceController::class, 'close'])->middleware('can:sessions.attendance.close')->name('closures.store');
    Route::post('{trainingSession}/closures/reopen', [AttendanceController::class, 'reopen'])->middleware('can:sessions.attendance.close')->name('closures.reopen');
    // Signed sheet of a month (émargement en ligne): generated by a manager of the attendance.
    Route::post('{trainingSession}/signed-sheets', [SignedSheetController::class, 'store'])->middleware(['can:sessions.attendance.manage', 'throttle:attendance-sheet'])->name('signed-sheets.store');
});

Route::get('signed-sheets/{sheet}', [SignedSheetController::class, 'show'])->middleware(['auth', 'can:sessions.attendance.manage'])->name('signed-sheets.show');

Route::middleware(['auth', 'can:sessions.attendance.manage'])->prefix('sessions/emargement/{slot}')->name('sessions.signing.')->group(function () {
    Route::get('/', [SigningController::class, 'show'])->name('show');
    Route::get('state', [SigningController::class, 'state'])->name('state');
    Route::post('close', [SigningController::class, 'close'])->name('close');
    Route::post('validate', [SigningController::class, 'validate'])->name('validate');
    Route::delete('signatures/{signature}', [SigningController::class, 'erase'])->name('erase');
    Route::post('catch-up', [SigningController::class, 'openCatchUp'])->name('catch-up');
    Route::post('catch-up/close', [SigningController::class, 'closeCatchUp'])->name('catch-up.close');
    Route::post('catch-up-links', [SigningController::class, 'sendCatchUpLink'])->middleware('throttle:attendance-signing-open')->name('catch-up-links');
    Route::post('advance-entry', [SigningController::class, 'advanceEntry'])->name('advance-entry');
});

// The drawing of a signature, for the follow-up of a trainee (an attendance manager).
Route::get('sessions/signatures/{signature}/dessin', SignatureDrawingController::class)->middleware(['auth', 'can:sessions.attendance.manage'])->name('sessions.signatures.drawing');

// Catch-ups of the online signing (2026-11-21): an attendance manager confirms or refuses them.
Route::middleware(['auth', 'can:sessions.attendance.manage'])->prefix('sessions/rattrapages/{signature}')->name('sessions.catch-ups.')->group(function () {
    Route::post('confirm', [CatchUpController::class, 'confirm'])->name('confirm');
    Route::post('refuse', [CatchUpController::class, 'refuse'])->name('refuse');
    Route::get('dessin', [CatchUpController::class, 'drawing'])->name('drawing');
});

// The trainees' page of a half-day (no account; the host gives the organisme): per link and address.
Route::prefix('emargement')->name('signing.public.')->group(function () {
    Route::get('l/{token}', [PublicSigningController::class, 'showRemote'])->middleware('throttle:attendance-signing')->where('token', '[A-Za-z0-9]{40}')->name('remote.show');
    Route::post('l/{token}/code', [PublicSigningController::class, 'codeRemote'])->middleware('throttle:attendance-signing-post')->where('token', '[A-Za-z0-9]{40}')->name('remote.code');
    Route::post('l/{token}', [PublicSigningController::class, 'storeRemote'])->middleware('throttle:attendance-signing-post')->where('token', '[A-Za-z0-9]{40}')->name('remote.store');
    Route::get('r/{token}', [PublicSigningController::class, 'showCatchUp'])->middleware('throttle:attendance-signing')->where('token', '[A-Za-z0-9]{40}')->name('catch-up.show');
    Route::post('r/{token}', [PublicSigningController::class, 'storeCatchUp'])->middleware('throttle:attendance-signing-post')->where('token', '[A-Za-z0-9]{40}')->name('catch-up.store');
    Route::get('{token}', [PublicSigningController::class, 'show'])->middleware('throttle:attendance-signing')->where('token', '[A-Za-z0-9]{40}')->name('show');
    Route::post('{token}', [PublicSigningController::class, 'store'])->middleware('throttle:attendance-signing-post')->where('token', '[A-Za-z0-9]{40}')->name('store');
});

// The page of a séance: its attendance, then the booklet of the group (sessions.booklets.manage).
Route::middleware(['auth', 'can:sessions.attendance.manage'])->prefix('seances/{seance}')->name('seances.')->group(function () {
    Route::get('/', [SeanceBookletController::class, 'show'])->name('show');
    Route::get('livret', [SeanceBookletController::class, 'booklet'])->name('booklet');
    Route::put('livret/travail', [SeanceBookletController::class, 'work'])->name('booklet.work');
    Route::put('livret/cotes', [SeanceBookletController::class, 'mark'])->name('booklet.mark');
    Route::put('livret/observation', [SeanceBookletController::class, 'observation'])->name('booklet.observation');
});

// Attendance of a séance (JSON): sessions.attendance.manage within its scope
// on the séance (« Ses séances » for a trainer), else 404.
Route::middleware(['auth', 'can:sessions.attendance.manage'])->prefix('seances/{seance}/attendance')->name('seances.attendance.')->group(function () {
    Route::get('/', [AttendanceController::class, 'grid'])->name('show');
    Route::post('/', [AttendanceController::class, 'record'])->name('store');
    Route::post('all-present', [AttendanceController::class, 'allPresent'])->name('all-present');
    Route::delete('{enrolmentId}', [AttendanceController::class, 'clear'])->name('destroy');
});

// Online signing (émargement en ligne): a half-day of the séance's day, opened from the séance
// (sessions.attendance.manage within its scope on one séance of the half-day, else 404).
Route::post('seances/{seance}/catch-up-slots', [SigningController::class, 'prepareCatchUp'])
    ->middleware(['auth', 'can:sessions.attendance.manage', 'throttle:attendance-signing-open'])->name('seances.catch-up-slots');
Route::post('seances/{seance}/signing-slots', [SigningController::class, 'open'])
    ->middleware(['auth', 'can:sessions.attendance.manage', 'throttle:attendance-signing-open'])->name('seances.signing-slots');

// Printable attendance sheet (?day=1: the whole day of the session) and signed scans of a séance.
Route::middleware(['auth', 'can:sessions.attendance.manage'])->prefix('seances/{seance}')->name('seances.')->group(function () {
    Route::get('sheet', [AttendanceSheetController::class, 'pdf'])->middleware('throttle:attendance-sheet')->name('sheet');
    Route::post('scans', [AttendanceSheetController::class, 'store'])->middleware('throttle:attendance-scan')->name('scans.store');
    Route::get('scans/{scan}', [AttendanceSheetController::class, 'show'])->name('scans.show');
    Route::delete('scans/{scan}', [AttendanceSheetController::class, 'destroy'])->name('scans.destroy');
    // Proofs of an absence: managers only (scope other than « Ses séances »).
    Route::post('enrolments/{proofEnrolment}/proofs', [AttendanceProofController::class, 'store'])->middleware('throttle:attendance-scan')->name('proofs.store');
    Route::get('proofs/{proof}', [AttendanceProofController::class, 'show'])->name('proofs.show');
    Route::delete('proofs/{proof}', [AttendanceProofController::class, 'destroy'])->name('proofs.destroy');
});

// An enrolment: sessions.sessions.update on its session (EnrolmentPolicy).
Route::middleware(['auth', 'can:sessions.sessions.update'])->prefix('enrolments')->name('enrolments.')->group(function () {
    Route::put('{enrolment}', [EnrolmentController::class, 'update'])->name('update');
    Route::post('{enrolment}/abandon', [EnrolmentController::class, 'abandon'])->name('abandon');
    Route::post('{enrolment}/leave', [EnrolmentController::class, 'leave'])->name('leave');
    Route::delete('{enrolment}/leave', [EnrolmentController::class, 'unleave'])->name('unleave');
    Route::put('{enrolment}/situations', [EnrolmentController::class, 'situations'])->name('situations');
    // His individual planning (2026-11-24).
    Route::get('{enrolment}/planning', [IndividualPlanningController::class, 'show'])->name('planning.show');
    Route::post('{enrolment}/planning/exemptions', [IndividualPlanningController::class, 'exempt'])->name('planning.exempt');
    Route::delete('{enrolment}/planning/exemptions', [IndividualPlanningController::class, 'unexempt'])->name('planning.unexempt');
    Route::get('{enrolment}/planning/available', [IndividualPlanningController::class, 'available'])->middleware('throttle:sessions-trainees')->name('planning.available');
    Route::post('{enrolment}/planning/additions', [IndividualPlanningController::class, 'add'])->name('planning.add');
    Route::put('{enrolment}/planning/seances/{seanceId}/hours', [IndividualPlanningController::class, 'hours'])->whereUuid('seanceId')->name('planning.hours');
    Route::delete('{enrolment}/planning/seances/{seanceId}/hours', [IndividualPlanningController::class, 'clearHours'])->whereUuid('seanceId')->name('planning.hours.clear');
    Route::delete('{enrolment}/planning/adjustments/{adjustmentId}', [IndividualPlanningController::class, 'remove'])->whereUuid('adjustmentId')->name('planning.remove');
    Route::post('{enrolment}/{action}', [EnrolmentController::class, 'transition'])->whereIn('action', array_keys(EnrolmentController::ACTIONS))->name('transition');
});

// Dossiers de formation: scoped rights sessions.dossiers.* (DossierPolicy).
Route::middleware(['auth'])->prefix('dossiers')->name('dossiers.')->group(function () {
    Route::get('/', [DossierController::class, 'index'])->middleware('can:sessions.dossiers.view')->name('index');
    Route::get('export', [DossierController::class, 'export'])->middleware(['can:sessions.dossiers.view', 'can:crm.export', 'throttle:crm-export'])->name('export');
    Route::get('export/check', [DossierController::class, 'exportCheck'])->middleware(['can:sessions.dossiers.view', 'can:crm.export', 'throttle:crm-export'])->name('export.check');
    Route::get('create', [DossierController::class, 'create'])->middleware('can:sessions.dossiers.update')->name('create');
    Route::get('organisations', [DossierController::class, 'organisations'])->middleware(['can:sessions.dossiers.update', 'throttle:sessions-trainees'])->name('organisations');
    Route::get('people', [DossierController::class, 'people'])->middleware(['can:sessions.dossiers.update', 'throttle:sessions-trainees'])->name('people');
    Route::post('/', [DossierController::class, 'store'])->middleware('can:sessions.dossiers.update')->name('store');
    // « Créer le dossier » of an accepted quote (the quote seen through the CRM, else 404).
    Route::get('from-quote/{quoteId}', [DossierFromQuoteController::class, 'create'])->middleware('can:sessions.dossiers.update')->name('from-quote');
    Route::post('from-quote/{quoteId}', [DossierFromQuoteController::class, 'store'])->middleware('can:sessions.dossiers.update')->name('from-quote.store');
    Route::get('{dossier}', [DossierController::class, 'show'])->middleware('can:sessions.dossiers.view')->name('show');
    Route::get('{dossier}/edit', [DossierController::class, 'edit'])->middleware('can:sessions.dossiers.update')->name('edit');
    Route::put('{dossier}', [DossierController::class, 'update'])->middleware('can:sessions.dossiers.update')->name('update');
    Route::post('{dossier}/steps/{step}', [DossierController::class, 'step'])->whereIn('step', array_keys(DossierController::STEPS))->middleware('can:sessions.dossiers.update')->name('step');
    Route::post('{dossier}/cancel', [DossierController::class, 'cancel'])->middleware('can:sessions.dossiers.update')->name('cancel');
    Route::delete('{dossier}', [DossierController::class, 'destroy'])->middleware('can:sessions.dossiers.delete')->name('destroy');
    Route::post('{dossier}/restore', [DossierController::class, 'restore'])->middleware('can:sessions.dossiers.delete')->name('restore');
    // Fundings: the rights of the dossier (sessions.dossiers.update and its scope).
    Route::post('{dossier}/fundings', [FundingController::class, 'store'])->middleware('can:sessions.dossiers.update')->name('fundings.store');
    Route::put('{dossier}/fundings/{funding}', [FundingController::class, 'update'])->middleware('can:sessions.dossiers.update')->name('fundings.update');
    Route::delete('{dossier}/fundings/{funding}', [FundingController::class, 'destroy'])->middleware('can:sessions.dossiers.update')->name('fundings.destroy');
});

// « Salles et fermetures » of the organisme (sessions.rooms.manage).
Route::middleware(['auth', 'can:sessions.rooms.manage'])->prefix('admin/sessions-settings')->name('admin.sessions-settings.')->group(function () {
    Route::get('/', [ResourceSettingsController::class, 'index'])->name('index');
    Route::post('rooms', [ResourceSettingsController::class, 'storeRoom'])->name('rooms.store');
    Route::put('rooms/{room}', [ResourceSettingsController::class, 'updateRoom'])->name('rooms.update');
    Route::delete('rooms/{room}', [ResourceSettingsController::class, 'destroyRoom'])->name('rooms.destroy');
    Route::post('closures', [ResourceSettingsController::class, 'storeClosure'])->name('closures.store');
    Route::put('closures/{closurePeriod}', [ResourceSettingsController::class, 'updateClosure'])->name('closures.update');
    Route::delete('closures/{closurePeriod}', [ResourceSettingsController::class, 'destroyClosure'])->name('closures.destroy');
});

// « Formateurs à valider » (sessions.trainers.approve): freelance trainers on hold, approved or refused.
Route::middleware(['auth', 'can:sessions.trainers.approve'])->prefix('admin/trainer-approvals')->name('admin.trainer-approvals.')->group(function () {
    Route::get('/', [TrainerApprovalController::class, 'index'])->name('index');
    Route::post('{trainerId}/approve', [TrainerApprovalController::class, 'approve'])->name('approve');
    Route::post('{trainerId}/refuse', [TrainerApprovalController::class, 'refuse'])->name('refuse');
});

// « Formateurs » (sessions.trainers.manage): TMS users or trainers without account.
Route::middleware(['auth', 'can:sessions.trainers.manage'])->prefix('trainers')->name('trainers.')->group(function () {
    Route::get('/', [TrainerController::class, 'index'])->name('index');
    Route::post('/', [TrainerController::class, 'store'])->name('store');
    Route::get('{trainer}', [TrainerController::class, 'show'])->name('show');
    Route::put('{trainer}', [TrainerController::class, 'update'])->name('update');
    Route::delete('{trainer}', [TrainerController::class, 'destroy'])->name('destroy');
    Route::put('{trainer}/das', [TrainerController::class, 'updateDas'])->name('das');
    Route::put('{trainer}/user', [TrainerController::class, 'link'])->name('user');
    Route::post('{trainer}/unavailabilities', [TrainerController::class, 'storeUnavailability'])->name('unavailabilities.store');
    Route::delete('{trainer}/unavailabilities/{unavailability}', [TrainerController::class, 'destroyUnavailability'])->name('unavailabilities.destroy');
});

// « Indisponibilités à valider »: the unavailabilities trainers enter in « Mon planning » (UnavailabilityApprovals: 404 out of scope).
Route::middleware(['auth', 'can:sessions.trainers.validate_unavailabilities'])->prefix('indisponibilites')->name('unavailabilities.')->group(function () {
    Route::get('/', [UnavailabilityApprovalController::class, 'index'])->name('index');
    Route::post('{unavailabilityId}/approve', [UnavailabilityApprovalController::class, 'approve'])->name('approve');
    Route::post('{unavailabilityId}/refuse', [UnavailabilityApprovalController::class, 'refuse'])->name('refuse');
});

// « Mon planning »: the trainer linked to the account (his séances, his own unavailabilities).
Route::middleware(['auth'])->prefix('mon-planning')->name('my-planning.')->group(function () {
    Route::get('/', [MyPlanningController::class, 'show'])->name('show');
    Route::post('unavailabilities', [MyPlanningController::class, 'storeUnavailability'])->name('unavailabilities.store');
    Route::delete('unavailabilities/{unavailability}', [MyPlanningController::class, 'destroyUnavailability'])->name('unavailabilities.destroy');
});

// « Mes apprenants »: the trainees of the trainer linked to the account (MyLearners answers 404 out of his reach).
Route::middleware(['auth'])->prefix('mes-apprenants')->name('my-learners.')->group(function () {
    Route::get('/', [MyLearnersController::class, 'index'])->name('index');
    Route::get('{learner}', [MyLearnersController::class, 'show'])->name('show');
});

// « Modèles de livret »: the templates of the apprenticeship booklet, one per training at most.
Route::middleware(['auth', 'can:admissions.settings'])->prefix('livrets/modeles')->name('sessions.booklet-templates.')
    ->whereUuid(['template', 'file'])->group(function () {
        Route::get('/', [BookletTemplateController::class, 'index'])->name('index');
        Route::get('nouveau', [BookletTemplateController::class, 'create'])->name('create');
        // The « Livret » block of a training (Catalogue page).
        Route::post('formations/{trainingId}/choisir', [TrainingBookletController::class, 'choose'])->whereUuid('trainingId')->name('training.choose');
        Route::post('formations/{trainingId}/personnaliser', [TrainingBookletController::class, 'personalise'])->whereUuid('trainingId')->name('training.personalise');
        Route::post('formations/{trainingId}/autres-stagiaires', [TrainingBookletController::class, 'others'])->whereUuid('trainingId')->name('training.others');
        Route::post('/', [BookletTemplateController::class, 'store'])->name('store');
        Route::get('{template}', [BookletTemplateController::class, 'edit'])->name('edit');
        Route::put('{template}', [BookletTemplateController::class, 'update'])->name('update');
        Route::post('{template}/dupliquer', [BookletTemplateController::class, 'duplicate'])->name('duplicate');
        Route::post('{template}/archiver', [BookletTemplateController::class, 'archive'])->name('archive');
        Route::post('{template}/reprendre', [BookletTemplateController::class, 'restore'])->name('restore');
        Route::get('{template}/apercu.pdf', [BookletTemplateController::class, 'preview'])->middleware('throttle:admissions-booklet')->name('preview');
        Route::post('{template}/documents', [BookletTemplateController::class, 'storePdf'])->middleware('throttle:import-upload')->name('files.store');
        Route::get('{template}/documents/{file}', [BookletTemplateController::class, 'showPdf'])->name('files.show');
        Route::post('{template}/logos', [BookletTemplateController::class, 'storeLogo'])->middleware('throttle:import-upload')->name('logos.store');
        Route::get('{template}/logos/{file}', [BookletTemplateController::class, 'showLogo'])->name('logos.show');
        Route::delete('{template}/logos/{file}', [BookletTemplateController::class, 'destroyLogo'])->name('logos.destroy');
    });

// « Livrets »: follow-up booklets (centre pages, grid); BookletAccess answers 404 out of the user's scope.
Route::middleware(['auth', 'can:sessions.booklets.manage'])->prefix('livrets')->name('sessions.booklets.')
    ->whereUuid(['dossierId', 'personId'])->group(function () {
        Route::get('/', [FollowUpBookletController::class, 'index'])->name('index');
        // « Viser le mois » of a session, « Faire signer à la suite » (GroupVisa).
        Route::prefix('sessions/{sessionId}/mois/{month}')->whereUuid('sessionId')->where(['month' => '\d{4}-(0[1-9]|1[0-2])'])->group(function () {
            Route::get('/', [GroupVisaController::class, 'show'])->name('group');
            Route::post('visa', [GroupVisaController::class, 'visa'])->name('group.visa');
            Route::get('signer', [GroupVisaController::class, 'signing'])->name('group.signing');
            Route::get('signer/{dossierId}/{personId}', [GroupVisaController::class, 'month'])->name('group.month');
            Route::post('signer/{dossierId}/{personId}', [GroupVisaController::class, 'sign'])->name('group.sign');
        });
        // « Ouverture du groupe » of a session, out of alternance (GroupOpening).
        Route::prefix('sessions/{sessionId}/ouverture')->whereUuid('sessionId')->group(function () {
            Route::get('/', [GroupOpeningController::class, 'show'])->name('group-opening');
            Route::post('envoyer', [GroupOpeningController::class, 'send'])->middleware('throttle:positioning-send')->name('group-opening.send');
            Route::post('visa', [GroupOpeningController::class, 'visa'])->middleware('throttle:admissions-booklet')->name('group-opening.visa');
            Route::get('signer', [GroupOpeningController::class, 'signing'])->name('group-opening.signing');
            Route::get('signer/{dossierId}/{personId}', [GroupOpeningController::class, 'documents'])->name('group-opening.documents');
            Route::post('signer/{dossierId}/{personId}', [GroupOpeningController::class, 'sign'])->name('group-opening.sign');
        });
        Route::get('{dossierId}/{personId}', [FollowUpBookletController::class, 'show'])->name('show');
        Route::get('{dossierId}/{personId}/centre.pdf', [FollowUpBookletController::class, 'pdf'])->name('pdf');
        Route::put('{dossierId}/{personId}/grille', [FollowUpBookletController::class, 'grid'])->name('grid');
        Route::put('{dossierId}/{personId}/mois/{month}/observations', [FollowUpBookletController::class, 'observations'])->where('month', '\d{4}-\d{2}')->name('observations');
        Route::post('{dossierId}/{personId}/mois/{month}/visa', [FollowUpBookletController::class, 'visa'])->where('month', '\d{4}-\d{2}')->name('visa');
        Route::delete('{dossierId}/{personId}/mois/{month}/visa', [FollowUpBookletController::class, 'unvisa'])->where('month', '\d{4}-\d{2}')->name('unvisa');
        Route::put('{dossierId}/{personId}/mois/{month}/apprenant', [FollowUpBookletController::class, 'learnerEntries'])->where('month', '\d{4}-\d{2}')->name('learner');
        Route::post('{dossierId}/{personId}/mois/{month}/apprenant/signature', [FollowUpBookletController::class, 'learnerSignature'])->where('month', '\d{4}-\d{2}')->name('learner.sign');
        // Company part (apprenticeship booklet): the PDF, visa, tutor's observations, links, « Signé sur papier », visits.
        Route::get('{dossierId}/{personId}/apprentissage.pdf', [FollowUpBookletController::class, 'companyPdf'])->middleware('throttle:admissions-booklet')->name('company.pdf');
        Route::put('{dossierId}/{personId}/mois/{month}/entreprise/observations', [FollowUpBookletController::class, 'companyObservations'])->where('month', '\d{4}-\d{2}')->name('company.observations');
        Route::post('{dossierId}/{personId}/mois/{month}/entreprise/visa', [FollowUpBookletController::class, 'companyVisa'])->where('month', '\d{4}-\d{2}')->name('company.visa');
        Route::delete('{dossierId}/{personId}/mois/{month}/entreprise/visa', [FollowUpBookletController::class, 'companyUnvisa'])->where('month', '\d{4}-\d{2}')->name('company.unvisa');
        Route::post('{dossierId}/{personId}/mois/{month}/entreprise/envoyer/{signer}', [FollowUpBookletController::class, 'companySend'])
            ->where(['month' => '\d{4}-\d{2}', 'signer' => 'trainee|tutor|legal'])->middleware('throttle:positioning-send')->name('company.send');
        Route::post('{dossierId}/{personId}/mois/{month}/entreprise/papier/{signer}', [FollowUpBookletController::class, 'companyPaper'])
            ->where(['month' => '\d{4}-\d{2}', 'signer' => 'trainee|tutor|legal'])->name('company.paper');
        Route::post('{dossierId}/{personId}/visites', [FollowUpBookletController::class, 'storeVisit'])->name('company.visits.store');
        Route::put('{dossierId}/{personId}/visites/{visitId}', [FollowUpBookletController::class, 'updateVisit'])->whereUuid('visitId')->name('company.visits.update');
        Route::delete('{dossierId}/{personId}/visites/{visitId}', [FollowUpBookletController::class, 'destroyVisit'])->whereUuid('visitId')->name('company.visits.destroy');
        Route::post('{dossierId}/{personId}/visites/{visitId}/signature/{signer}', [FollowUpBookletController::class, 'signVisit'])
            ->whereUuid('visitId')->where('signer', 'tutor|trainee')->name('company.visits.sign');
        // Opening of the apprenticeship booklet: the links, a signature on this screen, « Signé sur papier », the visa, the archives.
        Route::prefix('{dossierId}/{personId}/ouverture')->name('opening.')->where(['signer' => 'trainee|legal|tutor|employer', 'openingPart' => '[A-Za-z0-9-]{1,64}'])->whereUuid(['archive', 'openingNote'])->group(function () {
            Route::post('envoyer', [BookletOpeningController::class, 'send'])->middleware('throttle:positioning-send')->name('send');
            Route::post('modele', [BookletOpeningController::class, 'refresh'])->name('refresh');
            Route::post('signature/{signer}', [BookletOpeningController::class, 'sign'])->name('sign');
            Route::post('papier/{signer}', [BookletOpeningController::class, 'paper'])->name('paper');
            Route::delete('erreur/{openingNote}', [BookletOpeningController::class, 'noteDone'])->name('note');
            Route::post('visa', [BookletOpeningController::class, 'visa'])->middleware('throttle:admissions-booklet')->name('visa');
            Route::get('document/{openingPart}', [BookletOpeningController::class, 'document'])->name('document');
            Route::get('archive/{archive}', [BookletOpeningController::class, 'archive'])->name('archive');
        });
        // Placement part: the PDF, the links to the trainee and the tutor, « Signé sur papier ».
        Route::get('{dossierId}/{personId}/stage.pdf', [FollowUpBookletController::class, 'placementPdf'])->name('placement.pdf');
        Route::post('{dossierId}/{personId}/stages/{periodId}/envoyer/{signer}', [FollowUpBookletController::class, 'placementSend'])
            ->whereUuid('periodId')->where('signer', 'trainee|tutor')->middleware('throttle:positioning-send')->name('placement.send');
        Route::post('{dossierId}/{personId}/stages/{periodId}/papier/{signer}', [FollowUpBookletController::class, 'placementPaper'])
            ->whereUuid('periodId')->where('signer', 'trainee|tutor')->name('placement.paper');
    });

// Public page of a follow-up booklet link (trainee, tutor; no account): livret-suivi/{token}, and livret/{token}
// (the address of the apprenticeship booklet's monthly links, kept): any valid link opens by both.
Route::prefix(FollowUpLinks::PUBLIC_PATH)->name('follow-up-booklet.public.')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::get('{token}', [PublicFollowUpBookletController::class, 'show'])->middleware('throttle:follow-up-booklet-public')->name('show');
    Route::post('{token}/save', [PublicFollowUpBookletController::class, 'save'])->middleware('throttle:follow-up-booklet-public')->name('save');
    Route::post('{token}/code', [PublicFollowUpBookletController::class, 'code'])->middleware('throttle:follow-up-booklet-public-post')->name('code');
    Route::post('{token}/sign', [PublicFollowUpBookletController::class, 'sign'])->middleware('throttle:follow-up-booklet-public-post')->name('sign');
});
// Public page of a signer of the opening of the booklet.
Route::prefix(OpeningMail::PUBLIC_PATH)->name('booklet-opening.public.')->where(['token' => '[A-Za-z0-9]{40}', 'openingPart' => '[A-Za-z0-9-]{1,64}'])->group(function () {
    Route::get('{token}', [PublicOpeningController::class, 'show'])->middleware('throttle:follow-up-booklet-public')->name('show');
    Route::get('{token}/document/{openingPart}', [PublicOpeningController::class, 'document'])->middleware('throttle:follow-up-booklet-public')->name('document');
    Route::post('{token}/erreur', [PublicOpeningController::class, 'note'])->middleware('throttle:follow-up-booklet-public-post')->name('note');
    Route::post('{token}/code', [PublicOpeningController::class, 'code'])->middleware('throttle:follow-up-booklet-public-post')->name('code');
    Route::post('{token}/sign', [PublicOpeningController::class, 'sign'])->middleware('throttle:follow-up-booklet-public-post')->name('sign');
});
Route::prefix(FollowUpLinks::COMPANY_PATH)->name('booklet.public.')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::get('{token}', [PublicFollowUpBookletController::class, 'show'])->middleware('throttle:booklet-public')->name('show');
    Route::post('{token}/save', [PublicFollowUpBookletController::class, 'save'])->middleware('throttle:booklet-public')->name('save');
    Route::post('{token}/code', [PublicFollowUpBookletController::class, 'code'])->middleware('throttle:booklet-public-post')->name('code');
    Route::post('{token}/sign', [PublicFollowUpBookletController::class, 'sign'])->middleware('throttle:booklet-public-post')->name('sign');
});
