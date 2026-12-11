<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityAccounts;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Visibility\CrmVisibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Opportunities for the other modules (Marchés: the appels d'offres), with
 * the rights and scope of the CRM: read one, create one of a declared kind,
 * turn one into another kind, set its amount, move it to a stage of its list.
 * Stage rules stay those of OpportunityStage (history, outcome, probability).
 *
 * @phpstan-type OpportunitySummary array{id: string, kind: string, title: string, organisation_id: ?string, das_id: ?string, responsible_user_id: ?string, stage_id: string, outcome: ?string, open: bool, amount: ?string}
 */
final class Opportunities
{
    public const NOT_OPEN = 'Seule une opportunité ouverte peut devenir un appel d\'offres.';

    public const ALREADY = 'Cette opportunité est déjà un appel d\'offres.';

    public const HAS_QUOTE = 'Une opportunité avec un devis ne peut pas devenir un appel d\'offres.';

    public function __construct(private readonly OpportunityStage $stages) {}

    /**
     * The opportunity $user reaches with crm.opportunities.view ($write:
     * .update); null when unknown, trashed or out of reach.
     *
     * @return OpportunitySummary|null
     */
    public function find(string $id, User $user, bool $write = false): ?array
    {
        $permission = $write ? Permissions::OPPORTUNITIES_UPDATE : Permissions::OPPORTUNITIES_VIEW;
        if (! Str::isUuid($id) || ! $user->can($permission)) {
            return null;
        }
        $opportunity = CrmVisibility::opportunities(Opportunity::query(), $user, $permission)->with('stage')->find($id);

        return $opportunity === null ? null : self::summary($opportunity);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, OpportunitySummary> by id, out of reach ones left out
     */
    public function findMany(array $ids, User $user): array
    {
        if ($ids === [] || ! $user->can(Permissions::OPPORTUNITIES_VIEW)) {
            return [];
        }

        return CrmVisibility::opportunities(Opportunity::query(), $user)->with('stage')->whereIn('opportunities.id', $ids)->get()
            ->mapWithKeys(fn (Opportunity $o) => [(string) $o->id => self::summary($o)])->all();
    }

    /**
     * For scheduled work and « À traiter » only (no user, no scope): the
     * live opportunities of these ids, trashed ones left out.
     *
     * @param  list<string>  $ids
     * @return array<string, OpportunitySummary> by id
     */
    public function summaries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Opportunity::query()->with('stage')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Opportunity $o) => [(string) $o->id => self::summary($o)])->all();
    }

    /**
     * Creates an opportunity of $kind on an entreprise, at the first open
     * stage of the kind's list.
     *
     * @param  array{title: string, organisation_id: string, das_id?: ?string, responsible_user_id?: ?string, expected_close_on?: ?string}  $attributes
     */
    public function createOfKind(string $kind, array $attributes, User $by): string
    {
        // The creation rules of the CRM form: a visible entreprise, a DAS the user follows, an active responsible.
        $errors = [];
        if (OpportunityAccounts::organisation($attributes['organisation_id'], $by) === null) {
            $errors['organisation_id'] = 'Cette entreprise n\'existe pas ou n\'est plus disponible.';
        }
        $das = $attributes['das_id'] ?? null;
        if ($das === null || $das === '') {
            $errors['das_id'] = 'Choisissez le DAS.';
        } elseif (Scopes::of($by, Permissions::OPPORTUNITIES_UPDATE) === AccessScope::Das && ! in_array($das, CrmVisibility::followedDas($by), true)) {
            $errors['das_id'] = 'Vous ne suivez pas ce DAS.';
        }
        $responsible = $attributes['responsible_user_id'] ?? $by->id;
        if (! User::query()->whereKey($responsible)->whereNull('deactivated_at')->exists()) {
            $errors['responsible_user_id'] = 'Ce responsable n\'existe pas ou est désactivé.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $stage = self::firstOpenStage($kind);

        return (string) $this->stages->create([
            'title' => $attributes['title'],
            'organisation_id' => $attributes['organisation_id'],
            'das_id' => $das,
            'responsible_user_id' => $responsible,
            'expected_close_on' => $attributes['expected_close_on'] ?? null,
            'kind' => $kind,
            'stage_id' => $stage->id,
        ])->getKey();
    }

    /**
     * Turns an open opportunity without quote into $kind, at the first open
     * stage of its list (the change is in the stage history). One way.
     *
     * @throws ValidationException closed or with a quote (key « opportunity »)
     */
    public function convert(string $id, string $kind): void
    {
        DB::transaction(function () use ($id, $kind): void {
            $opportunity = Opportunity::query()->lockForUpdate()->with('stage')->findOrFail($id);
            if ($opportunity->kind !== OpportunityKinds::STANDARD) {
                throw ValidationException::withMessages(['opportunity' => self::ALREADY]);
            }
            if (! self::isOpen($opportunity)) {
                throw ValidationException::withMessages(['opportunity' => self::NOT_OPEN]);
            }
            if (Quote::withTrashed()->where('opportunity_id', $id)->exists()) {
                throw ValidationException::withMessages(['opportunity' => self::HAS_QUOTE]);
            }
            $opportunity->forceFill(['kind' => $kind])->save();
            $this->stages->move($opportunity, self::firstOpenStage($kind), null, null, null);
        });
    }

    /** The amount HT (decimal euros) of the opportunity, its weighted amount following. */
    public function setAmount(string $id, string $amount): void
    {
        $opportunity = Opportunity::query()->findOrFail($id);
        if ($opportunity->amount !== $amount) {
            $opportunity->forceFill(['amount' => $amount])->save();
        }
    }

    /**
     * Moves the opportunity to $stage (of its kind's list), with the loss
     * reason of a lost stage. Nothing when already there.
     */
    public function moveTo(string $id, ReferenceItem $stage, ?string $lossReasonId = null): void
    {
        $opportunity = Opportunity::query()->findOrFail($id);
        if ($opportunity->stage_id !== $stage->getKey()) {
            $this->stages->move($opportunity, $stage, $lossReasonId, null, null);
        }
    }

    private static function firstOpenStage(string $kind): ReferenceItem
    {
        $first = collect(OpportunityStage::options(null, OpportunityKinds::stagesOf($kind)))->first(fn (array $s) => $s['outcome'] === null)
            ?? throw ValidationException::withMessages(['opportunity' => 'Aucune étape ouverte pour ce type d\'opportunité.']);

        return ReferenceItem::query()->findOrFail($first['value']);
    }

    /** Open: neither won nor lost, by its dates or its stage. */
    private static function isOpen(Opportunity $o): bool
    {
        return $o->won_on === null && $o->lost_on === null && ($o->stage === null || OpportunityStage::outcome($o->stage) === null);
    }

    /** @return OpportunitySummary */
    private static function summary(Opportunity $o): array
    {
        return [
            'id' => (string) $o->id,
            'kind' => $o->kind,
            'title' => $o->title,
            'organisation_id' => $o->organisation_id,
            'das_id' => $o->das_id,
            'responsible_user_id' => $o->responsible_user_id,
            'stage_id' => $o->stage_id,
            'outcome' => $o->stage === null ? null : OpportunityStage::outcome($o->stage),
            'open' => self::isOpen($o),
            'amount' => $o->amount,
        ];
    }
}
