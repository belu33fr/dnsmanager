<?php

/**
 * DNSManage - Plugin GLPI 11 de gestion DNS multi-provider
 */

define('PLUGIN_DNSMANAGER_VERSION', '3.19.3');
define('PLUGIN_DNSMANAGER_MIN_GLPI', '11.0.0');
define('PLUGIN_DNSMANAGER_MAX_GLPI', '12.0.0');

use Glpi\Plugin\Hooks;
use GlpiPlugin\Dnsmanager\Account;
use GlpiPlugin\Dnsmanager\Menu;
use GlpiPlugin\Dnsmanager\Synclog;
use GlpiPlugin\Dnsmanager\Right;
use GlpiPlugin\Dnsmanager\PluginConfig;
use GlpiPlugin\Dnsmanager\DomainTab;
use GlpiPlugin\Dnsmanager\RecordSync;
use GlpiPlugin\Dnsmanager\PushGuard;

function plugin_init_dnsmanager(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS[Hooks::CSRF_COMPLIANT]['dnsmanager'] = true;

    if (!Session::getLoginUserID()) {
        return;
    }

    // Plugins indispensables (Champs supplémentaires, Comptes) : s'ils ne sont pas actifs,
    // le plugin est bloqué (ni menu, ni droits, ni tâche, ni onglets) et un administrateur est prévenu.
    $missing = plugin_dnsmanager_missing_plugins();
    if ($missing !== []) {
        if (Session::haveRight('config', UPDATE)) {
            Session::addMessageAfterRedirect(
                sprintf(__('DNS Hébergeurs est bloqué : plugins requis non activés : %s.', 'dnsmanager'), implode(', ', $missing)),
                false,
                WARNING
            );
        }
        return;
    }

    // Menu principal « Gestion DNS » : nouveau secteur, entrées déclarées dans Menu::getMenuContent.
    // La valeur doit être une liste de classes (tableau) pour que GLPI crée le secteur.
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['dnsmanager'] = [
        Menu::MENU_SECTOR => [Menu::class],
    ];
    // Déplace l'entrée native « Domaines » de Gestion vers Gestion DNS (voir hook.php)
    $PLUGIN_HOOKS[Hooks::REDEFINE_MENUS]['dnsmanager'] = 'plugin_dnsmanager_redefine_menus';

    // Actions massives via hook (compatible namespace GLPI 11)
    $PLUGIN_HOOKS[Hooks::USE_MASSIVE_ACTION]['dnsmanager'] = 1;
    $PLUGIN_HOOKS['massiveactions']['dnsmanager'] = 'plugin_dnsmanager_MassiveActions';

    // Enregistrer la classe pour que getItemForItemtype() la trouve
    Plugin::registerClass(Account::class, [
        'dropdown_itemtypes' => true,  // Expose Account dans les dropdowns Additional Fields
    ]);

    // Alias pour compatibilité MassiveAction GLPI 11
    // getItemForItemtype() peut chercher avec l'ancien nom sans namespace
    if (!class_exists('PluginDnsmanagerAccount', false)) {
        class_alias(Account::class, 'PluginDnsmanagerAccount');
    }

    // Tâche CRON
    $PLUGIN_HOOKS['cron']['dnsmanager'] = Synclog::class;

    // Charger le JS du formulaire uniquement sur account.form.php
    if (strpos($_SERVER['REQUEST_URI'] ?? '', 'dnsmanager/front/account.form.php') !== false) {
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['dnsmanager'][] = 'public/account.form.js';
    }

    // Fiche d'un domaine : « Année à ajouter » / « Ajout validité » dans l'onglet Facturation
    if (strpos($_SERVER['REQUEST_URI'] ?? '', '/front/domain.form.php') !== false) {
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['dnsmanager'][] = 'public/domain.renewal.js';
    }

    // Onglet « Journal de synchro DNS » sur les domaines gérés par le plugin
    Plugin::registerClass(DomainTab::class, ['addtabon' => ['Domain']]);

    // Onglet "DNS Gestion" dans les profils
    Plugin::registerClass(Right::class, ['addtabon' => 'Profile']);

    $PLUGIN_HOOKS[Hooks::POST_ITEM_FORM]['dnsmanager'] = 'plugin_dnsmanager_post_item_form';

    // Modification bidirectionnelle des enregistrements DNS (GLPI -> provider).
    // VERROUILLÉE PAR DÉFAUT : les hooks ne sont même pas enregistrés tant que la
    // directive serveur PLUGIN_DNSMANAGER_PUSH_ACCOUNTS n'est pas définie
    // (config/local_define.php). Aucun réglage de l'interface ne peut l'activer.
    // Voir src/PushGuard.php et docs/design-bidirectional-sync.md.
    if (PushGuard::isAnyEnabled()) {
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['dnsmanager']     = ['DomainRecord' => [RecordSync::class, 'preAdd']];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['dnsmanager']  = ['DomainRecord' => [RecordSync::class, 'preUpdate']];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_DELETE]['dnsmanager']  = ['DomainRecord' => [RecordSync::class, 'preDelete']];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_PURGE]['dnsmanager']   = ['DomainRecord' => [RecordSync::class, 'prePurge']];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_RESTORE]['dnsmanager'] = ['DomainRecord' => [RecordSync::class, 'preRestore']];

        $PLUGIN_HOOKS[Hooks::ITEM_ADD]['dnsmanager']     = ['DomainRecord' => [RecordSync::class, 'postAdd']];
        $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['dnsmanager']  = ['DomainRecord' => [RecordSync::class, 'postUpdate']];
        $PLUGIN_HOOKS[Hooks::ITEM_DELETE]['dnsmanager']  = ['DomainRecord' => [RecordSync::class, 'postDelete']];
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['dnsmanager']   = ['DomainRecord' => [RecordSync::class, 'postPurge']];
        $PLUGIN_HOOKS[Hooks::ITEM_RESTORE]['dnsmanager'] = ['DomainRecord' => [RecordSync::class, 'postRestore']];
    }

    // Initialiser les droits dans la session courante
    Right::initProfile();

    // Page de configuration (icône clé anglaise dans liste des plugins)
    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['dnsmanager'] = 'front/config.php';

    // Exposer Account dans le plugin Fields (champ dropdown)
    if (\Plugin::isPluginActive('fields') && Session::haveRight('plugin_dnsmanager_account', READ)) {
        $PLUGIN_HOOKS['plugin_fields']['dnsmanager'] = Account::class;
    }
}

