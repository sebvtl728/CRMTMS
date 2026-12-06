<?php

namespace App\Modules\Crm\Trash;

use App\Modules\Core\Trash\TrashQuery;
use App\Modules\Core\Trash\TrashRow;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Timeline\Attachment;
use App\Modules\Crm\Timeline\Note;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The CRM's types in the administrator's trash (spec 2026-12-06 § 6.3).
 * Merged fiches and anonymised people are never listed. Only notes and
 * attachments (leaves) are deleted for good after 12 months.
 */
final class CrmTrash
{
    public static function register(): void
    {
        $restorer = fn () => app(CrmRestorer::class);

        TrashSources::register(new TrashSource('crm.organisation', 'Entreprise', (new Organisation)->getMorphClass(),
            self::organisations(...), fn (string $id) => $restorer()->organisation($id)));
        TrashSources::register(new TrashSource('crm.person', 'Personne', (new Person)->getMorphClass(),
            self::people(...), fn (string $id) => $restorer()->person($id)));
        TrashSources::register(new TrashSource('crm.affiliation', 'Rattachement', (new Affiliation)->getMorphClass(),
            self::affiliations(...), fn (string $id) => $restorer()->affiliation($id)));
        TrashSources::register(new TrashSource('crm.opportunity', 'Opportunité', (new Opportunity)->getMorphClass(),
            self::opportunities(...), fn (string $id) => $restorer()->opportunity($id)));
        TrashSources::register(new TrashSource('crm.quote', 'Devis', (new Quote)->getMorphClass(),
            self::quotes(...), fn (string $id) => $restorer()->quote($id)));
        TrashSources::register(new TrashSource('crm.activity', 'Action commerciale', (new Activity)->getMorphClass(),
            self::activities(...), fn (string $id) => $restorer()->activity($id)));
        TrashSources::register(new TrashSource('crm.note', 'Note', (new Note)->getMorphClass(),
            self::notes(...), fn (string $id) => $restorer()->note($id), CrmRestorer::purgeNotes(...)));
        TrashSources::register(new TrashSource('crm.attachment', 'Pièce jointe', (new Attachment)->getMorphClass(),
            self::attachments(...), fn (string $id) => $restorer()->attachment($id), CrmRestorer::purgeAttachments(...)));
    }

    /** @return list<TrashRow> */
    private static function organisations(TrashQuery $q): array
    {
        $rows = $q->apply(Organisation::query()->whereNull('merged_into_id')
            ->when($q->search, fn (Builder $b, string $s) => $b->where('name', 'ilike', self::like($s))))->get();
        $links = self::trashedLinks('organisation_id', $rows->all());

        return $rows->map(fn (Organisation $o) => new TrashRow($o->id, $o->name, self::at($o->deleted_at),
            self::linksDetail($links[$o->id] ?? 0), route('crm.organisations.show', $o->id)))->all();
    }

    /** @return list<TrashRow> */
    private static function people(TrashQuery $q): array
    {
        $rows = $q->apply(Person::query()->whereNull('merged_into_id')->whereNull('anonymised_at')
            ->when($q->search, fn (Builder $b, string $s) => $b->where(fn (Builder $w) => $w->where('last_name', 'ilike', self::like($s))->orWhere('first_name', 'ilike', self::like($s)))))->get();
        $links = self::trashedLinks('person_id', $rows->all());

        return $rows->map(fn (Person $p) => new TrashRow($p->id, $p->fullName(), self::at($p->deleted_at),
            self::linksDetail($links[$p->id] ?? 0), route('crm.people.show', $p->id)))->all();
    }

    /**
     * Links deleted on their own: both fiches are live (those trashed with a fiche come back with it).
     *
     * @return list<TrashRow>
     */
    private static function affiliations(TrashQuery $q): array
    {
        return $q->apply(Affiliation::query()->with(['person', 'organisation'])
            ->whereHas('person')->whereHas('organisation')
            ->when($q->search, fn (Builder $b, string $s) => $b->where(fn (Builder $w) => $w
                ->whereIn('person_id', app(Fiches::class)->personIdsNamed($s))
                ->orWhereHas('organisation', fn (Builder $o) => $o->where('name', 'ilike', self::like($s))))))->get()
            ->map(fn (Affiliation $a) => new TrashRow($a->id, $a->person->fullName().' – '.$a->organisation->name, self::at($a->deleted_at)))->all();
    }

