<?php

use App\Modules\Admissions\Alternance\AlternanceController;
use App\Modules\Admissions\Alternance\AlternanceConventionController;
use App\Modules\Admissions\Alternance\StudentCardController;
use App\Modules\Admissions\ApiReceptions\ReceptionController;
use App\Modules\Admissions\Booklet\BookletController;
use App\Modules\Admissions\Booklet\DispensesController;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Candidatures\CandidatureFileController;
use App\Modules\Admissions\Candidatures\CandidatureStatusController;
use App\Modules\Admissions\Candidatures\DossierCreationController;
use App\Modules\Admissions\Candidatures\LookupController;
use App\Modules\Admissions\Cerfa\CerfaSheetController;
use App\Modules\Admissions\InfoMeetings\EntryReviewController;
use App\Modules\Admissions\InfoMeetings\IdScan\IdScanController;
use App\Modules\Admissions\InfoMeetings\IdScan\PublicIdScanController;
use App\Modules\Admissions\InfoMeetings\InfoMeetingController;
use App\Modules\Admissions\InfoMeetings\InfoMeetingDasController;
use App\Modules\Admissions\InfoMeetings\InfoMeetingInvitationController;
use App\Modules\Admissions\InfoMeetings\InfoMeetingLinkController;
use App\Modules\Admissions\InfoMeetings\PublicInfoMeetingController;
use App\Modules\Admissions\OnlineTests\OnlinePassage;
use App\Modules\Admissions\OnlineTests\OnlineReviewController;
use App\Modules\Admissions\OnlineTests\OnlineTestController;
use App\Modules\Admissions\Positioning\PositioningController;
use App\Modules\Admissions\Positioning\PositioningUploadController;
use Illuminate\Support\Facades\Route;

/*
 * Module Admissions: candidatures (scoped rights admissions.candidatures.*,
 * AdmissionsVisibility; the route binding answers 404 outside the view scope)
 * and the custom fields of the organisme (settings.custom_fields).
 */
Route::middleware(['auth'])->prefix('admissions/candidatures')->name('admissions.candidatures.')->group(function () {
    Route::get('/', [CandidatureController::class, 'index'])->middleware('can:admissions.candidatures.view')->name('index');
    Route::get('export', [CandidatureController::class, 'export'])->middleware(['can:admissions.candidatures.view', 'can:crm.export', 'throttle:crm-export'])->name('export');
    Route::get('lookup/organisations', [LookupController::class, 'organisations'])->middleware(['can:admissions.candidatures.update', 'throttle:sessions-trainees'])->name('lookup.organisations');
    Route::get('lookup/people', [LookupController::class, 'people'])->middleware(['can:admissions.candidatures.update', 'throttle:sessions-trainees'])->name('lookup.people');
    Route::post('people', [LookupController::class, 'storePerson'])->middleware(['can:admissions.candidatures.update', 'throttle:sessions-trainees'])->name('people.store');
    Route::get('create', [CandidatureController::class, 'create'])->middleware('can:admissions.candidatures.update')->name('create');
    Route::post('/', [CandidatureController::class, 'store'])->middleware('can:admissions.candidatures.update')->name('store');
    Route::get('{candidature}', [CandidatureController::class, 'show'])->middleware('can:admissions.candidatures.view')->name('show');
    Route::put('{candidature}', [CandidatureController::class, 'update'])->middleware('can:admissions.candidatures.update')->name('update');
    Route::post('{candidature}/status', CandidatureStatusController::class)->middleware('can:admissions.candidatures.update')->name('status');
    Route::post('{candidature}/files', [CandidatureFileController::class, 'store'])->middleware('can:admissions.candidatures.update')->name('files.store');
    Route::get('{candidature}/files/{file}', [CandidatureFileController::class, 'show'])->middleware('can:admissions.candidatures.view')->name('files.show');
    Route::delete('{candidature}/files/{file}', [CandidatureFileController::class, 'destroy'])->middleware('can:admissions.candidatures.update')->name('files.destroy');
    Route::get('{candidature}/online-attempts/{attempt}/pdf', [OnlineReviewController::class, 'pdf'])->middleware('can:admissions.candidatures.view')->name('online.pdf');
    Route::put('{candidature}/online-attempts/{attempt}/grades', [OnlineReviewController::class, 'grade'])->middleware('can:admissions.positioning.manage')->name('online.grade');
    Route::post('{candidature}/positioning/link', [PositioningController::class, 'link'])->middleware(['can:admissions.positioning.manage', 'throttle:positioning-send'])->name('positioning.link');
    Route::post('{candidature}/positioning/send', [PositioningController::class, 'send'])->middleware(['can:admissions.positioning.manage', 'throttle:positioning-send'])->name('positioning.send');
    Route::put('{candidature}/alternance', [AlternanceController::class, 'update'])->middleware('can:admissions.candidatures.update')->name('alternance.update');
    Route::get('{candidature}/livret.pdf', [BookletController::class, 'show'])->middleware(['can:admissions.candidatures.view', 'throttle:admissions-booklet'])->name('booklet');
    Route::get('{candidature}/convention-alternance.pdf', [AlternanceConventionController::class, 'show'])->middleware(['can:admissions.candidatures.view', 'throttle:admissions-booklet'])->name('alternance-convention');
    Route::get('{candidature}/carte-etudiant.pdf', [StudentCardController::class, 'show'])->middleware(['can:admissions.candidatures.view', 'throttle:admissions-booklet'])->name('student-card');
    Route::post('{candidature}/carte-etudiant/signature', [StudentCardController::class, 'sign'])->middleware('can:admissions.candidatures.update')->name('student-card.sign');
    Route::get('{candidature}/cerfa.pdf', [CerfaSheetController::class, 'show'])->middleware(['can:admissions.candidatures.view', 'throttle:admissions-booklet'])->name('cerfa');
    Route::put('{candidature}/dispenses', [DispensesController::class, 'update'])->middleware('can:admissions.candidatures.update')->name('dispenses.update');
    Route::delete('{candidature}/alternance', [AlternanceController::class, 'destroy'])->middleware('can:admissions.candidatures.update')->name('alternance.destroy');
    Route::get('{candidature}/dossier/defaults', [DossierCreationController::class, 'defaults'])->middleware('can:admissions.candidatures.update')->name('dossier.defaults');
    Route::post('{candidature}/dossier', [DossierCreationController::class, 'store'])->middleware('can:admissions.candidatures.update')->name('dossier.store');
    Route::delete('{candidature}', [CandidatureController::class, 'destroy'])->middleware('can:admissions.candidatures.delete')->name('destroy');
    Route::post('{candidature}/restore', [CandidatureController::class, 'restore'])->middleware('can:admissions.candidatures.delete')->name('restore');
});

