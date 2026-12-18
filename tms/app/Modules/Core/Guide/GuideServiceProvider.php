<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Access\Permissions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The user guide: the registry is filled by each module in its boot(), so this
 * provider comes first. Chapters follow their first registration: « Prise en
 * main » here, then the modules' chapters, then « Administration », declared
 * once every provider has booted so that it closes the document.
 */
class GuideServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GuideRenderer::class);
        GuideMailTemplate::register();
    }

    public function boot(): void
    {
        RateLimiter::for('guide-send', fn (Request $request) => Limit::perMinute(20)->by('guide-send:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        foreach (self::gettingStarted() as $section) {
            UserGuide::register($section);
        }
        $this->app->booted(function (): void {
            foreach (self::administration() as $section) {
                UserGuide::register($section);
            }
        });
    }

    /** @return list<GuideSection> */
    private static function gettingStarted(): array
    {
        $chapter = 'Prise en main';

        return [
            new GuideSection('core.start.login', $chapter, 'Se connecter', 1, 'prise-en-main/connexion.md'),
            new GuideSection('core.start.menu', $chapter, "Le menu et l'accueil", 2, 'prise-en-main/menu-et-accueil.md'),
            // The search opens on the CRM fiches.
            new GuideSection('core.start.search', $chapter, 'Rechercher une entreprise ou une personne', 3, 'prise-en-main/recherche.md', ['crm.fiches.view']),
            // Not in the menu of a reader with rights on his séances only.
            new GuideSection('core.start.todo', $chapter, 'À traiter', 4, 'prise-en-main/a-traiter.md', trainerOnly: false),
            new GuideSection('core.start.profile', $chapter, 'Votre profil et votre mot de passe', 5, 'prise-en-main/profil.md'),
            new GuideSection('core.start.help', $chapter, "Imprimer cette documentation et obtenir de l'aide", 6, 'prise-en-main/aide.md'),
        ];
    }

    /** @return list<GuideSection> */
    private static function administration(): array
    {
        $chapter = 'Administration';

        return [
            new GuideSection('core.admin.users', $chapter, 'Les utilisateurs', 1, 'administration/utilisateurs.md', [Permissions::USERS_MANAGE]),
            new GuideSection('core.admin.roles', $chapter, 'Les rôles et les droits', 2, 'administration/roles-et-droits.md', [Permissions::ROLES_MANAGE]),
            new GuideSection('core.admin.guide', $chapter, 'Transmettre la documentation', 3, 'administration/documentation.md', [Permissions::USERS_MANAGE]),
            new GuideSection('core.admin.companies', $chapter, 'Les sociétés', 4, 'administration/societes.md', [Permissions::COMPANIES_MANAGE]),
            new GuideSection('core.admin.references', $chapter, 'Les référentiels', 5, 'administration/referentiels.md', [Permissions::REFERENCES_MANAGE]),
            new GuideSection('core.admin.connectors', $chapter, 'Les connecteurs', 6, 'administration/connecteurs.md', [Permissions::CONNECTORS_MANAGE]),
            // Api module right, named by its key: Core never imports a module.
            new GuideSection('core.admin.api', $chapter, "L'API", 6, 'administration/api.md', ['api.manage']),
            new GuideSection('core.admin.audit', $chapter, "Le journal d'audit", 7, 'administration/journal-audit.md', [Permissions::AUDIT_VIEW]),
            new GuideSection('core.admin.settings', $chapter, 'La sécurité', 8, 'administration/parametres.md', [Permissions::SETTINGS_SECURITY]),
            new GuideSection('core.admin.automation', $chapter, 'Les automatismes', 8, 'administration/automatismes.md', [Permissions::SETTINGS_AUTOMATION]),
            new GuideSection('core.admin.custom-fields', $chapter, 'Les champs personnalisés', 8, 'administration/champs-personnalises.md', [Permissions::SETTINGS_CUSTOM_FIELDS]),
            new GuideSection('core.admin.gdpr-retention', $chapter, 'La durée de conservation RGPD', 8, 'administration/conservation-rgpd.md', [Permissions::SETTINGS_GDPR]),
            new GuideSection('core.admin.sandbox', $chapter, 'Le bac à sable', 8, 'administration/bac-a-sable.md', [Permissions::SETTINGS_SANDBOX]),
            // The Backups screen exists only on a single-organisation server (BackupController).
            ...(config('tms.mode') === 'multi' ? [] : [
                new GuideSection('core.admin.backups', $chapter, 'Les sauvegardes', 9, 'administration/sauvegardes.md', [Permissions::BACKUPS_MANAGE]),
            ]),
            new GuideSection('core.admin.mail-templates', $chapter, "Les modèles d'e-mails", 10, 'administration/modeles-emails.md', [Permissions::SETTINGS_MAIL_TEMPLATES]),
            new GuideSection('core.admin.document-texts', $chapter, 'Les modèles de documents', 10, 'administration/modeles-documents.md', [Permissions::SETTINGS_DOCUMENT_TEXTS]),
            new GuideSection('core.admin.exports', $chapter, 'Les exports système', 11, 'administration/exports-systeme.md', [Permissions::EXPORTS_RUN]),
            new GuideSection('core.admin.trash', $chapter, 'La corbeille', 12, 'administration/corbeille.md', [Permissions::TRASH_MANAGE]),
        ];
    }
}
