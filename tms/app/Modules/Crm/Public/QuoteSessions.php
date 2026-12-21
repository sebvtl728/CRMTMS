<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\Users\User;

/**
 * What the quotes need of the training sessions (the session a line is for,
 * its planning joined to the PDF). The Crm does not know the sessions: their
 * module binds its implementation in the container.
 *
 * @phpstan-type QuoteSession array{id: string, number: string, training_id: string, label: string, starts_on: string, ends_on: string, planned: bool, available: bool}
 */
interface QuoteSessions
{
    /**
     * The sessions a line may be for, by training id and in order of date:
     * not over nor cancelled, open to the account, in the viewer's scope.
     *
     * @param  list<string>  $trainingIds
     * @param  ?string  $organisationId  the entreprise of the quote (null: a particulier)
     * @return array<string, list<QuoteSession>>
     */
    public function offered(array $trainingIds, ?string $organisationId, User $viewer): array;

    /**
     * These sessions by id, whatever their state (available: neither
     * cancelled nor in the trash); planned: it has a planning to join.
     *
     * @param  list<string>  $ids
     * @return array<string, QuoteSession>
     */
    public function many(array $ids): array;

    /**
     * The planning of a session as a PDF, null when nothing is planned yet.
     *
     * @param  list<string>  $hiddenModules  titles of the modules never named
     */
    public function planning(string $sessionId, array $hiddenModules = []): ?string;
}