// The former screens of the apprenticeship booklet: redirected to Formation › Livrets (404 out of the scope).
Route::middleware(['auth', 'can:sessions.booklets.manage'])->prefix('admissions/livret')->name('admissions.booklet.')->group(function () {
    Route::get('/', [BookletController::class, 'redirectIndex'])->name('index');
    Route::get('{bookletCandidature}', [BookletController::class, 'redirectShow'])->name('show');
    Route::get('{bookletCandidature}/livret.pdf', [BookletController::class, 'redirectPdf'])->name('pdf');
});

// The former settings of the booklet: now its templates (Formation › Modèles de livret).
Route::redirect('admin/livret-apprentissage', '/livrets/modeles')->middleware(['auth', 'can:admissions.settings'])->name('admin.booklet.edit');

// The candidate's personal link to a positioning test (no account): the host
// gives the organisme, the token the sending; any invalid link, the same page.
Route::middleware('throttle:positioning-test')->prefix('test-positionnement')->name('positioning.')->group(function () {
    Route::get('{token}', [PositioningUploadController::class, 'show'])->where('token', '[0-9a-f]{64}')->name('show');
    Route::get('{token}/tests/{version}', [PositioningUploadController::class, 'download'])->where('token', '[0-9a-f]{64}')->name('download');
    Route::post('{token}', [PositioningUploadController::class, 'store'])->middleware('throttle:positioning-upload')->where('token', '[0-9a-f]{64}')->name('store');
    // Online test: start, answers saved as typed, traces, submission.
    Route::post('{token}/start', [OnlinePassage::class, 'start'])->where('token', '[0-9a-f]{64}')->name('online.start');
    Route::put('{token}/answers', [OnlinePassage::class, 'answers'])->where('token', '[0-9a-f]{64}')->name('online.answers');
    Route::post('{token}/events', [OnlinePassage::class, 'event'])->where('token', '[0-9a-f]{64}')->name('online.events');
    Route::post('{token}/submit', [OnlinePassage::class, 'submit'])->where('token', '[0-9a-f]{64}')->name('online.submit');
});

