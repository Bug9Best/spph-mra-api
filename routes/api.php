<?php

use App\Http\Controllers\Api\V1\AuditorController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BackupController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\DuplicateReportController;
use App\Http\Controllers\Api\V1\HaitActionController;
use App\Http\Controllers\Api\V1\HaitController;
use App\Http\Controllers\Api\V1\HaitErrorReportController;
use App\Http\Controllers\Api\V1\HaitIcdAuditController;
use App\Http\Controllers\Api\V1\HaitIpdCaseController;
use App\Http\Controllers\Api\V1\HaitOpdReportController;
use App\Http\Controllers\Api\V1\HaitOpdVisitController;
use App\Http\Controllers\Api\V1\HaitQualityReportController;
use App\Http\Controllers\Api\V1\HaitReportController;
use App\Http\Controllers\Api\V1\HaitReviewController;
use App\Http\Controllers\Api\V1\HaitRoundController;
use App\Http\Controllers\Api\V1\HaitRuleController;
use App\Http\Controllers\Api\V1\HaitRwController;
use App\Http\Controllers\Api\V1\HaitSettingsController;
use App\Http\Controllers\Api\V1\HospitalController;
use App\Http\Controllers\Api\V1\IpdAuditController;
use App\Http\Controllers\Api\V1\MraDashboardController;
use App\Http\Controllers\Api\V1\MraReportController;
use App\Http\Controllers\Api\V1\OpdAuditController;
use App\Http\Controllers\Api\V1\PatientImportController;
use App\Http\Controllers\Api\V1\PsychAuditController;
use App\Http\Controllers\Api\V1\PsychDashboardController;
use App\Http\Controllers\Api\V1\PsychOpdAuditController;
use App\Http\Controllers\Api\V1\PsychReportController;
use App\Http\Controllers\Api\V1\RemarkController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\WardController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => response()->json(['status' => 'ok']));

