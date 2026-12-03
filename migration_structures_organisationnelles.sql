-- Distingue les directions des cellules sans casser les directions existantes.
ALTER TABLE directions
    ADD COLUMN type_structure VARCHAR(20) NOT NULL DEFAULT 'direction' AFTER nom_direction;

-- Les lignes existantes restent des directions par defaut.
UPDATE directions
SET type_structure = 'direction'
WHERE type_structure IS NULL OR type_structure = '';

-- Les structures deja nommees "Cellule ..." sont converties automatiquement.
UPDATE directions
SET type_structure = 'cellule'
WHERE LOWER(TRIM(nom_direction)) LIKE 'cellule %';
