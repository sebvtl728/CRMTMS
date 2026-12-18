<?php

namespace App\Modules\Opco\Todo;

use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Opco\OpcoRights;

/** What the module Opco declares to « À traiter » (group « Apprentissage OPCO »). */
final class OpcoTodo
{
    public const GROUP = 'Apprentissage OPCO';

    public static function register(): void
    {
        TodoSources::register('opco.to_link', self::GROUP, 'Dossiers OPCO à relier', OpcoRights::DOSSIERS_UPDATE,
            fn (User $u): int => count(OpcoWorklist::fundingsToLink($u)) + count(OpcoWorklist::unknownDossiers()),
            fn (User $u): string => '/opco/a-relier');
        TodoSources::register('opco.open_instalments', self::GROUP, 'Échéances OPCO ouvertes non facturées', OpcoRights::INVOICES_MANAGE,
            fn (User $u): int => count(OpcoWorklist::openInstalments($u)),
            fn (User $u): string => '/opco/a-relier?echeances=1');
        TodoSources::register('opco.invoice_issues', self::GROUP, 'Factures OPCO bloquées, refusées, relancées ou en écart de règlement', OpcoRights::INVOICES_MANAGE,
            fn (User $u): int => OpcoWorklist::invoiceIssues($u),
            fn (User $u): string => '/finance/invoices');
        TodoSources::register('opco.dossier_issues', self::GROUP, 'Dossiers OPCO refusés, annulés ou rompus', OpcoRights::DOSSIERS_VIEW,
            fn (User $u): int => OpcoWorklist::dossierIssues($u),
            fn (User $u): string => '/dossiers');
        TodoSources::register('opco.configuration', self::GROUP, 'Connexion OPCO à vérifier (clé CFA expirant sous 30 jours ou refusée)', CorePermissions::CONNECTORS_MANAGE,
            fn (User $u): int => OpcoWorklist::configurationIssues(),
            fn (User $u): string => '/admin/connectors');
    }
}
