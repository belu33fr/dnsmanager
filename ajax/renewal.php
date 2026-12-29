<?php

use GlpiPlugin\Dnsmanager\Renewal;

include('../../../inc/includes.php');

plugin_dnsmanager_requireDependencies();

Session::checkLoginUser();
header('Content-Type: application/json');

try {
    // Droit de GLPI sur les domaines (et non un droit du plugin) : la date de renouvellement est une
    // donnée de facturation du domaine, modifiable par toute personne autorisée à modifier le domaine.
    if (!\Domain::canUpdate()) {
        throw new \RuntimeException(__('Droit insuffisant sur ce domaine.', 'dnsmanager'));
    }
    $new = Renewal::addToDomain((int)($_POST['domain_id'] ?? 0), (int)($_POST['years'] ?? 0));
    echo json_encode(['success' => true, 'date' => $new['renewal'], 'expiration' => $new['expiration']]);
} catch (\Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
