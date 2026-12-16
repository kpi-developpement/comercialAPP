<?php
/**
 * Tableau de bord : indicateurs de la période et séries des graphiques.
 * Une pièce de vente compte une fois validée ; les avoirs sont soustraits.
 */

function dashboard_get(): array
{
    $fin = q_date('dateFin') ?? date('Y') . '-12-31';
    $debut = q_date('dateDebut') ?? substr($fin, 0, 4) . '-01-01';
    $valides = STATUTS_VALIDES_SQL;
    $p = [$debut, $fin];

    $ca = money(DB::val("SELECT COALESCE(SUM(CASE WHEN d.type = 'FACTURE' THEN d.total_ht ELSE -d.total_ht END), 0) "
        . "FROM document_vente d WHERE d.type IN ('FACTURE','AVOIR') AND d.statut IN $valides AND d.date_document BETWEEN ? AND ?", $p));
    $cout = (float) DB::val("SELECT COALESCE(SUM(CASE WHEN d.type = 'FACTURE' THEN 1 ELSE -1 END * l.quantite * l.cout_unitaire), 0) "
        . "FROM document_vente_ligne l JOIN document_vente d ON d.id = l.document_id "
        . "WHERE d.type IN ('FACTURE','AVOIR') AND d.statut IN $valides AND d.date_document BETWEEN ? AND ?", $p);
    $marge = money($ca - $cout);
    $taux = $ca == 0 ? 0.0 : round($marge * 100 / $ca, 2);
    $nb = (int) DB::val("SELECT COUNT(*) FROM document_vente d WHERE d.type = 'FACTURE' AND d.statut IN $valides AND d.date_document BETWEEN ? AND ?", $p);
    $impayes = money(DB::val("SELECT COALESCE(SUM(d.total_ttc - d.montant_regle), 0) FROM document_vente d WHERE d.type = 'FACTURE' AND d.statut IN $valides"));

    $lundi = date('Y-m-d', strtotime('monday this week', strtotime(today())));
    $dimanche = date_add_days($lundi, 6);
    $semaine = money((float) DB::val("SELECT COALESCE(SUM(d.total_ttc - d.montant_regle), 0) FROM document_vente d "
            . "WHERE d.type = 'FACTURE' AND d.statut IN $valides AND d.date_echeance BETWEEN ? AND ?", [$lundi, $dimanche])
        + (float) DB::val("SELECT COALESCE(SUM(r.montant), 0) FROM reglement r WHERE r.sens = 'CLIENT' "
            . "AND r.statut IN ('EN_PORTEFEUILLE','REMIS_EN_BANQUE') AND r.date_echeance BETWEEN ? AND ?", [$lundi, $dimanche]));

    // CA des 12 mois se terminant au mois de fin
    $dernier = new DateTime(substr($fin, 0, 7) . '-01');
    $premier = (clone $dernier)->modify('-11 months');
    $rows = DB::all("SELECT DATE_FORMAT(d.date_document, '%Y-%m') AS label, "
        . "SUM(CASE WHEN d.type = 'FACTURE' THEN d.total_ht ELSE -d.total_ht END) AS valeur "
        . "FROM document_vente d WHERE d.type IN ('FACTURE','AVOIR') AND d.statut IN $valides "
        . "AND d.date_document BETWEEN ? AND ? GROUP BY DATE_FORMAT(d.date_document, '%Y-%m')",
        [$premier->format('Y-m-d'), $dernier->format('Y-m-t')]);
    $par = [];
    foreach ($rows as $r) {
        $par[$r['label']] = $r['valeur'];
    }
    $caParMois = [];
    for ($m = clone $premier; $m <= $dernier; $m->modify('+1 month')) {
        $label = $m->format('Y-m');
        $caParMois[] = ['label' => $label, 'valeur' => money($par[$label] ?? 0)];
    }

    $points = function (array $rows) {
        return array_map(function ($r) {
            return ['label' => $r['label'], 'valeur' => money($r['valeur'])];
        }, $rows);
    };
    $topClients = DB::all("SELECT MAX(d.tiers_nom) AS label, SUM(CASE WHEN d.type = 'FACTURE' THEN d.total_ht ELSE -d.total_ht END) AS valeur "
        . "FROM document_vente d WHERE d.type IN ('FACTURE','AVOIR') AND d.statut IN $valides AND d.date_document BETWEEN ? AND ? "
        . "GROUP BY d.tiers_id, d.tiers_nom ORDER BY valeur DESC LIMIT 10", $p);
    $topArticles = DB::all("SELECT CONCAT(COALESCE(CONCAT(l.article_code, ' – '), ''), l.designation) AS label, "
        . "SUM(CASE WHEN d.type = 'FACTURE' THEN l.montant_ht ELSE -l.montant_ht END) AS valeur "
        . "FROM document_vente_ligne l JOIN document_vente d ON d.id = l.document_id "
        . "WHERE d.type IN ('FACTURE','AVOIR') AND d.statut IN $valides AND d.date_document BETWEEN ? AND ? AND l.article_id IS NOT NULL "
        . "GROUP BY l.article_id, l.article_code, l.designation ORDER BY valeur DESC LIMIT 10", $p);

    $t = today();
    $ages = DB::all("SELECT CASE "
        . "WHEN DATEDIFF(?, COALESCE(d.date_echeance, d.date_document)) <= 30 THEN '0-30' "
        . "WHEN DATEDIFF(?, COALESCE(d.date_echeance, d.date_document)) <= 60 THEN '31-60' "
        . "WHEN DATEDIFF(?, COALESCE(d.date_echeance, d.date_document)) <= 90 THEN '61-90' "
        . "ELSE '90+' END AS label, SUM(d.total_ttc - d.montant_regle) AS valeur "
        . "FROM document_vente d WHERE d.type = 'FACTURE' AND d.statut IN $valides AND d.montant_regle < d.total_ttc GROUP BY label",
        [$t, $t, $t]);
    $parAge = [];
    foreach ($ages as $r) {
        $parAge[$r['label']] = $r['valeur'];
    }
    $impayesParAge = [];
    foreach (['0-30', '31-60', '61-90', '90+'] as $tr) {
        $impayesParAge[] = ['label' => $tr, 'valeur' => money($parAge[$tr] ?? 0)];
    }

    return [
        'dateDebut' => $debut,
        'dateFin' => $fin,
        'kpis' => [
            'chiffreAffairesHt' => $ca,
            'margeBrute' => $marge,
            'tauxMarge' => $taux,
            'nombreFactures' => $nb,
            'totalImpayes' => $impayes,
            'aEncaisserSemaine' => $semaine,
        ],
        'caParMois' => $caParMois,
        'topClients' => $points($topClients),
        'topArticles' => $points($topArticles),
        'impayesParAge' => $impayesParAge,
    ];
}
