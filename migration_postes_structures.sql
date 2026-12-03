-- Permet de rattacher un poste a n'importe quelle structure existante.
ALTER TABLE postes
    ADD COLUMN id_structure BIGINT UNSIGNED DEFAULT NULL AFTER intitule,
    ADD KEY idx_poste_structure (id_structure),
    ADD CONSTRAINT fk_poste_structure FOREIGN KEY (id_structure)
        REFERENCES structures(id_structure) ON DELETE SET NULL;

-- Les postes existants restent non rattaches et peuvent etre associes depuis Parametres.
