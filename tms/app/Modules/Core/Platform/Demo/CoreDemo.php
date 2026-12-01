<?php

namespace App\Modules\Core\Platform\Demo;

use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleCatalogue;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\LegalForm;
use App\Modules\Core\Companies\VatRegime;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;

/**
 * The `core` contributor of the demo data, run first: the reference lists
 * (CAP FORMATION defaults, never recreating a value the organisme removed),
 * the companies and one account per role, fictitious names, `<key>@demo.test`.
 *
 * The custom role « Chargé d'accueil » is created empty: each module grants
 * it its own « Consulter » right from its contributor (CRM: fiches,
 * Sessions: sessions). The formateur account is linked to its trainer record
 * by the Sessions contributor (`core.formateur_user_id`).
 */
final class CoreDemo
{
    public const CUSTOM_ROLE = 'Chargé d\'accueil';

    /** @var array<string, array{0: string, 1: Role|null}> key => [name, system role (null = the custom role)] */
    private const ACCOUNTS = [
        'admin' => ['Alice Moreau', Role::AdminOrganisme],
        'direction' => ['Bernard Lefèvre', Role::Direction],
        'commercial' => ['Camille Roux', Role::Commercial],
        'charge' => ['David Fontaine', Role::ChargeRelations],
        'assistant' => ['Emma Girard', Role::Assistant],
        'responsable_das' => ['François Mercier', Role::ResponsableDas],
        'formateur' => ['Gaëlle Bonnet', Role::Formateur],
        'custom' => ['Hugo Lambert', null],
    ];

    public static function seed(DemoContext $context): void
    {
        CapFormationReferenceSeeder::run(app(TenantContext::class)->current() ?? throw new \LogicException('Organisme courant requis.'));
        self::companies();

        $custom = self::customRole();
        foreach (self::ACCOUNTS as $key => [$name, $role]) {
            $model = $role === null ? $custom : RoleModel::forSystem($role);
            $user = new User(['name' => $name, 'email' => DemoContext::email($key), 'password' => $context->password]);
            $user->email_verified_at = now();
            if ($model->requires2fa() && $context->totpSecret !== null) {
                $user->forceFill(['two_factor_secret' => $context->totpSecret, 'two_factor_confirmed_at' => now()]);
            }
            $user->save();
            $user->assignPrimaryRole($model);
        }
        $context->set('core.formateur_user_id', $context->user('formateur')->id);
        $context->set('core.custom_role_id', $custom->getKey());
    }

    /** The default company (created when missing, fictitious) and a second one, for the multi-company screens. */
    private static function companies(): void
    {
        if (! Company::query()->where('is_default', true)->exists()) {
            Company::create([
                'name' => 'Organisme de démonstration', 'legal_form' => LegalForm::Sas, 'vat_regime' => VatRegime::Subject,
                'address_line1' => '1 rue de l\'Exemple', 'address_postal_code' => '75000', 'address_city' => 'Paris',
                'is_default' => true,
            ]);
        }
        if (! Company::query()->where('quote_prefix', 'DEVCO')->exists()) {
            Company::create([
                'name' => 'Démo Formation Conseil', 'legal_form' => LegalForm::Sas, 'vat_regime' => VatRegime::Subject,
                'address_line1' => '2 avenue de l\'Exemple', 'address_postal_code' => '69000', 'address_city' => 'Lyon',
                'quote_prefix' => 'DEVCO', 'invoice_prefix' => 'FCO', 'credit_note_prefix' => 'AVCO', 'is_default' => false,
            ]);
        }
    }

    private static function customRole(): RoleModel
    {
        $wanted = RoleModel::normaliseLabel(self::CUSTOM_ROLE);
        $existing = RoleModel::query()->where('system', false)->get()
            ->first(fn (RoleModel $role) => RoleModel::normaliseLabel($role->label()) === $wanted);

        return $existing ?? app(RoleCatalogue::class)->create(self::CUSTOM_ROLE, false);
    }
}
