USE gestion_agents;

-- Retain the legacy value during the migration, then convert it to "parc".
ALTER TABLE structures
    MODIFY type ENUM('direction','cellule','service','unite','parc','agence') NOT NULL;

UPDATE structures
SET type = 'parc'
WHERE type = 'unite';

-- MySQL may coerce an unsupported ENUM value to the empty error value when
-- strict mode is disabled. The newly submitted agency is the only blank type
-- in the current database and is restored here.
UPDATE structures
SET type = 'agence'
WHERE type = '';

ALTER TABLE structures
    MODIFY type ENUM('direction','cellule','service','parc','agence') NOT NULL;

CREATE OR REPLACE VIEW directions_cellules AS
SELECT id_structure AS id_direction, nom AS nom_direction,
       type AS type_structure, parent_id, actif
FROM structures
WHERE type IN ('direction', 'cellule', 'parc', 'agence');
