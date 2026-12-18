<?php

namespace App\Modules\Opco;

/** The rights the module Opco relies on (it declares none of its own). */
final class OpcoRights
{
    public const DOSSIERS_VIEW = 'sessions.dossiers.view';

    public const DOSSIERS_UPDATE = 'sessions.dossiers.update';

    public const INVOICES_VIEW = 'finance.invoices.view';

    public const INVOICES_MANAGE = 'finance.invoices.manage';
}
