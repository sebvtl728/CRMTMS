<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Trash\TrashList;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Activities\Events\ActivityChanged;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Timeline\Attachment;
use App\Modules\Crm\Timeline\Note;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    inTenant();
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->admin = admin(twoFactor: true);
    $this->actingAs($this->admin);
});

/** Restores through the trash page's door (the source of $key). */
function ctRestore(string $key, string $id): ?string
{
    return (TrashSources::get($key)->restore)($id, test()->admin);
}

function ctRefusal(string $key, string $id): string
{
    try {
        ctRestore($key, $id);
    } catch (UserFacingHttpException $e) {
        expect($e->getStatusCode())->toBe(409);

        return $e->getMessage();
    }
    throw new RuntimeException('No refusal.');
}

/** @return list<string> titles of the trash page for $key */
function ctTitles(string $key): array
{
    return array_column(app(TrashList::class)->page($key, null, null, null)['rows'], 'title');
}

function ctOrg(string $name = 'Hôtel du Lac'): Organisation
{
    return Organisation::query()->create(['name' => $name]);
}

function ctNote(Organisation|Person $fiche, string $body = 'Rappeler en janvier pour le plan de formation.'): Note
{
    $note = new Note(['body' => $body]);
    $note->notable()->associate($fiche);
    $note->save();

    return $note;
}

function ctActivity(array $attributes): Activity
{
    return Activity::query()->create(['type_id' => crmItem(ReferenceList::ActionType, 'Appel')->id, 'subject' => 'Appel de suivi', 'done_at' => now(), ...$attributes]);
}

it('lists and restores an entreprise with the links trashed with it', function () {
    $org = ctOrg();
    affiliate(makePerson('Durand'), $org);
    affiliate(makePerson('Martin'), $org);
    $org->delete();

    $row = app(TrashList::class)->page('crm.organisation', null, null, null)['rows'][0];
    expect($row['title'])->toBe('Hôtel du Lac')
        ->and($row['detail'])->toBe('avec 2 rattachements')
        ->and($row['view_url'])->toBe(route('crm.organisations.show', $org->id));

    expect(ctRestore('crm.organisation', $org->id))->toBe(route('crm.organisations.show', $org->id));
    expect(Organisation::query()->find($org->id))->not->toBeNull()
        ->and(Affiliation::query()->where('organisation_id', $org->id)->count())->toBe(2);
});

it('never lists nor restores a merged fiche or an anonymised person', function () {
    $merged = ctOrg('Ancienne');
    $kept = ctOrg('Gardée');
    $merged->forceFill(['merged_into_id' => $kept->id])->save();
    $merged->delete();
    $anonymised = makePerson('Anonyme');
    $anonymised->forceFill(['anonymised_at' => now()])->save();
    $anonymised->delete();

    expect(ctTitles('crm.organisation'))->toBe([])
        ->and(ctTitles('crm.person'))->toBe([])
        ->and(ctRefusal('crm.organisation', $merged->id))->toBe('Cette fiche a été fusionnée dans une autre : elle ne se restaure pas.')
        ->and(ctRefusal('crm.person', $anonymised->id))->toBe('Cette personne a été anonymisée : elle ne se restaure pas.');
});

it('refuses, without an error 500, a person whose link was re-created meanwhile', function () {
    $org = ctOrg();
    $person = makePerson('Durand');
    affiliate($person, $org);
    $person->delete();
    // A link between the same two fiches, re-created while the person was in the trash.
    Affiliation::query()->create(['person_id' => $person->id, 'organisation_id' => $org->id]);

    expect(ctRefusal('crm.person', $person->id))->toBe('Un rattachement identique a été recréé entre-temps : supprimez-le puis restaurez.')
        ->and(Person::query()->find($person->id))->toBeNull();
});

it('the existing Restaurer button of a fiche goes through the same door', function () {
    $person = makePerson('Anonyme');
    $person->forceFill(['anonymised_at' => now()])->save();
    $person->delete();

    $this->from("/crm/people/{$person->id}")->post("/crm/people/{$person->id}/restore", [], ['X-Inertia' => 'true'])
        ->assertSessionHas('error', 'Cette personne a été anonymisée : elle ne se restaure pas.');
});