// Online positioning tests (as the library: catalogue.manage).
Route::middleware(['auth', 'can:catalogue.manage'])->prefix('admissions/online-tests')->name('admissions.online-tests.')->group(function () {
    Route::get('/', [OnlineTestController::class, 'index'])->name('index');
    Route::post('/', [OnlineTestController::class, 'store'])->name('store');
    Route::post('from-pdf', [OnlineTestController::class, 'fromPdf'])->middleware('throttle:ai')->name('from-pdf');
    Route::get('{test}/edit', [OnlineTestController::class, 'edit'])->name('edit');
    Route::put('{test}', [OnlineTestController::class, 'update'])->name('update');
    Route::post('{test}/publish', [OnlineTestController::class, 'publish'])->name('publish');
    Route::get('{test}/versions/{version}', [OnlineTestController::class, 'version'])->name('versions.show');
    Route::post('{test}/versions/{version}/restore', [OnlineTestController::class, 'restore'])->name('versions.restore');
    Route::delete('{test}', [OnlineTestController::class, 'destroy'])->name('destroy');
});

// What the external API received (« Reçues par l'API »): scoped by the training's DAS, 404 outside.
Route::middleware(['auth', 'can:admissions.api_receptions.review'])->prefix('admissions/recues-api')->name('admissions.api-receptions.')->group(function () {
    Route::get('/', [ReceptionController::class, 'index'])->name('index');
    Route::post('validate-all', [ReceptionController::class, 'validateAll'])->name('validate-all');
    Route::get('{reception}', [ReceptionController::class, 'preview'])->name('show');
    Route::get('{reception}/preview', [ReceptionController::class, 'preview'])->name('preview');
    Route::post('{reception}/validate', [ReceptionController::class, 'approve'])->name('validate');
    Route::post('{reception}/discard', [ReceptionController::class, 'discard'])->name('discard');
});

