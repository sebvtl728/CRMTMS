<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Replays the migration of the cancellation on the owner connection, in a
 * transaction always rolled back: which refused quotes may be requalified.
 */
it('flags the quotes already refused, not those replaced by a new version, and seeds the reasons', function () {
    $previous = DB::getDefaultConnection();
    $owner = DB::connection('pgsql_owner');
    $owner->beginTransaction();
    DB::setDefaultConnection('pgsql_owner');
    try {
        $migration = require database_path('migrations/2027_03_01_000001_add_cancellation_to_quotes.php');
        $migration->down();
        expect(Schema::hasColumn('quotes', 'cancellable_refusal'))->toBeFalse();

        // Only the quotes matter here: their accounts are not created.
        foreach (['company_id', 'opportunity_id', 'organisation_id'] as $column) {
            $owner->statement("alter table quotes drop constraint quotes_{$column}_foreign");
        }
        $tenant = (string) Str::uuid7();
        $owner->table('tenants')->insert(['id' => $tenant, 'name' => 'Organisme de migration', 'slug' => 'migration-'.Str::lower(Str::random(8))]);
        $owner->statement("select set_config('app.tenant_id', ?, true)", [$tenant]);
        $quote = function (string $number, string $status, ?string $replacedBy = null) use ($owner, $tenant): string {
            $id = (string) Str::uuid7();
            $owner->table('quotes')->insert([
                'id' => $id, 'tenant_id' => $tenant, 'number' => $number, 'status' => $status, 'replaced_by_id' => $replacedBy,
                'company_id' => (string) Str::uuid7(), 'opportunity_id' => (string) Str::uuid7(), 'organisation_id' => (string) Str::uuid7(),
                'issued_on' => '2026-11-01', 'valid_until' => '2026-12-01',
            ]);

            return $id;
        };
        $sent = $quote('M-1', 'sent');
        $quote('M-2', 'refused');
        $quote('M-3', 'refused', $sent);

        $migration->up();

        expect($owner->table('quotes')->where('cancellable_refusal', true)->pluck('number')->all())->toBe(['M-2'])
            ->and($owner->table('reference_items')->where('list', 'quote_cancel_reason')->orderBy('position')->pluck('label')->all())
            ->toBe(['Erreur de saisie', 'Doublon', 'Projet reporté', 'Formation annulée', 'Remplacé par un autre devis', 'Autre']);
    } finally {
        DB::setDefaultConnection($previous);
        $owner->rollBack();
    }
});