function plugin_version_dnsmanager(): array
{
    return [
        // Titre de la tuile dans Configuration > Plugins
        'name'         => 'Hébergeurs DNS',
        'version'      => PLUGIN_DNSMANAGER_VERSION,
        'author'       => 'L. Berthaud, Claude (Anthropic)',
        'license'      => 'GPL v2+',
        'homepage'     => 'https://github.com/belu33fr/dnsmanager',
        'bugtracker'   => 'https://github.com/belu33fr/dnsmanager/issues',
        'readme'       => 'https://github.com/belu33fr/dnsmanager/blob/main/docs/user-guide.md',
        'logo'         => '/plugins/dnsmanager/pics/icon.png',   // fichier : public/pics/icon.png (seul public/ est servi par GLPI 11)
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_DNSMANAGER_MIN_GLPI,
                'max' => PLUGIN_DNSMANAGER_MAX_GLPI,
            ],
            'php' => [
                'min'  => '8.1',
                'exts' => ['curl', 'json', 'openssl'],
            ],
            // Plugins obligatoires (contrôle natif de GLPI, en plus de celui de plugin_dnsmanager_check_prerequisites)
            'plugins' => ['fields', 'accounts'],
        ],
    ];
}

function plugin_dnsmanager_check_prerequisites(): bool
{
    if (!extension_loaded('curl')) {
        echo "Extension PHP curl requise.<br/>";
        return false;
    }
    if (!extension_loaded('openssl')) {
        echo "Extension PHP openssl requise.<br/>";
        return false;
    }
    $missing = plugin_dnsmanager_missing_plugins();
    if ($missing !== []) {
        echo sprintf(__('Plugins requis non activés : %s.', 'dnsmanager'), implode(', ', $missing)) . '<br/>';
        return false;
    }
    return true;
}

/**
 * Plugins GLPI indispensables : répertoire => libellé affiché.
 */
function plugin_dnsmanager_required_plugins(): array
{
    return [
        'fields'   => 'Champs supplémentaires',
        'accounts' => 'Comptes',
    ];
}

/**
 * Libellés des plugins indispensables qui ne sont pas activés (liste vide = tout est en place).
 */
function plugin_dnsmanager_missing_plugins(): array
{
    $missing = [];
    foreach (plugin_dnsmanager_required_plugins() as $dir => $label) {
        if (!\Plugin::isPluginActive($dir)) {
            $missing[] = $label;
        }
    }
    return $missing;
}

/**
 * À appeler en tête de chaque page (front/, ajax/) : refuse le fonctionnement si un plugin
 * indispensable n'est pas activé, même si l'adresse de la page est saisie directement.
 */
function plugin_dnsmanager_requireDependencies(): void
{
    $missing = plugin_dnsmanager_missing_plugins();
    if ($missing === []) {
        return;
    }
    $message = sprintf(__('DNS Hébergeurs est bloqué : plugins requis non activés : %s.', 'dnsmanager'), implode(', ', $missing));
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/ajax/') !== false) {
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }
    Html::displayErrorAndDie($message);
}

function plugin_dnsmanager_check_config(): bool
{
    return true;
}