it('lists a link deleted on its own, not the links trashed with their fiche', function () {
    $org = ctOrg();
    $alone = affiliate(makePerson('Seul'), $org);
    $alone->delete();
    $other = ctOrg('Autre');
    affiliate(makePerson('Cascade'), $other);
    $other->delete();

    expect(ctTitles('crm.affiliation'))->toBe(['Seul – Hôtel du Lac']);
    ctRestore('crm.affiliation', $alone->id);
    expect(Affiliation::query()->find($alone->id))->not->toBeNull();
});

it('refuses an opportunity, a quote, an action or a note under a trashed parent, naming it', function () {
    $org = ctOrg();
    $opportunity = makeOpportunity($org);
    $quote = makeQuote($opportunity);
    $activity = ctActivity(['organisation_id' => $org->id, 'opportunity_id' => $opportunity->id]);
    $note = ctNote($org);
    $quote->delete();
    $activity->delete();
    $note->delete();
    $opportunity->delete();
    $org->delete();

    expect(ctRefusal('crm.quote', $quote->id))->toBe('Restaurez d\'abord l\'opportunité « Formation HACCP » (Administration › Corbeille).')
        ->and(ctRefusal('crm.opportunity', $opportunity->id))->toBe('Restaurez d\'abord l\'entreprise « Hôtel du Lac » (Administration › Corbeille).')
        ->and(ctRefusal('crm.activity', $activity->id))->toBe('Restaurez d\'abord l\'entreprise « Hôtel du Lac » (Administration › Corbeille).')
        ->and(ctRefusal('crm.note', $note->id))->toBe('Restaurez d\'abord l\'entreprise « Hôtel du Lac » (Administration › Corbeille).');

    ctRestore('crm.organisation', $org->id);
    expect(ctRefusal('crm.activity', $activity->id))->toBe('Restaurez d\'abord l\'opportunité « Formation HACCP » (Administration › Corbeille).');
    ctRestore('crm.opportunity', $opportunity->id);
    ctRestore('crm.quote', $quote->id);
    ctRestore('crm.activity', $activity->id);
    ctRestore('crm.note', $note->id);

    expect(Opportunity::query()->find($opportunity->id))->not->toBeNull()
        ->and($quote->fresh()->trashed())->toBeFalse()
        ->and(Activity::query()->find($activity->id))->not->toBeNull()
        ->and(Note::query()->find($note->id))->not->toBeNull();
});

it('sends a restored action back to the calendars', function () {
    $org = ctOrg();
    $activity = ctActivity(['organisation_id' => $org->id]);
    $activity->delete();
    Event::fake([ActivityChanged::class]);

    ctRestore('crm.activity', $activity->id);

    Event::assertDispatched(ActivityChanged::class, fn (ActivityChanged $e) => $e->activityId === $activity->id);
});

it('recomputes the last contact when a note is deleted and restored', function () {
    $org = ctOrg();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
    $note = ctNote($org);
    expect($org->fresh()->last_contact_at?->toDateString())->toBe('2027-01-10');

    $note->delete();
    expect($org->fresh()->last_contact_at)->toBeNull();

    ctRestore('crm.note', $note->id);
    expect($org->fresh()->last_contact_at?->toDateString())->toBe('2027-01-10');
});

it('refuses an attachment whose file was purged', function () {
    $org = ctOrg();
    $attachment = new Attachment(['original_name' => 'programme.pdf', 'mime' => 'application/pdf', 'size' => 10, 'path' => TenantStorage::path('attachments', 'x.pdf')]);
    $attachment->notable()->associate($org);
    $attachment->save();
    $attachment->delete();
    Attachment::withTrashed()->whereKey($attachment->id)->update(['file_deleted_at' => now()]);

    expect(ctRefusal('crm.attachment', $attachment->id))->toBe('Le fichier de cette pièce jointe a été effacé : elle ne se restaure pas.');
});

it('after 12 months, a trashed entreprise with a live opportunity keeps every row and leaves the list', function () {
    $org = ctOrg();
    $opportunity = makeOpportunity($org);
    $org->delete();
    $this->travelTo(CarbonImmutable::parse(TrashRetention::SINCE, 'Europe/Paris')->addMonths(13));

    $this->artisan('tms:trash:purge')->assertSuccessful();

    expect(Organisation::withTrashed()->find($org->id))->not->toBeNull()
        ->and(Opportunity::query()->find($opportunity->id))->not->toBeNull()
        ->and(ctTitles('crm.organisation'))->toBe([]);
});

