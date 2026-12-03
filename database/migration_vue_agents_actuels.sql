USE gestion_agents;

CREATE OR REPLACE VIEW agents_actuels AS
SELECT pa.id_agent, pa.id_periode, pa.id_poste, pa.id_structure AS id_service,
       pa.id_type_contrat AS id_contrat, pa.id_lieu AS id_affectation,
       pa.id_statut, pa.date_debut, pa.date_fin,
       tc.libelle AS libelle_type_contrat,
       p.intitule AS libelle_poste,
       sa.libelle AS libelle_statut,
       CASE WHEN s.type = 'service' THEN s.nom ELSE NULL END AS nom_service,
       la.nom AS lieu_affectation
FROM periodes_agent AS pa
LEFT JOIN types_contrat AS tc ON tc.id_type_contrat = pa.id_type_contrat
LEFT JOIN postes AS p ON p.id_poste = pa.id_poste
LEFT JOIN statuts_agent AS sa ON sa.id_statut = pa.id_statut
LEFT JOIN structures AS s ON s.id_structure = pa.id_structure
LEFT JOIN lieux_affectation AS la ON la.id_lieu = pa.id_lieu
WHERE pa.date_fin IS NULL
  AND (
      (
          (pa.id_structure IS NOT NULL OR pa.id_poste IS NOT NULL
           OR pa.id_type_contrat IS NOT NULL OR pa.id_lieu IS NOT NULL)
          AND NOT EXISTS (
              SELECT 1 FROM periodes_agent AS newer
              WHERE newer.id_agent = pa.id_agent
                AND newer.date_fin IS NULL
                AND (newer.id_structure IS NOT NULL OR newer.id_poste IS NOT NULL
                     OR newer.id_type_contrat IS NOT NULL OR newer.id_lieu IS NOT NULL)
                AND (newer.date_debut > pa.date_debut
                     OR (newer.date_debut = pa.date_debut AND newer.id_periode > pa.id_periode))
          )
      )
      OR (
          NOT EXISTS (
              SELECT 1 FROM periodes_agent AS populated
              WHERE populated.id_agent = pa.id_agent
                AND populated.date_fin IS NULL
                AND (populated.id_structure IS NOT NULL OR populated.id_poste IS NOT NULL
                     OR populated.id_type_contrat IS NOT NULL OR populated.id_lieu IS NOT NULL)
          )
          AND NOT EXISTS (
              SELECT 1 FROM periodes_agent AS newer
              WHERE newer.id_agent = pa.id_agent
                AND newer.date_fin IS NULL
                AND (newer.date_debut > pa.date_debut
                     OR (newer.date_debut = pa.date_debut AND newer.id_periode > pa.id_periode))
          )
      )
  );
