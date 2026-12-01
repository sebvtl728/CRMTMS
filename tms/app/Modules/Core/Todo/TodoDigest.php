<?php

namespace App\Modules\Core\Todo;

use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Core\Automation\DailyAutomations;
use App\Modules\Core\Mail\MailTemplateDefinition;
use App\Modules\Core\Mail\MailTemplateRegistry;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantUrl;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The morning digest of « À traiter » (2026-12-01): Monday to Friday, each
 * active user with at least one line to handle receives the lines and their
 * counts, nothing else (no name, no personal data), and the link to the
 * page on the organisme's address. The lines follow the right and its scope
 * (TodoSources): the Responsable DAS hears of his DAS, a whole-organisme
 * manager (direction, Admin (bureau)) of every DAS. Once per user and day.
 */
final class TodoDigest
{
    public const TEMPLATE = 'todo_digest';

    public function __construct(private readonly MailTemplates $templates) {}

    public static function register(): void
    {
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::TEMPLATE,
            label: 'Récapitulatif « À traiter »',
            description: 'Envoyé chaque matin du lundi au vendredi à chaque utilisateur qui a des éléments à traiter (Administration › Automatismes).',
            subject: 'À traiter aujourd\'hui : {total}',
            body: "Bonjour {utilisateur},\n\nVoici ce qui vous attend dans Octopus-ERP :\n{lignes}\n\nTout voir : {lien}\n\nCordialement,\n{organisme}",
            variables: [
                'utilisateur' => ['nom de l\'utilisateur', 'Marie Martin'],
                'total' => ['nombre total d\'éléments', '3'],
                'lignes' => ['chaque ligne d\'« À traiter » et son nombre', "- Rattrapages d'émargement à confirmer : 2\n- Montants à facturer : 1"],
                'lien' => ['adresse de la page « À traiter »', 'https://formation.exemple.fr/a-traiter'],
                'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
            ],
            required: ['lien'],
        ));
        DailyAutomations::register(self::TEMPLATE, fn (CarbonImmutable $today): int => app(self::class)->run($today));
    }

    /** @return int the digests queued */
    public function run(CarbonImmutable $today): int
    {
        if (! AutomationSettings::todoDigest() || $today->isWeekend()) {
            return 0;
        }
        $date = $today->toDateString();
        $link = TenantUrl::root().'/a-traiter';
        $organisme = (string) app(TenantContext::class)->current()?->name;
        $sent = 0;
        foreach (User::query()->whereNull('deactivated_at')->whereNotNull('email')->orderBy('id')->cursor() as $user) {
            $rows = array_values(array_filter(TodoSources::for($user), fn (array $r) => ($r['count'] ?? 0) > 0));
            if ($rows === []) {
                continue;
            }
            $text = $this->templates->render(self::TEMPLATE, [
                'utilisateur' => $user->name,
                'total' => (string) array_sum(array_column($rows, 'count')),
                'lignes' => implode("\n", array_map(fn (array $r) => '- '.$r['label'].' : '.$r['count'], $rows)),
                'lien' => $link,
                'organisme' => $organisme,
            ]);
            $sent += DB::transaction(function () use ($user, $date, $text): int {
                if (! AutomationSends::claim(AutomationSends::TODO_DIGEST, $user->id, $date)) {
                    return 0;
                }
                SendTodoDigest::dispatch((string) $user->email, $text['subject'], $text['body'])->afterCommit();

                return 1;
            });
        }

        return $sent;
    }
}