// Information meetings (« infos collectives »): their own rights (admissions.info_meetings.*, id_scan), 404 outside the view scope.
Route::middleware(['auth'])->prefix('admissions/infos-collectives')->name('admissions.info-meetings.')->group(function () {
    Route::get('/', [InfoMeetingController::class, 'index'])->middleware('can:admissions.info_meetings.view')->name('index');
    Route::post('das/{das}', [InfoMeetingDasController::class, 'update'])->middleware('can:admissions.info_meetings.activate')->whereUuid('das')->name('das.update');
    Route::get('create', [InfoMeetingController::class, 'create'])->middleware('can:admissions.info_meetings.manage')->name('create');
    Route::post('/', [InfoMeetingController::class, 'store'])->middleware('can:admissions.info_meetings.manage')->name('store');
    Route::get('{infoMeeting}', [InfoMeetingController::class, 'show'])->middleware('can:admissions.info_meetings.view')->name('show');
    Route::get('{infoMeeting}/edit', [InfoMeetingController::class, 'edit'])->middleware('can:admissions.info_meetings.manage')->name('edit');
    Route::put('{infoMeeting}', [InfoMeetingController::class, 'update'])->middleware('can:admissions.info_meetings.manage')->name('update');
    Route::delete('{infoMeeting}', [InfoMeetingController::class, 'destroy'])->middleware('can:admissions.candidatures.delete')->name('destroy');
    Route::put('{infoMeeting}/registrations/{candidatureId}', [InfoMeetingController::class, 'attendance'])->middleware('can:admissions.info_meetings.manage')->name('registrations.attendance');
    Route::delete('{infoMeeting}/registrations/{candidatureId}', [InfoMeetingController::class, 'unregister'])->middleware('can:admissions.info_meetings.manage')->name('registrations.destroy');
    Route::get('{infoMeeting}/registrations/{candidatureId}/invitation', [InfoMeetingInvitationController::class, 'show'])->middleware('can:admissions.info_meetings.manage')->name('invitations.show');
    Route::post('{infoMeeting}/registrations/{candidatureId}/invitation/email', [InfoMeetingInvitationController::class, 'email'])->middleware('can:admissions.info_meetings.manage')->name('invitations.email');
    Route::post('{infoMeeting}/invitations/email', [InfoMeetingInvitationController::class, 'emailAll'])->middleware('can:admissions.info_meetings.manage')->name('invitations.email-all');
    Route::get('{infoMeeting}/convocations.pdf', [InfoMeetingInvitationController::class, 'convocations'])->middleware('can:admissions.info_meetings.manage')->name('invitations.convocations');
    Route::post('{infoMeeting}/follow-up/tests', [InfoMeetingController::class, 'sendTests'])->middleware('can:admissions.positioning.manage')->name('follow-up.tests');
    Route::post('{infoMeeting}/registrations/{candidatureId}/pathway', [InfoMeetingController::class, 'pathway'])->middleware('can:admissions.info_meetings.manage')->name('registrations.pathway');
    Route::post('{infoMeeting}/registrations/{candidatureId}/move', [InfoMeetingController::class, 'move'])->middleware('can:admissions.info_meetings.manage')->name('registrations.move');
    Route::post('{infoMeeting}/registrations/{candidatureId}/remind', [InfoMeetingController::class, 'remind'])->middleware('can:admissions.info_meetings.manage')->name('registrations.remind');
    Route::post('{infoMeeting}/absents/move', [InfoMeetingController::class, 'moveAbsents'])->middleware('can:admissions.info_meetings.manage')->name('absents.move');
    Route::post('{infoMeeting}/absents/remind', [InfoMeetingController::class, 'remindAbsents'])->middleware('can:admissions.info_meetings.manage')->name('absents.remind');
    Route::post('{infoMeeting}/link', [InfoMeetingLinkController::class, 'store'])->middleware('can:admissions.info_meetings.manage')->name('link.store');
    Route::delete('{infoMeeting}/link', [InfoMeetingLinkController::class, 'destroy'])->middleware('can:admissions.info_meetings.manage')->name('link.destroy');
    Route::post('{infoMeeting}/entries', [EntryReviewController::class, 'store'])->middleware('can:admissions.info_meetings.manage')->name('entries.store');
    Route::post('{infoMeeting}/entries/validate-all', [EntryReviewController::class, 'validateAll'])->middleware('can:admissions.info_meetings.validate')->name('entries.validate-all');
    Route::get('{infoMeeting}/entries/{entry}/preview', [EntryReviewController::class, 'preview'])->middleware('can:admissions.info_meetings.validate')->name('entries.preview');
    Route::post('{infoMeeting}/entries/{entry}/validate', [EntryReviewController::class, 'approve'])->middleware('can:admissions.info_meetings.validate')->name('entries.validate');
    Route::put('{infoMeeting}/entries/{entry}', [EntryReviewController::class, 'update'])->middleware('can:admissions.info_meetings.validate')->name('entries.update');
    Route::post('{infoMeeting}/id-scan', [IdScanController::class, 'store'])->middleware('can:admissions.id_scan')->name('id-scan.store');
    Route::get('{infoMeeting}/id-scan/{token}', [IdScanController::class, 'show'])->middleware('can:admissions.id_scan')->name('id-scan.show');
    Route::delete('{infoMeeting}/id-scan/{token}', [IdScanController::class, 'destroy'])->middleware('can:admissions.id_scan')->name('id-scan.destroy');
    Route::post('{infoMeeting}/entries/{entry}/discard', [EntryReviewController::class, 'discard'])->middleware('can:admissions.info_meetings.validate')->name('entries.discard');
});

// The public form of an information meeting (no account; the host gives the organisme):
// limited per link and address (a room shares one address), the same page for any invalid link.
Route::prefix('info-collective')->name('info-meeting.public.')->group(function () {
    // The personal link of a registered candidate (« Faire remplir sa fiche »).
    Route::get('fiche/{token}', [PublicInfoMeetingController::class, 'showInvitation'])->middleware('throttle:info-meeting-public')->where('token', '[A-Za-z0-9]{40}')->name('invitation.show');
    Route::post('fiche/{token}', [PublicInfoMeetingController::class, 'storeInvitation'])->middleware('throttle:info-meeting-public-post')->where('token', '[A-Za-z0-9]{40}')->name('invitation.store');
    Route::get('{token}', [PublicInfoMeetingController::class, 'show'])->middleware('throttle:info-meeting-public')->where('token', '[A-Za-z0-9]{40}')->name('show');
    Route::post('{token}', [PublicInfoMeetingController::class, 'store'])->middleware('throttle:info-meeting-public-post')->where('token', '[A-Za-z0-9]{40}')->name('store');
});

// The phone page of an identity scan (« Ajouter une personne »; no account, the host gives the
// organisme): limited per link and address, the same page for any invalid link.
Route::prefix('piece-identite')->name('id-scan.public.')->group(function () {
    Route::get('{token}', [PublicIdScanController::class, 'show'])->middleware('throttle:id-scan-public')->where('token', '[A-Za-z0-9]{40}')->name('show');
    Route::post('{token}', [PublicIdScanController::class, 'store'])->middleware('throttle:id-scan-public-post')->where('token', '[A-Za-z0-9]{40}')->name('store');
});
