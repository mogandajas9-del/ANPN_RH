UPDATE roles
SET description = CASE nom
    WHEN 'Administrateur' THEN 'Accès total au système.'
    WHEN 'Utilisateur' THEN 'Ajout, modification et suppression des données autorisées.'
    WHEN 'Lecteur' THEN 'Lecture seule.'
END
WHERE nom IN ('Administrateur', 'Utilisateur', 'Lecteur');
