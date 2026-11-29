---
name: tms-query-budget
description: Write a Pest test proving a TMS page or service runs a number of SQL queries independent of the data volume, then find and batch the N+1. Use when a page is slow, when adding a list, block or card that loops over records, or when asked to fix N+1 queries.
---

# Requêtes bornées : test d'abord, puis lecture en lot

Exemples dans le dépôt : `tests/Feature/Finance/DueQueriesTest.php`, `tests/Feature/Documents/DossierPageQueriesTest.php`, `tests/Feature/Sessions/SessionPageQueriesTest.php`.

## 1. Le test (rouge d'abord)

```php
function qbQueries(string $url): array
{
    test()->get($url)->assertOk();   // 1re visite : droits et réglages mis en cache
    Cache::flush();
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($url)->assertOk();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();
    DB::flushQueryLog();

    return $queries;
}

it('serves the page with a number of queries independent of its trainees', function () {
    // seed: 2 enregistrements
    $few = qbQueries($url);
    // seed: 4 de plus
    $many = qbQueries($url);

    expect(count($many))->toBe(count($few));
});
```

- Toujours **réchauffer** après chaque ajout de données : créer un utilisateur ou un droit vide le cache des périmètres, une requête de plus apparaît sinon.
- Une page : utiliser `Pest dataset` pour chaque étape (`?etape=…`).
- Une différence d'une requête constante (par exemple les noms des auteurs de l'historique, lus une fois quand il y en a) se tolère avec un commentaire qui la nomme : `toBeLessThanOrEqual(count($few) + 1)`.

## 2. Trouver la boucle

Compter les requêtes en double :

```bash
sed -E 's/\$[0-9]+/?/g; s/in \([?, ]+\)/in (…)/g' fichier.log | sort | uniq -c | sort -rn | head -30
```

Puis la pile d'une requête suspecte, dans le test (temporairement) :

```php
DB::listen(function ($q) use (&$traces) {
    if (str_contains($q->sql, 'from "enrolments" where "enrolments"."id" = ?')) {
        $frames = array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), fn ($f) => str_contains($f['file'] ?? '', '/app/Modules/'));
        $traces[] = implode(' < ', array_map(fn ($f) => basename($f['file']).':'.$f['line'], array_slice(array_values($frames), 0, 5)));
    }
});
```

## 3. Corriger

- Ajouter une variante groupée à côté de la méthode unitaire, et faire de l'unitaire un appel de la groupée (`Billing::dossiers(ids)`, `Billing::hoursMany`, `Ledger::ofMany`, `BillingPlans::forMany`, `Signatures::latestForMany`, `Paperwork::allowedDossiers`) : même résultat, une seule source.
- Passer à la méthode appelée ce que la page a déjà lu (`DocumentMail::defaults($doc, $dossier, $companyName)`) plutôt que la relire.
- Respecter les frontières : la variante groupée vit dans le service public du module propriétaire, jamais une requête sur ses tables depuis un autre module.
- Les clés d'un tableau groupé : l'id tel que la base le rend (minuscules) ; normaliser l'id demandé (`strtolower`) si nécessaire.
- Vérifier ensuite tous les tests du module touché et de ceux qui appellent la méthode (`grep -rn "Billing::hours" app`).
