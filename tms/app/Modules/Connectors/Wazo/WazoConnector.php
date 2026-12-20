<?php

namespace App\Modules\Connectors\Wazo;

use App\Modules\Connectors\Core\ConnectionTestResult;
use App\Modules\Connectors\Core\Connector;
use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\ConnectorKind;
use App\Modules\Connectors\Core\HasFormFields;
use App\Modules\Connectors\Core\HasFormLabels;
use App\Modules\Connectors\Core\HasRelatedPages;
use App\Modules\Connectors\Core\OrganismeWide;
use Throwable;

/** The organisme's Wazo phone system (spec 2026-12-20-telephonie-wazo). See WazoClient. */
final class WazoConnector implements Connector, HasFormFields, HasFormLabels, HasRelatedPages, OrganismeWide
{
    public function __construct(private readonly WazoClient $client) {}

    public static function key(): string
    {
        return 'wazo';
    }

    public static function label(): string
    {
        return 'Wazo (téléphonie)';
    }

    public static function kind(): ConnectorKind
    {
        return ConnectorKind::Sync;
    }

    public function settingsRules(): array
    {
        return [
            'api_url' => ['required', 'string', 'max:255', new WazoAddress],
            'username' => ['required', 'string', 'max:256'],
            'outgoing_context' => ['nullable', 'string', 'max:79', 'regex:/^[A-Za-z0-9_-]+$/'],
            'outgoing_prefix' => ['nullable', 'string', 'max:5', 'regex:/^[0-9*#]+$/'],
            'ca_certificate' => ['nullable', 'string', 'max:20000', new WazoCaCertificate],
        ];
    }

    public function secretKeys(): array
    {
        return ['password'];
    }

    public function labels(): array
    {
        return [
            'api_url' => 'Adresse du serveur',
            'username' => 'Identifiant du compte réservé à Octopus-ERP',
            'outgoing_context' => 'Contexte des appels sortants',
            'outgoing_prefix' => 'Préfixe pour sortir',
            'ca_certificate' => 'Certificat de l\'autorité locale',
            'password' => 'Mot de passe du compte',
        ];
    }

    public function fields(): array
    {
        return [
            'api_url' => ['type' => 'text', 'help' => 'Par exemple https://wazo.exemple.fr, sans chemin.'],
            'outgoing_context' => ['type' => 'text', 'help' => 'Donné par l\'installateur du standard. Sert au clic pour appeler.'],
            'outgoing_prefix' => ['type' => 'text', 'help' => 'Par exemple 0. Vide si l\'on compose le numéro directement.'],
            'ca_certificate' => ['type' => 'textarea', 'help' => 'Seulement si le certificat du standard n\'est pas reconnu. Collez le certificat public, jamais une clé privée.'],
        ];
    }

    public function relatedPages(): array
    {
        return [['label' => 'Relier les utilisateurs à leur poste', 'href' => route('telephonie.extensions.edit')]];
    }

    public function test(ConnectorConfig $c): ConnectionTestResult
    {
        try {
            $this->client->token($c, fresh: true);
            $version = $this->client->version($c);
            $users = count($this->client->users($c));
            if ($users === 0) {
                // Wazo only shows an account the users of its own Wazo tenant.
                return new ConnectionTestResult(false, "Connexion à Wazo {$version} réussie, mais ce compte ne voit aucun utilisateur. Créez-le sur le standard dans le même tenant Wazo que vos utilisateurs.");
            }
            $this->client->checkCallLog($c);
            $found = "Connexion à Wazo {$version} réussie : {$users} utilisateur".($users > 1 ? 's' : '').', journal des appels lisible';

            return new ConnectionTestResult(true, $this->client->mayCall($c)
                ? "{$found}, appels autorisés."
                : "{$found}. Le clic pour appeler demande en plus le droit « calld.calls.create ».");
        } catch (WazoFailed|WazoRetryLater $e) {
            return new ConnectionTestResult(false, $e->getMessage());
        } catch (Throwable) {
            return new ConnectionTestResult(false, 'Test de connexion à Wazo impossible.');
        }
    }
}
