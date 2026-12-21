<?php

use App\Modules\Admissions\AdmissionsServiceProvider;
use App\Modules\Api\ApiServiceProvider;
use App\Modules\Catalogue\CatalogueServiceProvider;
use App\Modules\Connectors\ConnectorsServiceProvider;
use App\Modules\Core\Access\AccessServiceProvider;
use App\Modules\Core\Audit\AuditServiceProvider;
use App\Modules\Core\Guide\GuideServiceProvider;
use App\Modules\Core\Mail\MailServiceProvider;
use App\Modules\Core\Tenancy\TenancyServiceProvider;
use App\Modules\Core\Users\UsersServiceProvider;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Documents\DocumentsServiceProvider;
use App\Modules\Finance\FinanceServiceProvider;
use App\Modules\Marches\MarchesServiceProvider;
use App\Modules\Opco\OpcoServiceProvider;
use App\Modules\Qualite\QualiteServiceProvider;
use App\Modules\Questionnaires\QuestionnairesServiceProvider;
use App\Modules\Sessions\SessionsServiceProvider;
use App\Modules\Telephonie\TelephonieServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\RateLimitServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    RateLimitServiceProvider::class,
    GuideServiceProvider::class,
    TenancyServiceProvider::class,
    UsersServiceProvider::class,
    AccessServiceProvider::class,
    AuditServiceProvider::class,
    MailServiceProvider::class,
    ConnectorsServiceProvider::class,
    ApiServiceProvider::class,
    CrmServiceProvider::class,
    CatalogueServiceProvider::class,
    SessionsServiceProvider::class,
    FinanceServiceProvider::class,
    AdmissionsServiceProvider::class,
    QualiteServiceProvider::class,
    DocumentsServiceProvider::class,
    QuestionnairesServiceProvider::class,
    MarchesServiceProvider::class,
    OpcoServiceProvider::class,
    TelephonieServiceProvider::class,
];
