<?php

namespace App\Modules\Sessions\Gdpr;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The fiches of the CRM the module points to (ids only, never their
 * tables), declared to the CRM through Crm\Public\FicheLinks:
 *  - an entreprise: entreprise of a session (intra / individuel),
 *    contractant of a dossier, funder, host of a trainee's placement;
 *  - a person: trainee (enrolments), contractant (particulier) or contact of
 *    a dossier, funder, trainer, tutor of a trainee's placement.
 * Trashed sessions and dossiers count: they can come back.
 */
final class FicheReferences
{
    public const TWO_TRAINERS = 'Ces deux personnes sont formateurs : supprimez l\'une des deux fiches formateur avant de les fusionner.';

    public const SAME_SESSION = 'Ces deux personnes sont inscrites à la même session (:session) : annulez l\'une des deux inscriptions avant de les fusionner.';

    /**
     * @var array<'organisation'|'person', array<string, list<string>>> table => columns
     */
    private const COLUMNS = [
        'organisation' => [
            'training_sessions' => ['organisation_id'],
            'dossiers' => ['account_organisation_id'],
            'fundings' => ['funder_organisation_id'],
            'placement_period_hosts' => ['organisation_id'],
        ],
        'person' => [
            'enrolments' => ['person_id'],
            'dossiers' => ['account_person_id', 'contact_person_id'],
            'fundings' => ['funder_person_id'],
            'trainers' => ['person_id'],
            'placement_period_hosts' => ['tutor_person_id'],
            // No unique key: a merge simply repoints the company visits.
            'follow_up_visits' => ['person_id', 'tutor_person_id'],
        ],
    ];

    /** Linked data whose merge needs its own rule (unique keys): BookletMerge. */
    private const BOOKLET_TABLES = ['follow_up_pages', 'follow_up_evaluations', 'follow_up_booklets', 'follow_up_commitments', 'seance_observations'];

    /**
     * Whether a session, a dossier, an enrolment or a funding names the
     * fiche (an import undo then keeps it).
     */
    public static function linked(string $type, string $id): bool
    {
        foreach (self::COLUMNS[$type] ?? [] as $table => $columns) {
            $query = DB::table($table)->where(function ($q) use ($columns, $id): void {
                foreach ($columns as $column) {
                    $q->orWhere($column, $id);
                }
            });
            if ($query->exists()) {
                return true;
            }
        }

        if ($type === 'person') {
            foreach (self::BOOKLET_TABLES as $table) {
                if (DB::table($table)->where('person_id', $id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Merge of two fiches (in the merge transaction): every reference to the
     * absorbed fiche goes to the kept one. Two people enrolled (not
     * cancelled) on the same session would make one trainee enrolled twice:
     * the merge is refused, nothing is written.
     *
     * @throws ValidationException
     */
    public static function merge(string $type, string $keepId, string $dropId): void
    {
        if ($type === 'person') {
            $twice = DB::table('enrolments as dropped')
                ->join('enrolments as kept', 'kept.training_session_id', '=', 'dropped.training_session_id')
                ->join('training_sessions as s', 's.id', '=', 'dropped.training_session_id')
                ->where('dropped.person_id', $dropId)->where('kept.person_id', $keepId)
                ->where('dropped.status', '<>', 'cancelled')->where('kept.status', '<>', 'cancelled')
                ->value('s.number');
            if (is_string($twice)) {
                throw ValidationException::withMessages(['drop' => str_replace(':session', $twice, self::SAME_SESSION)]);
            }
            // A person is trainer once (trainers out of the trash).
            if (DB::table('trainers')->whereNull('deleted_at')->where('person_id', $dropId)->exists()
                && DB::table('trainers')->whereNull('deleted_at')->where('person_id', $keepId)->exists()) {
                throw ValidationException::withMessages(['drop' => self::TWO_TRAINERS]);
            }
        }

        if ($type === 'person') {
            BookletMerge::merge($keepId, $dropId);
        }

        $now = now();
        foreach (self::COLUMNS[$type] ?? [] as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->where($column, $dropId)->update([$column => $keepId, 'updated_at' => $now]);
            }
        }
    }
}
