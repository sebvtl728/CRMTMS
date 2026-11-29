<?php

use Illuminate\Support\Facades\DB;

function dbTenantSetting(): ?string
{
    return DB::selectOne("select current_setting('app.tenant_id', true) as v")->v;
}