// The hospital's name and logo: the sign-in page shows them before anyone signs in.
Route::prefix('public')->middleware('throttle:60,1')->group(function () {
    Route::get('hospital', [HospitalController::class, 'brand']);
    Route::get('hospital/logo', [HospitalController::class, 'logo']);
});

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:30,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('password', [AuthController::class, 'changePassword']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    // Master lists are read by the audit forms too; only admins change them.
    Route::get('departments', [DepartmentController::class, 'index']);
    Route::get('wards', [WardController::class, 'index']);
    Route::get('staff/{group}', [StaffController::class, 'index']);
    Route::get('auditors', [AuditorController::class, 'index']);
    Route::get('professions', [AuditorController::class, 'professions']);
    Route::get('remarks/{scope}/topics', [RemarkController::class, 'topics']);
    Route::get('remarks/{scope}', [RemarkController::class, 'index']);

    // MRA IPD audits: every signed-in user records and edits them; deleting is for admins and the recorder.
    Route::prefix('mra/ipd')->controller(IpdAuditController::class)->group(function () {
        Route::get('form-options', 'formOptions');
        Route::get('topics', 'topics');
        Route::get('auditors', 'auditors');
        Route::get('duplicates', 'duplicates');
        Route::get('audits/export', 'export');
        Route::get('audits', 'index');
        Route::post('audits', 'store');
        Route::get('audits/{id}', 'show')->whereNumber('id');
        Route::put('audits/{id}', 'update')->whereNumber('id');
        Route::delete('audits/{id}', 'destroy')->whereNumber('id');
    });

    // MRA OPD audits: the same rights as IPD.
    Route::prefix('mra/opd')->controller(OpdAuditController::class)->group(function () {
        Route::get('form-options', 'formOptions');
        Route::get('topics', 'topics');
        Route::get('auditors', 'auditors');
        Route::get('duplicates', 'duplicates');
        Route::get('audits/export', 'export');
        Route::get('audits', 'index');
        Route::post('audits', 'store');
        Route::get('audits/{id}', 'show')->whereNumber('id');
        Route::put('audits/{id}', 'update')->whereNumber('id');
        Route::delete('audits/{id}', 'destroy')->whereNumber('id');
    });

    // Psych IPD and OPD audits: the same rights as MRA; the menu keeps them hidden for now, as the legacy app does.
    Route::prefix('psych/ipd')->controller(PsychAuditController::class)->group(function () {
        Route::get('form-options', 'formOptions');
        Route::get('audits/export', 'export');
        Route::get('audits', 'index');
        Route::post('audits', 'store');
        Route::get('audits/{id}', 'show')->whereNumber('id');
        Route::put('audits/{id}', 'update')->whereNumber('id');
        Route::delete('audits/{id}', 'destroy')->whereNumber('id');
    });

    Route::get('mra/dashboard', MraDashboardController::class);
    Route::get('psych/dashboard', PsychDashboardController::class);

    Route::prefix('psych/opd')->controller(PsychOpdAuditController::class)->group(function () {
        Route::get('form-options', 'formOptions');
        Route::get('audits/export', 'export');
        Route::get('audits', 'index');
        Route::post('audits', 'store');
        Route::get('audits/{id}', 'show')->whereNumber('id');
        Route::put('audits/{id}', 'update')->whereNumber('id');
        Route::delete('audits/{id}', 'destroy')->whereNumber('id');
    });

    // Psych reports: the IPD criteria and defect reports are the MRA ones on the Psych IPD tables;
    // the auditor and rehab reports are Psych's own, for IPD or OPD.
    Route::prefix('psych/reports/ipd')->controller(MraReportController::class)->group(function () {
        Route::get('criteria', 'criteria')->defaults('module', 'psych-ipd');
        Route::get('issues', 'issues')->defaults('module', 'psych-ipd');
    });
    // HAIT (MOPH 2558 forms A1-A4): open to everyone only when hait_settings switches it on; admins always.
    Route::get('hait/status', [HaitController::class, 'status']);
    // The module switch and targets: admins, whether HAIT is open or not.
    Route::prefix('hait/settings')->middleware('admin')->controller(HaitSettingsController::class)->group(function () {
        Route::get('', 'show');
        Route::put('', 'update');
    });
    // Duplicate records across every audit system (names HN / AN / VN): admins only.
    Route::get('admin/duplicates', [DuplicateReportController::class, 'index'])->middleware('admin');
    Route::prefix('admin/backup')->middleware('admin')->controller(BackupController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('download', 'download');
        Route::get('safety-copies/{name}', 'safetyCopy');
        Route::post('restore', 'restore');
    });
    Route::prefix('admin/imports')->middleware('admin')->controller(PatientImportController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('drafts', 'drafts');
        Route::post('drafts/delete', 'destroyDrafts');
        Route::delete('{id}', 'destroy')->whereNumber('id');
    });
    Route::middleware('hait')->group(function () {
        Route::get('hait/help', [HaitSettingsController::class, 'help']);
        Route::get('hait/icd/hint', [HaitController::class, 'icdHint']);
        Route::get('hait/icd/search', [HaitController::class, 'icdSearch']);
        Route::prefix('hait/icd')->controller(HaitIcdAuditController::class)->group(function () {
            Route::get('form-options', 'formOptions');
            Route::get('audits', 'index');
            Route::post('audits', 'store');
            Route::get('audits/{id}', 'show')->whereNumber('id');
            Route::put('audits/{id}', 'update')->whereNumber('id');
            Route::delete('audits/{id}', 'destroy')->whereNumber('id');
        });
        Route::prefix('hait/ipd')->controller(HaitIpdCaseController::class)->group(function () {
            Route::get('form-options', 'formOptions');
            Route::get('cases/export', 'export');
            Route::get('cases', 'index');
            Route::post('cases', 'store');
            Route::get('cases/{id}', 'show')->whereNumber('id');
            Route::put('cases/{id}', 'update')->whereNumber('id');
            Route::delete('cases/{id}', 'destroy')->whereNumber('id');
        });
        // Rounds and sampling: the population and sample lists name patients, so admins only.
        Route::prefix('hait/rounds')->middleware('admin')->controller(HaitRoundController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show')->whereNumber('id');
            Route::delete('{id}', 'destroy')->whereNumber('id');
            Route::put('{id}/size', 'resize')->whereNumber('id');
            Route::put('{id}/quotas', 'quotas')->whereNumber('id');
            Route::post('{id}/population', 'importPopulation')->whereNumber('id');
            Route::delete('{id}/population', 'deletePopulation')->whereNumber('id');
            Route::post('{id}/draw', 'draw')->whereNumber('id');
            Route::delete('{id}/draw', 'clearDraw')->whereNumber('id');
            Route::put('{id}/status', 'status')->whereNumber('id');
            Route::get('{id}/samples/export', 'exportSamples')->whereNumber('id');
            Route::get('{id}/samples', 'samples')->whereNumber('id');
            Route::put('{id}/samples/{sampleId}', 'sample')->whereNumber(['id', 'sampleId']);
        });
        // Data-center rule checks: the B1 report holds counts only; rules, code batches (HN / AN), runs and cases are for admins.
        Route::prefix('hait/rules')->controller(HaitRuleController::class)->group(function () {
            Route::get('report', 'report');
            Route::middleware('admin')->group(function () {
                Route::get('/', 'rules');
                Route::put('{id}', 'saveRule')->whereNumber('id');
                Route::get('batches/template', 'template');
                Route::get('batches', 'batches');
                Route::post('batches', 'import');
                Route::delete('batches/{id}', 'deleteBatch')->whereNumber('id');
                Route::get('runs', 'runs');
                Route::post('runs', 'startRun');
                Route::delete('runs/{id}', 'deleteRun')->whereNumber('id');
                Route::get('runs/{runId}/rules/{ruleId}/cases', 'cases')->whereNumber(['runId', 'ruleId']);
            });
        });
        // HAIT reports: counts for everyone who may use HAIT; the agreement report lists HN / AN, so admins only.
        Route::prefix('hait/reports')->controller(HaitReportController::class)->group(function () {
            Route::get('options', 'options');
            Route::get('round-progress', 'roundProgress');
            Route::get('round-compare', 'roundCompare');
            Route::get('action-status', 'actionStatus');
            Route::get('agreement', 'agreement')->middleware('admin');
        });
        Route::prefix('hait/reports')->controller(HaitQualityReportController::class)->group(function () {
            Route::get('accuracy', 'accuracy');
            Route::get('clinic-compare', 'clinicCompare');
            Route::get('summary', 'summary');
            Route::put('summary/note', 'saveNote');
            Route::get('exec-summary', 'execSummary');
        });
        Route::prefix('hait/reports')->controller(HaitErrorReportController::class)->group(function () {
            Route::get('pareto', 'pareto');
            Route::get('pairs', 'pairs');
            Route::get('items', 'items');
            Route::get('trend', 'trend');
        });
        Route::prefix('hait/reports')->controller(HaitOpdReportController::class)->group(function () {
            Route::get('opd-dashboard', 'dashboard');
            Route::get('icd-sheet', 'codeSheet');
            Route::get('icd-codes', 'codes');
        });
        // RW reference and the financial-impact estimate (lists AN / HN): admins only.
        Route::prefix('hait/rw')->middleware('admin')->controller(HaitRwController::class)->group(function () {
            Route::get('/', 'show');
            Route::get('template', 'template');
            Route::post('/', 'import');
            Route::delete('/', 'clear');
            Route::put('rate', 'rate');
            Route::get('impact', 'impact');
        });
        // Corrective actions: everyone plans and moves them forward; reopening and deleting are checked as admin-only in the use case.
        Route::prefix('hait/actions')->controller(HaitActionController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('options', 'options');
            Route::post('/', 'store');
            Route::get('{id}', 'show')->whereNumber('id');
            Route::put('{id}', 'update')->whereNumber('id');
            Route::post('{id}/advance', 'advance')->whereNumber('id');
            Route::post('{id}/reopen', 'reopen')->whereNumber('id');
            Route::delete('{id}', 'destroy')->whereNumber('id');
        });
        // Second, blind ICD review: everyone sees the waiting cases and fills the form; the round view names patients, so admins only.
        Route::prefix('hait/reviews')->controller(HaitReviewController::class)->group(function () {
            Route::get('waiting', 'waiting');
            Route::get('cases/{id}', 'show')->whereNumber('id');
            Route::put('cases/{id}', 'update')->whereNumber('id');
            Route::middleware('admin')->group(function () {
                Route::get('/', 'index');
                Route::post('draw', 'draw');
                Route::delete('rounds/{roundId}', 'clear')->whereNumber('roundId');
                Route::put('cases/{id}/reviewer', 'reassign')->whereNumber('id');
            });
        });
        Route::prefix('hait/opd')->controller(HaitOpdVisitController::class)->group(function () {
            Route::get('form-options', 'formOptions');
            Route::get('visits/export', 'export');
            Route::get('visits', 'index');
            Route::post('visits', 'store');
            Route::get('visits/{id}', 'show')->whereNumber('id');
            Route::put('visits/{id}', 'update')->whereNumber('id');
            Route::delete('visits/{id}', 'destroy')->whereNumber('id');
        });
    });

    Route::get('psych/reports/options', [PsychReportController::class, 'options']);
    Route::prefix('psych/reports/{module}')->whereIn('module', ['ipd', 'opd'])->controller(PsychReportController::class)->group(function () {
        Route::get('auditors', 'auditors');
        Route::get('rehab-professions', 'rehabProfessions');
        Route::get('rehab-auditors', 'rehabAuditors');
        Route::get('rehab-detail', 'rehabDetail');
    });

    // MRA reports, for IPD or OPD; the person-level ones are for admins only.
    Route::get('mra/reports/ipd/defects', [MraReportController::class, 'defects']);
    Route::get('mra/reports/departments', [MraReportController::class, 'departments']);
    Route::prefix('mra/reports/opd')->controller(MraReportController::class)->group(function () {
        Route::get('findings', 'findings');
        Route::get('visit-type', 'visitType');
        Route::get('backlog', 'backlog');
    });
    Route::prefix('mra/reports/{module}')->whereIn('module', ['ipd', 'opd'])->controller(MraReportController::class)->group(function () {
        Route::get('options', 'options');
        Route::get('quarterly', 'quarterly');
        Route::get('trend', 'trend');
        Route::get('criteria', 'criteria');
        Route::get('missing-no-na', 'missingNoNa');
        Route::get('issues', 'issues');
        Route::get('items', 'items');
        Route::get('units', 'units');
        Route::get('lead-time', 'leadTime');

        Route::middleware('admin')->group(function () {
            Route::get('doctors', 'doctors');
            Route::get('auditors', 'auditors');
            Route::get('trail', 'trail');
        });
    });

    Route::middleware('admin')->group(function () {
        Route::apiResource('users', UserController::class)->parameters(['users' => 'id'])->except('show');

        Route::get('hospital-settings', [HospitalController::class, 'show']);
        Route::post('hospital-settings', [HospitalController::class, 'update']);

        Route::apiResource('departments', DepartmentController::class)->parameters(['departments' => 'id'])->only('store', 'update', 'destroy');
        Route::apiResource('wards', WardController::class)->parameters(['wards' => 'id'])->only('store', 'update', 'destroy');

        Route::post('staff/{group}', [StaffController::class, 'store']);
        Route::put('staff/{group}/{id}', [StaffController::class, 'update'])->whereNumber('id');
        Route::delete('staff/{group}/{id}', [StaffController::class, 'destroy'])->whereNumber('id');

        Route::apiResource('auditors', AuditorController::class)->parameters(['auditors' => 'id'])->only('store', 'update', 'destroy');
        Route::patch('auditors/{id}/active', [AuditorController::class, 'setActive'])->whereNumber('id');

        Route::post('remarks/{scope}', [RemarkController::class, 'store']);
        Route::put('remarks/{scope}/{id}', [RemarkController::class, 'update'])->whereNumber('id');
        Route::delete('remarks/{scope}/{id}', [RemarkController::class, 'destroy'])->whereNumber('id');
    });
});