it('after 12 months, a trashed note and attachment are deleted for good, with the file', function () {
    Storage::fake(TenantStorage::DISK);
    $org = ctOrg();
    $note = ctNote($org);
    $path = TenantStorage::path('attachments', 'programme.pdf');
    Storage::disk(TenantStorage::DISK)->put($path, '%PDF');
    $attachment = new Attachment(['original_name' => 'programme.pdf', 'mime' => 'application/pdf', 'size' => 4, 'path' => $path]);
    $attachment->notable()->associate($org);
    $attachment->save();
    $note->delete();
    $attachment->delete();
    $this->travelTo(CarbonImmutable::parse(TrashRetention::SINCE, 'Europe/Paris')->addMonths(13));

    $this->artisan('tms:trash:purge')->assertSuccessful();

    expect(Note::withTrashed()->find($note->id))->toBeNull()
        ->and(Attachment::withTrashed()->find($attachment->id))->toBeNull();
    Storage::disk(TenantStorage::DISK)->assertMissing($path);
});

it('pages through actions deleted within the same second (microseconds)', function () {
    $org = ctOrg();
    $a = ctActivity(['organisation_id' => $org->id, 'subject' => 'Premier']);
    $b = ctActivity(['organisation_id' => $org->id, 'subject' => 'Second']);
    $a->delete();
    $b->delete();
    Activity::withTrashed()->whereKey($a->id)->update(['deleted_at' => '2026-12-20 10:00:00.300+01']);
    Activity::withTrashed()->whereKey($b->id)->update(['deleted_at' => '2026-12-20 10:00:00.700+01']);

    $seen = [];
    $cursor = null;
    do {
        $page = app(TrashList::class)->page('crm.activity', null, null, $cursor, 1);
        array_push($seen, ...array_column($page['rows'], 'title'));
        $cursor = $page['next'];
    } while ($cursor !== null);

    expect($seen)->toBe(['Second', 'Premier']);
});

it('finds an older note by its text past the first page', function () {
    $org = ctOrg();
    ctNote($org, 'Rappeler Dupont en janvier.')->delete();
    ctNote($org, 'Autre note A.')->delete();
    ctNote($org, 'Autre note B.')->delete();

    $rows = app(TrashList::class)->page('crm.note', null, 'Dupont', null, 1)['rows'];

    expect(array_column($rows, 'title'))->toBe(['Rappeler Dupont en janvier.']);
});

it('refuses, after 12 months, what left the trash, also through the fiche button', function () {
    $org = ctOrg();
    $org->delete();
    $this->travelTo(CarbonImmutable::parse(TrashRetention::SINCE, 'Europe/Paris')->addMonths(13));

    expect(ctRefusal('crm.organisation', $org->id))->toBe('Cet élément a quitté la corbeille (plus de 12 mois) : il ne se restaure plus.');
});

it('brings a link back with the second of its two fiches, whatever the order and the time between the deletions', function (string $deletedFirst, string $restoredFirst) {
    $org = ctOrg();
    $person = makePerson('Durand');
    $link = affiliate($person, $org);
    $fiches = ['organisation' => $org, 'person' => $person];
    $deletedLast = $deletedFirst === 'person' ? 'organisation' : 'person';
    $restoredLast = $restoredFirst === 'person' ? 'organisation' : 'person';
    $fiches[$deletedFirst]->delete();
    $this->travel(5)->minutes();
    $fiches[$deletedLast]->delete();

    ctRestore('crm.'.$restoredFirst, $fiches[$restoredFirst]->id);
    expect(Affiliation::query()->find($link->id))->toBeNull();

    $rows = app(TrashList::class)->page('crm.'.$restoredLast, null, null, null, 10)['rows'];
    expect(array_column($rows, 'detail'))->toBe(['avec 1 rattachement']);

    ctRestore('crm.'.$restoredLast, $fiches[$restoredLast]->id);
    expect(Affiliation::query()->find($link->id))->not->toBeNull();
})->with([
    ['organisation', 'organisation'],
    ['organisation', 'person'],
    ['person', 'organisation'],
    ['person', 'person'],
]);

it('keeps in the trash a link removed on its own before its two fiches', function () {
    $org = ctOrg();
    $person = makePerson('Durand');
    $link = affiliate($person, $org);
    $link->delete();
    $this->travel(5)->minutes();
    $org->delete();
    $this->travel(5)->minutes();
    $person->delete();

    ctRestore('crm.organisation', $org->id);
    ctRestore('crm.person', $person->id);

    expect(Affiliation::query()->find($link->id))->toBeNull();
});
