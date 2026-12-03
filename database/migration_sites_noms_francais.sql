USE gestion_agents;

UPDATE lieux_affectation
SET nom = CASE LOWER(TRIM(nom))
    WHEN 'libreville hq' THEN 'Siège de l’ANPN - Libreville'
    WHEN 'akanda np' THEN 'Parc National d’Akanda'
    WHEN 'pongara np' THEN 'Parc National de Pongara'
    WHEN 'monts de cristal np' THEN 'Parc National des Monts de Cristal'
    WHEN 'ivindo np' THEN 'Parc National de l’Ivindo'
    WHEN 'minkébé np' THEN 'Parc National de Minkébé'
    WHEN 'mwagna np' THEN 'Parc National de Mwagna'
    WHEN 'lopé np' THEN 'Parc National de la Lopé'
    WHEN 'waka np' THEN 'Parc National de Waka'
    WHEN 'birougou np' THEN 'Parc National de Birougou'
    WHEN 'moukalaba-doudou np' THEN 'Parc National de Moukalaba-Doudou'
    WHEN 'loango np' THEN 'Parc National de Loango'
    WHEN 'mayumba np' THEN 'Parc National de Mayumba'
    WHEN 'plateaux batéké np' THEN 'Parc National des Plateaux Batéké'
    ELSE nom
END
WHERE LOWER(TRIM(nom)) IN (
    'libreville hq',
    'akanda np',
    'pongara np',
    'monts de cristal np',
    'ivindo np',
    'minkébé np',
    'mwagna np',
    'lopé np',
    'waka np',
    'birougou np',
    'moukalaba-doudou np',
    'loango np',
    'mayumba np',
    'plateaux batéké np'
);
