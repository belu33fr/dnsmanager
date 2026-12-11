<?php

namespace GlpiPlugin\Dnsmanager;

/**
 * Date de renouvellement d'un domaine (bloc « Facturation » du plugin Champs supplémentaires).
 *
 * La synchro remplit ce champ UNE fois (expiration moins le préavis de facturation) et ne le modifie
 * plus ensuite : l'avancer d'un nombre d'années à chaque renouvellement facturé est donc une action
 * manuelle, qui n'est jamais écrasée par la synchro.
 */
final class Renewal
{
    public const TABLE     = 'glpi_plugin_fields_domainfacturations';
    public const FIELD     = 'datederenouvellementfield';
    public const MAX_YEARS = 20;

    /**
     * Ajoute des années à une date AAAA-MM-JJ en restant dans le même mois : le 29 février devient le
     * 28 février (ou le 29 si l'année d'arrivée est bissextile), jamais le 1er mars.
     */
    public static function addYears(string $date, int $years): string
    {
        $d     = new \DateTime(substr($date, 0, 10));
        $year  = (int)$d->format('Y') + $years;
        $month = (int)$d->format('n');
        $day   = (int)$d->format('j');
        $last  = (int)(new \DateTime(sprintf('%04d-%02d-01', $year, $month)))->format('t');
        $d->setDate($year, $month, min($day, $last));
        return $d->format('Y-m-d');
    }

    /**
     * Ajoute des années à la date de renouvellement d'un domaine.
     *
     * @return string la nouvelle date (AAAA-MM-JJ)
     * @throws \RuntimeException avec un message lisible si l'opération est impossible
     */
    public static function addToDomain(int $domainId, int $years): string
    {
        global $DB;

        if ($years < 1 || $years > self::MAX_YEARS) {
            throw new \RuntimeException(sprintf(__('Durée invalide : entre 1 et %d années.', 'dnsmanager'), self::MAX_YEARS));
        }

        $domain = new \Domain();
        if (!$domain->getFromDB($domainId)) {
            throw new \RuntimeException(__('Domaine introuvable.', 'dnsmanager'));
        }
        if (!$domain->canUpdateItem()) {
            throw new \RuntimeException(__('Droit insuffisant sur ce domaine.', 'dnsmanager'));
        }
        if (!$DB->tableExists(self::TABLE)) {
            throw new \RuntimeException(__("Le bloc « Facturation » n'existe pas.", 'dnsmanager'));
        }

        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['items_id' => $domainId, 'itemtype' => 'Domain']])->current();
        $old = $row ? trim((string)($row[self::FIELD] ?? '')) : '';
        if ($row === null || $old === '' || strpos($old, '0000') === 0) {
            throw new \RuntimeException(__("La date de renouvellement de ce domaine est vide : renseignez-la d'abord.", 'dnsmanager'));
        }

        $new = self::addYears($old, $years);
        $DB->update(self::TABLE, [self::FIELD => $new], ['id' => (int)$row['id']]);

        // Trace dans l'historique du domaine (le plugin Champs supplémentaires n'en écrit pas ici)
        try {
            \Log::history(
                $domainId,
                'Domain',
                [0, '', sprintf(__('Date de renouvellement : +%d an(s) (%s → %s)', 'dnsmanager'), $years, substr($old, 0, 10), $new)],
                '',
                \Log::HISTORY_LOG_SIMPLE_MESSAGE
            );
        } catch (\Throwable $e) {
            // l'historique est un confort : il ne doit pas faire échouer l'opération
        }

        return $new;
    }
}
