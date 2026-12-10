<?php

namespace GlpiPlugin\Dnsmanager;

use CommonDBTM;
use Html;
use Session;

/**
 * Page de configuration du plugin (icône clé anglaise)
 */
class PluginConfig extends CommonDBTM
{
    public static $rightname = Right::RIGHT_CONFIG;

    public static function getTypeName($nb = 0): string
    {
        return __('Configuration DNS Hébergeurs', 'dnsmanager');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_dnsmanager_configs';
    }

    public static function getConfig(string $key, $default = null)
    {
        global $DB;
        $row = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['config_key' => $key],
        ])->current();
        return $row ? $row['config_value'] : $default;
    }

    public static function save(array $input): void
    {
        global $DB;
        // Les types de domaine Internet et DNS AD doivent rester distincts : sinon un domaine externe et
        // un domaine interne de même nom ne se distingueraient plus.
        // La comparaison porte sur les types EFFECTIVEMENT utilisés, valeur par défaut comprise
        // (« par défaut » côté Windows vaut « DNS AD ») : comparer les seuls choix explicites
        // laisserait passer, par exemple, « DNS AD » en type Internet avec le défaut Windows.
        $net = DomainTypes::effectiveId('ovh', (int)($input['internet_domain_type_id'] ?? self::getInternetDomainTypeId()));
        $ad  = DomainTypes::effectiveId('windowsdns', (int)($input['windowsdns_domain_type_id'] ?? self::getAdDomainTypeId()));
        if ($net > 0 && $net === $ad) {
            \Session::addMessageAfterRedirect(__('Les types de domaine Internet et DNS AD doivent être différents : ces deux réglages n\'ont pas été modifiés.', 'dnsmanager'), false, ERROR);
            unset($input['internet_domain_type_id'], $input['windowsdns_domain_type_id']);
        }

        if (isset($input['synclog_retention_days'])) {
            $input['synclog_retention_days'] = max(1, min(3650, (int)$input['synclog_retention_days']));
        }
        if (isset($input['domain_log_depth'])) {
            $input['domain_log_depth'] = max(1, min(1000, (int)$input['domain_log_depth']));
        }

        $allowed = ['entity_labels', 'entity_children_labels', 'contact_account_type', 'domain_lock_timeout', 'windowsdns_internal_tlds', 'windowsdns_domain_type', 'windowsdns_domain_type_id', 'internet_domain_type_id', 'domain_log_depth', 'windowsdns_import_dynamic', 'synclog_retention_days'];
        foreach ($allowed as $key) {
            if (!isset($input[$key])) continue;
            $existing = $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['config_key' => $key],
            ])->current();
            if ($existing) {
                $DB->update(self::getTable(), ['config_value' => $input[$key]], ['id' => $existing['id']]);
            } else {
                $DB->insert(self::getTable(), ['config_key' => $key, 'config_value' => $input[$key]]);
            }
        }
        \Session::addMessageAfterRedirect(__('Configuration enregistrée.', 'dnsmanager'), true, INFO);
    }

    public static function getEntityLabels(): array
    {
        $val = self::getConfig('entity_labels', 'Sites;Financier');
        return array_filter(array_map('trim', explode(';', $val)));
    }

    public static function getEntityChildrenLabels(): array
    {
        $val = self::getConfig('entity_children_labels', '');
        if (empty(trim($val))) return [];
        return array_filter(array_map('trim', explode(';', $val)));
    }

    /**
     * Nom du type de compte (glpi_plugin_accounts_accounttypes) utilisé pour
     * filtrer les dropdowns Administrateur/Technicien/Financier et pour la
     * création automatique de comptes contact depuis le registrar.
     */
    /** Extensions internes acceptées pour les zones d'un serveur DNS Windows (séparées par ;) */
    public static function getWindowsInternalTlds(): string
    {
        $val = trim((string)self::getConfig('windowsdns_internal_tlds', WindowsDnsRules::DEFAULT_INTERNAL_TLDS));
        return $val !== '' ? $val : WindowsDnsRules::DEFAULT_INTERNAL_TLDS;
    }

    /** Type de domaine GLPI (identifiant) des domaines Internet ; 0 = non réglé (défaut « Internet ») */
    public static function getInternetDomainTypeId(): int
    {
        return max(0, (int)self::getConfig('internet_domain_type_id', 0));
    }

    /** Type de domaine GLPI (identifiant) des zones Windows / AD ; 0 = non réglé (défaut « DNS AD ») */
    public static function getAdDomainTypeId(): int
    {
        return max(0, (int)self::getConfig('windowsdns_domain_type_id', 0));
    }

    /** Nom du type de domaine GLPI par défaut des zones d'un serveur DNS Windows / Active Directory */
    public static function getAdDomainTypeName(): string
    {
        $val = trim((string)self::getConfig('windowsdns_domain_type', 'DNS AD'));
        return $val !== '' ? $val : 'DNS AD';
    }

    public static function getContactAccountType(): string
    {
        $val = trim(self::getConfig('contact_account_type', 'Fournisseur'));
        return $val !== '' ? $val : 'Fournisseur';
    }

    /**
     * Timeout (en secondes) du verrou par domaine pour la modification
     * bidirectionnelle des enregistrements DNS. Configurable car peut
     * varier selon l'environnement et le provider (lenteur API, charge serveur).
     */
    /** Durée de conservation (en jours) du journal par compte, c'est-à-dire des passages de la tâche automatique */
    public static function getSynclogRetentionDays(): int
    {
        return max(1, min(3650, (int)self::getConfig('synclog_retention_days', 90)));
    }

    /** Importer aussi les enregistrements DYNAMIQUES (A, AAAA, PTR) d'un serveur DNS Windows : oui par défaut */
    public static function getWindowsImportDynamic(): bool
    {
        return (int)self::getConfig('windowsdns_import_dynamic', 1) === 1;
    }

    /** Nombre de passages de synchronisation conservés par domaine (journal par domaine) */
    public static function getDomainLogDepth(): int
    {
        return max(1, min(1000, (int)self::getConfig('domain_log_depth', 20)));
    }

    public static function getDomainLockTimeout(): int
    {
        $val = (int)self::getConfig('domain_lock_timeout', 20);
        return $val > 0 ? $val : 20;
    }

    public static function showConfigForm(): void
    {
        global $DB;
        $canedit   = Right::canConfig();
        $canCache  = Right::canCache();

        echo "<div class='container-fluid mt-3'>";
        echo "<div class='row'>";
        echo "<div class='col-12 col-lg-6'>";

        // Section configuration
        echo "<div class='card mb-4'>";
        echo "<div class='card-header'><h3>" . __('Paramètres généraux', 'dnsmanager') . "</h3></div>";
        echo "<div class='card-body'>";

        if ($canedit) {
            echo "<form method='post' action='" . \Plugin::getWebDir('dnsmanager') . "/front/config.php'>";
            echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
            echo Html::hidden('update', ['value' => 1]);
        }

        // Champ entity_labels
        $entityLabels = self::getConfig('entity_labels', 'Sites;Financier');
        $helpEntityLabels = __('Entités dont les parents sont considérés comme étant le lieu d\'import des domaines. Exemple : GAFA > Sites > Bordeaux, et qu\'on veut GAFA (pas Sites et en dessous) : il faut mettre "Sites" dans ce champ.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Intitulés entités import (séparés par ;)', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpEntityLabels) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<input type='text' name='entity_labels' class='form-control' value='" . htmlspecialchars($entityLabels) . "'>";
        } else {
            echo "<span class='form-control-plaintext'>" . htmlspecialchars($entityLabels) . "</span>";
        }
        echo "</div></div>";

        // Champ entity_children_labels
        $entityChildrenLabels = self::getConfig('entity_children_labels', '');
        $helpEntityChildrenLabels = __('Entités dont les enfants sont considérés comme étant le lieu d\'import des domaines. Exemple : GAFA > Sites > Bordeaux, et qu\'on veut Bordeaux (pas Sites et au-dessus) : il faut mettre "Sites" dans ce champ. Si "Sites" est aussi marqué dans Intitulés entités import, alors GAFA et Bordeaux seront tous les deux proposés. S\'applique à toute l\'arborescence des entités.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Intitulés enfants import (séparés par ;)', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpEntityChildrenLabels) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<input type='text' name='entity_children_labels' class='form-control' value='" . htmlspecialchars($entityChildrenLabels) . "'>";
        } else {
            echo "<span class='form-control-plaintext'>" . htmlspecialchars($entityChildrenLabels) . "</span>";
        }
        echo "</div></div>";

        // Champ contact_account_type
        $contactAccountType = self::getConfig('contact_account_type', 'Fournisseur');
        $helpContactAccountType = __('Nom exact du type (Configuration → Comptes → Type de compte). Utilisé pour filtrer les listes Administrateur/Technicien/Financier et pour la création automatique de comptes contact.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Type de compte pour les contacts registrar', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpContactAccountType) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<input type='text' name='contact_account_type' class='form-control' value='" . htmlspecialchars($contactAccountType) . "'>";
        } else {
            echo "<span class='form-control-plaintext'>" . htmlspecialchars($contactAccountType) . "</span>";
        }
        echo "</div></div>";

        // Serveur DNS Windows : extensions internes acceptées
        $winTlds = self::getWindowsInternalTlds();
        $helpWinTlds = __('Extensions de domaine propres à votre réseau, acceptées en plus des extensions Internet pour les zones d\'un serveur DNS Windows (ex. local;interne;lan). Une zone dont l\'extension n\'est ni Internet ni listée ici est ignorée.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Extensions internes (serveur DNS Windows, séparées par ;)', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpWinTlds) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<input type='text' name='windowsdns_internal_tlds' class='form-control' value='" . htmlspecialchars($winTlds) . "'>";
        } else {
            echo "<span class='form-control-plaintext'>" . htmlspecialchars($winTlds) . "</span>";
        }
        echo "</div></div>";

        // Types de domaine GLPI : listes déroulantes (source : Configuration > Types de domaine, avec ajout possible)
        self::echoDomainTypeSelect(
            'internet_domain_type_id', self::getInternetDomainTypeId(),
            __('Type de domaine des domaines Internet', 'dnsmanager'),
            __('Type de domaine GLPI attribué aux domaines des fournisseurs Internet (OVH, Gandi). Laissé vide : le type « Internet », créé automatiquement s\'il n\'existe pas. Le « + » permet d\'en créer un.', 'dnsmanager'),
            __('Par défaut (« Internet »)', 'dnsmanager'),
            $canedit
        );
        self::echoDomainTypeSelect(
            'windowsdns_domain_type_id', self::getAdDomainTypeId(),
            __('Type de domaine des zones Windows / AD', 'dnsmanager'),
            __('Type de domaine GLPI attribué aux zones d\'un serveur DNS Windows / Active Directory, pour les distinguer des domaines Internet de même nom. Laissé vide : le type « DNS AD », créé automatiquement s\'il n\'existe pas. Le « + » permet d\'en créer un. Ce type doit être différent de celui des domaines Internet.', 'dnsmanager'),
            __('Par défaut (« DNS AD »)', 'dnsmanager'),
            $canedit
        );

        // Journal par compte : durée de conservation
        $retention = self::getSynclogRetentionDays();
        $helpRet = __('Nombre de jours pendant lesquels les passages de la tâche automatique sont conservés dans le journal de chaque hébergeur (de 1 à 3650, 90 par défaut). Les lignes plus anciennes sont supprimées par la tâche automatique. La ligne la plus récente de chaque hébergeur est toujours conservée.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Conservation du journal par hébergeur (jours)', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpRet) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<input type='number' min='1' max='3650' name='synclog_retention_days' class='form-control' style='max-width:150px' value='" . (int)$retention . "'>";
        } else {
            echo "<span class='form-control-plaintext'>" . (int)$retention . "</span>";
        }
        echo "</div></div>";

        // Journal par domaine : nombre de passages conservés
        $logDepth = self::getDomainLogDepth();
        $helpDepth = __('Nombre de passages de synchronisation conservés par domaine (de 1 à 1000, 20 par défaut). Réduire cette valeur supprime les plus anciens passages à la prochaine synchronisation ; l\'augmenter ne reconstitue pas l\'historique passé, seulement celui des prochaines synchronisations.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Profondeur du journal par domaine (passages conservés)', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpDepth) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<input type='number' min='1' max='1000' name='domain_log_depth' class='form-control' style='max-width:150px' value='" . (int)$logDepth . "'>";
        } else {
            echo "<span class='form-control-plaintext'>" . (int)$logDepth . "</span>";
        }
        echo "</div></div>";

        // Serveur DNS Windows : enregistrements dynamiques
        $importDyn = self::getWindowsImportDynamic();
        $helpDyn = __('Équipements et serveurs qui s\'inscrivent eux-mêmes dans le DNS (adresses obtenues par DHCP ou mises à jour dynamiques). Oui : ils sont importés comme les enregistrements statiques ; dans la zone d\'un domaine Active Directory, cela peut représenter beaucoup d\'enregistrements. Non : seuls les enregistrements statiques sont importés.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Importer les enregistrements dynamiques (serveur DNS Windows)', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpDyn) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<select name='windowsdns_import_dynamic' class='form-select' style='max-width:150px'>";
            echo "<option value='1'" . ($importDyn ? " selected" : "") . ">" . __('Yes') . "</option>";
            echo "<option value='0'" . (!$importDyn ? " selected" : "") . ">" . __('No') . "</option>";
            echo "</select>";
        } else {
            echo "<span class='form-control-plaintext'>" . ($importDyn ? __('Yes') : __('No')) . "</span>";
        }
        echo "</div></div>";

        // Champ domain_lock_timeout
        $lockTimeout = self::getConfig('domain_lock_timeout', 20);
        $helpLockTimeout = __('Délai maximal d\'attente lors d\'un conflit entre synchronisation et modification manuelle d\'un enregistrement DNS (modification bidirectionnelle). Défaut : 20s.', 'dnsmanager');
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo __('Timeout verrou domaine (secondes)', 'dnsmanager');
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($helpLockTimeout) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            echo "<input type='number' min='1' name='domain_lock_timeout' class='form-control' style='max-width:150px' value='" . htmlspecialchars($lockTimeout) . "'>";
        } else {
            echo "<span class='form-control-plaintext'>" . htmlspecialchars($lockTimeout) . "</span>";
        }
        echo "</div></div>";

        // Trouver l'ID de la tâche SyncAllAccounts
        $cronTask = $DB->request([
            'FROM'  => 'glpi_crontasks',
            'WHERE' => ['name' => 'SyncAllAccounts'],
        ])->current();
        $cronUrl = '/front/crontask.form.php' . ($cronTask ? '?id=' . (int)$cronTask['id'] : '');

        echo "<div class='alert alert-warning mb-3'>";
        echo "<i class='ti ti-alert-triangle me-2'></i>";
        echo __('La désinstallation du plugin supprime uniquement les données DNS (comptes, mappings, logs). Les blocs de champs personnalisés (Facturation, Administratif Domaine, etc.) et leurs données sont conservés.', 'dnsmanager');
        echo "</div>";

        echo "<div class='alert alert-info'>";
        echo "<i class='ti ti-info-circle me-2'></i>";
        echo __('La fréquence de synchronisation automatique est configurable dans', 'dnsmanager');
        echo " <a href='" . $cronUrl . "'>";
        echo __('Configuration → Actions automatiques → SyncAllAccounts', 'dnsmanager');
        echo "</a>.";
        echo "</div>";

        if ($canedit) {
            echo "<button type='submit' class='btn btn-primary mt-2'>";
            echo "<i class='ti ti-device-floppy me-1'></i>" . __('Enregistrer', 'dnsmanager');
            echo "</button>";
            echo "</form>";
        }

        echo "</div></div>";

        // Section cache
        echo "<div class='card mb-4'>";
        echo "<div class='card-header'><h3>" . __('Cache du plugin', 'dnsmanager') . "</h3></div>";
        echo "<div class='card-body'>";

        global $DB;
        $nbRecords = $DB->request(['FROM' => 'glpi_plugin_dnsmanager_records', 'COUNT' => 'id'])->current()['id'] ?? 0;
        echo "<p>" . sprintf(__('%d enregistrement(s) en cache.', 'dnsmanager'), $nbRecords) . "</p>";

        if ($canCache) {
            echo "<form method='post' action='" . \Plugin::getWebDir('dnsmanager') . "/front/config.php'>";
            echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
            echo Html::hidden('clear_cache', ['value' => 1]);
            echo "<button type='submit' class='btn btn-warning' onclick=\"return confirm('" . __('Vider le cache supprimera tous les mappings. La prochaine synchronisation recréera tout. Continuer?', 'dnsmanager') . "')\">";
            echo "<i class='ti ti-trash me-1'></i>" . __('Vider le cache', 'dnsmanager');
            echo "</button>";
            echo "</form>";
        }

        echo "</div></div>";
        echo "</div></div></div>";

        // Filet de sécurité : initialiser les tooltips Bootstrap si GLPI ne le fait pas déjà
        // automatiquement pour ce contenu (sans effet si déjà initialisés par le core).
        echo "<script>
        document.querySelectorAll('[data-bs-toggle=\"tooltip\"]').forEach(function(el) {
            if (window.bootstrap && !bootstrap.Tooltip.getInstance(el)) {
                new bootstrap.Tooltip(el);
            }
        });
        </script>";
    }

    /** Liste déroulante des types de domaine GLPI (avec le « + » d'ajout si les droits le permettent) */
    private static function echoDomainTypeSelect(string $field, int $current, string $label, string $help, string $emptyLabel, bool $canedit): void
    {
        echo "<div class='mb-3 row'>";
        echo "<label class='col-xxl-4 col-form-label'>";
        echo $label;
        echo " <i class='ti ti-info-circle text-muted' data-bs-toggle='tooltip' title='" . htmlspecialchars($help) . "'></i>";
        echo "</label>";
        echo "<div class='col-xxl-8'>";
        if ($canedit) {
            \Dropdown::show(\DomainType::class, [
                'name'                => $field,
                'value'               => $current,
                'display_emptychoice' => true,
                'emptylabel'          => $emptyLabel,
            ]);
        } else {
            echo "<span class='form-control-plaintext'>"
                . htmlspecialchars($current > 0 ? \Dropdown::getDropdownName('glpi_domaintypes', $current) : $emptyLabel) . "</span>";
        }
        echo "</div></div>";
    }
}