    /** @return list<TrashRow> */
    private static function opportunities(TrashQuery $q): array
    {
        return $q->apply(Opportunity::query()->when($q->search, fn (Builder $b, string $s) => $b->where('title', 'ilike', self::like($s))))->get()
            ->map(fn (Opportunity $o) => new TrashRow($o->id, $o->title, self::at($o->deleted_at)))->all();
    }

    /** @return list<TrashRow> */
    private static function quotes(TrashQuery $q): array
    {
        return $q->apply(Quote::query()->when($q->search, fn (Builder $b, string $s) => $b->where('number', 'ilike', self::like($s))))->get()
            ->map(fn (Quote $d) => new TrashRow($d->id, 'Devis '.$d->number, self::at($d->deleted_at)))->all();
    }

    /** @return list<TrashRow> */
    private static function activities(TrashQuery $q): array
    {
        return $q->apply(Activity::query()->when($q->search, fn (Builder $b, string $s) => $b->where('subject', 'ilike', self::like($s))))->get()
            ->map(fn (Activity $a) => new TrashRow($a->id, $a->subject, self::at($a->deleted_at),
                $a->happened_at?->setTimezone(config('app.timezone'))->format('d/m/Y H:i')))->all();
    }

    /** @return list<TrashRow> */
    private static function notes(TrashQuery $q): array
    {
        return $q->apply(Note::query()->with('notable')->when($q->search, fn (Builder $b, string $s) => $b->where(fn (Builder $w) => $w
            ->where('body', 'ilike', self::like($s))
            ->orWhere(fn (Builder $p) => $p->where('notable_type', (new Person)->getMorphClass())->whereIn('notable_id', app(Fiches::class)->personIdsNamed($s)))
            ->orWhere(fn (Builder $o) => $o->where('notable_type', (new Organisation)->getMorphClass())
                ->whereIn('notable_id', Organisation::withTrashed()->where('name', 'ilike', self::like($s))->select('id'))))))->get()
            ->map(fn (Note $n) => new TrashRow($n->id, Str::limit($n->body, 60), self::at($n->deleted_at), self::ficheLabel($n->notable)))->all();
    }

    /** @return list<TrashRow> */
    private static function attachments(TrashQuery $q): array
    {
        return $q->apply(Attachment::query()->with('notable')->when($q->search, fn (Builder $b, string $s) => $b->where('original_name', 'ilike', self::like($s))))->get()
            ->map(fn (Attachment $a) => new TrashRow($a->id, $a->original_name, self::at($a->deleted_at),
                $a->file_deleted_at !== null ? 'Fichier effacé : non restaurable' : self::ficheLabel($a->notable)))->all();
    }

    /**
     * Links trashed together with each fiche (same second or later, the rule of Affiliation::cascadeRestore).
     *
     * @param  'organisation_id'|'person_id'  $column
     * @param  list<Organisation|Person>  $fiches
     * @return array<string, int>
     */
    private static function trashedLinks(string $column, array $fiches): array
    {
        $counts = [];
        if ($fiches === []) {
            return $counts;
        }
        $ids = array_map(fn ($f) => $f->id, $fiches);
        $deletedAt = [];
        foreach ($fiches as $f) {
            $deletedAt[$f->id] = $f->deleted_at;
        }
        foreach (Affiliation::onlyTrashed()->whereIn($column, $ids)->get([$column, 'deleted_at']) as $link) {
            $owner = (string) $link->getAttribute($column);
            $at = $deletedAt[$owner] ?? null;
            if ($at !== null && $link->deleted_at !== null && $link->deleted_at->greaterThanOrEqualTo($at->copy()->startOfSecond())) {
                $counts[$owner] = ($counts[$owner] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private static function linksDetail(int $count): ?string
    {
        return match (true) {
            $count === 0 => null,
            $count === 1 => 'avec 1 rattachement',
            default => "avec {$count} rattachements",
        };
    }

    private static function ficheLabel(mixed $fiche): ?string
    {
        return match (true) {
            $fiche instanceof Organisation => $fiche->name,
            $fiche instanceof Person => $fiche->fullName(),
            default => null,
        };
    }

    private static function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    private static function at(mixed $deletedAt): CarbonImmutable
    {
        return CarbonImmutable::parse($deletedAt);
    }
}
