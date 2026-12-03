-- Schéma unifié sans vues pour une nouvelle installation ANPN.
-- MySQL 8.0.16+ ou MariaDB 10.4+ / InnoDB.

-- Schéma cible complet pour un outil de gestion des agents.
-- Hypothèses : MySQL 8.0.16+ / InnoDB.
-- Les périodes professionnelles et familiales sont indépendantes.
-- À valider avec les règles métier et tester avant mise en production.

CREATE DATABASE IF NOT EXISTS gestion_agents
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gestion_agents;

CREATE TABLE revision_systeme (
    id_revision TINYINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    modifie_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_revision)
) ENGINE=InnoDB;

INSERT INTO revision_systeme (id_revision, revision)
VALUES (1, 0)
ON DUPLICATE KEY UPDATE id_revision = 1;

-- Organisation hiérarchique unifiée : direction, cellule, service, parc et agence.
CREATE TABLE structures (
    id_structure BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(150) NOT NULL,
    type ENUM('direction','cellule','service','parc','agence') NOT NULL,
    parent_id BIGINT UNSIGNED DEFAULT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_structure),
    UNIQUE KEY uq_structure_parent_nom (parent_id, nom),
    KEY idx_structure_parent (parent_id),
    CONSTRAINT fk_structure_parent FOREIGN KEY (parent_id)
        REFERENCES structures(id_structure) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO structures (nom, type, parent_id, actif)
SELECT donnees.nom, donnees.type, NULL, TRUE
FROM (
    SELECT 'Secrétariat Exécutif' AS nom, 'agence' AS type
    UNION ALL SELECT 'Parc National d’Akanda', 'parc'
    UNION ALL SELECT 'Parc National de Pongara', 'parc'
    UNION ALL SELECT 'Parc National des Monts de Cristal', 'parc'
    UNION ALL SELECT 'Parc National de l’Ivindo', 'parc'
    UNION ALL SELECT 'Parc National de Minkébé', 'parc'
    UNION ALL SELECT 'Parc National de Mwagna', 'parc'
    UNION ALL SELECT 'Parc National de la Lopé', 'parc'
    UNION ALL SELECT 'Parc National de Waka', 'parc'
    UNION ALL SELECT 'Parc National de Birougou', 'parc'
    UNION ALL SELECT 'Parc National de Moukalaba-Doudou', 'parc'
    UNION ALL SELECT 'Parc National de Loango', 'parc'
    UNION ALL SELECT 'Parc National de Mayumba', 'parc'
    UNION ALL SELECT 'Parc National des Plateaux Batéké', 'parc'
) AS donnees
WHERE NOT EXISTS (
    SELECT 1
    FROM structures AS existante
    WHERE existante.nom = donnees.nom
      AND existante.type = donnees.type
      AND existante.parent_id IS NULL
);

CREATE TABLE postes (
    id_poste BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    intitule VARCHAR(150) NOT NULL,
    id_structure BIGINT UNSIGNED DEFAULT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_poste),
    UNIQUE KEY uq_poste_intitule (intitule),
    KEY idx_poste_structure (id_structure),
    CONSTRAINT fk_poste_structure FOREIGN KEY (id_structure)
        REFERENCES structures(id_structure) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE types_contrat (
    id_type_contrat SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle VARCHAR(100) NOT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_type_contrat),
    UNIQUE KEY uq_type_contrat_libelle (libelle)
) ENGINE=InnoDB;

CREATE TABLE statuts_agent (
    id_statut SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle VARCHAR(100) NOT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_statut),
    UNIQUE KEY uq_statut_libelle (libelle)
) ENGINE=InnoDB;

CREATE TABLE lieux_affectation (
    id_lieu BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(150) NOT NULL,
    latitude DECIMAL(9,6) DEFAULT NULL,
    longitude DECIMAL(9,6) DEFAULT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_lieu),
    UNIQUE KEY uq_lieu_nom (nom),
    CONSTRAINT chk_lieu_latitude CHECK (latitude IS NULL OR latitude BETWEEN -90 AND 90),
    CONSTRAINT chk_lieu_longitude CHECK (longitude IS NULL OR longitude BETWEEN -180 AND 180)
) ENGINE=InnoDB;

CREATE TABLE agents (
    id_agent BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    matricule VARCHAR(50) DEFAULT NULL,
    nom VARCHAR(150) NOT NULL,
    prenom VARCHAR(150) NOT NULL,
    date_naissance DATE DEFAULT NULL,
    lieu_naissance VARCHAR(150) DEFAULT NULL,
    sexe ENUM('F','M','autre','non_renseigne') DEFAULT NULL,
    nationalite VARCHAR(100) DEFAULT NULL,
    numero_carte_professionnelle VARCHAR(100) DEFAULT NULL,
    telephone VARCHAR(30) DEFAULT NULL,
    email VARCHAR(254) DEFAULT NULL,
    adresse VARCHAR(500) DEFAULT NULL,
    date_entree DATE DEFAULT NULL,
    photo_chemin VARCHAR(1024) DEFAULT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_agent),
    UNIQUE KEY uq_agent_matricule (matricule),
    KEY idx_agent_nom_prenom (nom, prenom),
    KEY idx_agent_email (email)
) ENGINE=InnoDB;

-- Historique de carrière et d'affectation professionnelle.
CREATE TABLE periodes_agent (
    id_periode BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    id_structure BIGINT UNSIGNED DEFAULT NULL,
    id_poste BIGINT UNSIGNED DEFAULT NULL,
    id_type_contrat SMALLINT UNSIGNED DEFAULT NULL,
    id_statut SMALLINT UNSIGNED DEFAULT NULL,
    id_lieu BIGINT UNSIGNED DEFAULT NULL,
    date_debut DATE NOT NULL,
    date_fin DATE DEFAULT NULL,
    commentaire VARCHAR(500) DEFAULT NULL,
    PRIMARY KEY (id_periode),
    KEY idx_periode_agent_dates (id_agent, date_debut, date_fin),
    KEY idx_periode_structure_dates (id_structure, date_debut, date_fin),
    KEY idx_periode_poste (id_poste),
    KEY idx_periode_type_contrat (id_type_contrat),
    KEY idx_periode_statut (id_statut),
    KEY idx_periode_lieu (id_lieu),
    CONSTRAINT fk_periode_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE,
    CONSTRAINT fk_periode_structure FOREIGN KEY (id_structure)
        REFERENCES structures(id_structure) ON DELETE SET NULL,
    CONSTRAINT fk_periode_poste FOREIGN KEY (id_poste)
        REFERENCES postes(id_poste) ON DELETE SET NULL,
    CONSTRAINT fk_periode_type_contrat FOREIGN KEY (id_type_contrat)
        REFERENCES types_contrat(id_type_contrat) ON DELETE SET NULL,
    CONSTRAINT fk_periode_statut FOREIGN KEY (id_statut)
        REFERENCES statuts_agent(id_statut) ON DELETE SET NULL,
    CONSTRAINT fk_periode_lieu FOREIGN KEY (id_lieu)
        REFERENCES lieux_affectation(id_lieu) ON DELETE SET NULL,
    CONSTRAINT chk_periode_dates CHECK (date_fin IS NULL OR date_fin >= date_debut)
) ENGINE=InnoDB;

-- Référentiel et historique de la situation familiale de chaque agent.
CREATE TABLE situations_familiales (
    id_situation SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle VARCHAR(100) NOT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_situation),
    UNIQUE KEY uq_situation_libelle (libelle)
) ENGINE=InnoDB;

INSERT INTO situations_familiales (libelle)
SELECT donnees.libelle
FROM (
    SELECT 'Marié(e)' AS libelle
    UNION ALL SELECT 'Célibataire'
    UNION ALL SELECT 'Divorcé(e)'
) AS donnees
WHERE NOT EXISTS (
    SELECT 1
    FROM situations_familiales AS existante
    WHERE existante.libelle = donnees.libelle
);

CREATE TABLE historique_situation_familiale (
    id_historique BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    id_situation SMALLINT UNSIGNED NOT NULL,
    date_debut DATE NOT NULL,
    date_fin DATE DEFAULT NULL,
    commentaire VARCHAR(300) DEFAULT NULL,
    PRIMARY KEY (id_historique),
    KEY idx_hist_familial_agent_dates (id_agent, date_debut, date_fin),
    KEY idx_hist_familial_situation (id_situation),
    CONSTRAINT fk_hist_familial_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE,
    CONSTRAINT fk_hist_familial_situation FOREIGN KEY (id_situation)
        REFERENCES situations_familiales(id_situation) ON DELETE RESTRICT,
    CONSTRAINT chk_hist_familial_dates
        CHECK (date_fin IS NULL OR date_fin >= date_debut)
) ENGINE=InnoDB;

-- Données du conjoint ; plusieurs unions peuvent être conservées dans le temps.
CREATE TABLE conjoints_agent (
    id_conjoint BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    nom VARCHAR(150) NOT NULL,
    prenom VARCHAR(150) NOT NULL,
    telephone VARCHAR(30) DEFAULT NULL,
    profession VARCHAR(150) DEFAULT NULL,
    date_debut_union DATE DEFAULT NULL,
    date_fin_union DATE DEFAULT NULL,
    PRIMARY KEY (id_conjoint),
    KEY idx_conjoint_agent_dates (id_agent, date_debut_union, date_fin_union),
    CONSTRAINT fk_conjoint_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE,
    CONSTRAINT chk_conjoint_dates CHECK (
        date_fin_union IS NULL OR date_debut_union IS NULL
        OR date_fin_union >= date_debut_union
    )
) ENGINE=InnoDB;

-- Parents/tuteurs : une ligne par personne connue et par agent.
CREATE TABLE parents_agent (
    id_parent BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    lien_parent ENUM('pere','mere','tuteur','autre') NOT NULL,
    nom VARCHAR(150) NOT NULL,
    prenom VARCHAR(150) NOT NULL,
    telephone VARCHAR(30) DEFAULT NULL,
    profession VARCHAR(150) DEFAULT NULL,
    PRIMARY KEY (id_parent),
    UNIQUE KEY uq_parent_agent_lien (id_agent, lien_parent),
    CONSTRAINT fk_parent_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE enfants_agent (
    id_enfant BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    nom VARCHAR(150) NOT NULL,
    prenom VARCHAR(150) NOT NULL,
    sexe ENUM('F','M','autre','non_renseigne') DEFAULT NULL,
    date_naissance DATE DEFAULT NULL,
    lieu_naissance VARCHAR(150) DEFAULT NULL,
    PRIMARY KEY (id_enfant),
    KEY idx_enfant_agent (id_agent),
    CONSTRAINT fk_enfant_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE types_document (
    id_type_document SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle VARCHAR(100) NOT NULL,
    PRIMARY KEY (id_type_document),
    UNIQUE KEY uq_type_document_libelle (libelle)
) ENGINE=InnoDB;

CREATE TABLE documents_agent (
    id_document BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    id_type_document SMALLINT UNSIGNED DEFAULT NULL,
    nom_original VARCHAR(255) NOT NULL,
    chemin_stockage VARCHAR(1024) NOT NULL,
    mime_type VARCHAR(150) DEFAULT NULL,
    taille_octets BIGINT UNSIGNED DEFAULT NULL,
    empreinte_sha256 CHAR(64) DEFAULT NULL,
    ajoute_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_document),
    KEY idx_document_agent_date (id_agent, ajoute_le),
    KEY idx_document_type (id_type_document),
    CONSTRAINT fk_document_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE,
    CONSTRAINT fk_document_type FOREIGN KEY (id_type_document)
        REFERENCES types_document(id_type_document) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE roles (
    id_role SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(80) NOT NULL,
    description VARCHAR(300) DEFAULT NULL,
    PRIMARY KEY (id_role),
    UNIQUE KEY uq_role_nom (nom)
) ENGINE=InnoDB;

CREATE TABLE utilisateurs (
    id_utilisateur BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(150) NOT NULL,
    prenom VARCHAR(150) NOT NULL,
    email VARCHAR(254) NOT NULL,
    mot_de_passe_hash VARCHAR(255) NOT NULL,
    id_role SMALLINT UNSIGNED NOT NULL,
    actif BOOLEAN NOT NULL DEFAULT TRUE,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_utilisateur),
    UNIQUE KEY uq_utilisateur_email (email),
    KEY idx_utilisateur_role (id_role),
    CONSTRAINT fk_utilisateur_role FOREIGN KEY (id_role)
        REFERENCES roles(id_role) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Journal de traçabilité. Les détails JSON ne doivent pas contenir de secrets.
CREATE TABLE journal_audit (
    id_evenement BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_utilisateur BIGINT UNSIGNED DEFAULT NULL,
    email_utilisateur VARCHAR(254) DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    type_cible VARCHAR(100) DEFAULT NULL,
    id_cible BIGINT UNSIGNED DEFAULT NULL,
    details JSON DEFAULT NULL,
    adresse_ip VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_evenement),
    KEY idx_audit_date (cree_le),
    KEY idx_audit_utilisateur_date (id_utilisateur, cree_le),
    KEY idx_audit_cible (type_cible, id_cible),
    CONSTRAINT fk_audit_utilisateur FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateurs(id_utilisateur) ON DELETE SET NULL
) ENGINE=InnoDB;

-- La situation familiale courante se lit dans historique_situation_familiale
-- avec date_fin IS NULL (et la période professionnelle courante dans periodes_agent).
-- Garantir une seule ligne courante et interdire les chevauchements de périodes
-- par agent dans le code applicatif ou via des transactions/verrous : un CHECK
-- MySQL ne peut pas contrôler les chevauchements entre plusieurs lignes.
-- nombre_enfant n'est pas stocké : compter les lignes de enfants_agent.
-- Formations, équipements et avantages sont stockés dans des tables spécialisées.


-- Modules applicatifs complémentaires.

ALTER TABLE enfants_agent
    ADD COLUMN ordre_enfant INT UNSIGNED NOT NULL DEFAULT 0 AFTER id_agent,
    ADD UNIQUE KEY uq_enfant_agent_ordre (id_agent, ordre_enfant);

ALTER TABLE documents_agent
    ADD COLUMN nom_doc VARCHAR(255) DEFAULT NULL AFTER id_agent,
    ADD COLUMN type_doc VARCHAR(150) DEFAULT NULL AFTER nom_doc,
    ADD COLUMN adresse_url VARCHAR(1024) DEFAULT NULL AFTER chemin_stockage,
    ADD COLUMN televerse_par BIGINT UNSIGNED DEFAULT NULL,
    ADD KEY idx_document_televerse_par (televerse_par),
    CHANGE COLUMN mime_type type_mime VARCHAR(150) DEFAULT NULL,
    ADD CONSTRAINT fk_document_televerse_par FOREIGN KEY (televerse_par)
        REFERENCES utilisateurs(id_utilisateur) ON DELETE SET NULL;

ALTER TABLE types_contrat
    ADD COLUMN id_poste BIGINT UNSIGNED DEFAULT NULL,
    ADD COLUMN id_service BIGINT UNSIGNED DEFAULT NULL,
    ADD KEY idx_type_contrat_poste (id_poste),
    ADD KEY idx_type_contrat_service (id_service),
    ADD CONSTRAINT fk_type_contrat_poste FOREIGN KEY (id_poste)
        REFERENCES postes(id_poste) ON DELETE SET NULL,
    ADD CONSTRAINT fk_type_contrat_service FOREIGN KEY (id_service)
        REFERENCES structures(id_structure) ON DELETE SET NULL;

ALTER TABLE lieux_affectation
    ADD COLUMN couleur VARCHAR(7) DEFAULT NULL;

ALTER TABLE journal_audit
    ADD COLUMN cle_session CHAR(64) DEFAULT NULL,
    CHANGE COLUMN user_agent agent_utilisateur VARCHAR(255) DEFAULT NULL,
    ADD KEY idx_audit_session_date (cle_session, cree_le);

CREATE TABLE permissions (
    id_permission INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom_permission VARCHAR(120) NOT NULL,
    description TEXT DEFAULT NULL,
    PRIMARY KEY (id_permission),
    UNIQUE KEY uq_permissions_nom (nom_permission)
) ENGINE=InnoDB;

CREATE TABLE roles_permissions (
    id_role SMALLINT UNSIGNED NOT NULL,
    id_permission INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_role, id_permission),
    KEY idx_roles_permissions_permission (id_permission),
    CONSTRAINT fk_roles_permissions_role FOREIGN KEY (id_role)
        REFERENCES roles(id_role) ON DELETE CASCADE,
    CONSTRAINT fk_roles_permissions_permission FOREIGN KEY (id_permission)
        REFERENCES permissions(id_permission) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE formations (
    id_formation BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    intitule VARCHAR(255) NOT NULL,
    organisme VARCHAR(255) DEFAULT NULL,
    date_debut DATE NOT NULL,
    date_fin DATE DEFAULT NULL,
    PRIMARY KEY (id_formation),
    KEY idx_formations_agent_dates (id_agent, date_debut, date_fin),
    CONSTRAINT fk_formations_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE equipements (
    id_equipement BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    categorie VARCHAR(100) NOT NULL,
    designation VARCHAR(255) NOT NULL,
    date_attribution DATE DEFAULT NULL,
    date_retrait DATE DEFAULT NULL,
    PRIMARY KEY (id_equipement),
    KEY idx_equipements_agent_dates (id_agent, date_attribution, date_retrait),
    CONSTRAINT fk_equipements_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE avantages (
    id_avantage BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle_avantage VARCHAR(255) NOT NULL,
    PRIMARY KEY (id_avantage),
    UNIQUE KEY uq_avantages_libelle (libelle_avantage)
) ENGINE=InnoDB;

CREATE TABLE agents_avantages (
    id_attribution BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agent BIGINT UNSIGNED NOT NULL,
    id_avantage BIGINT UNSIGNED NOT NULL,
    date_attribution DATE NOT NULL,
    date_retrait DATE DEFAULT NULL,
    PRIMARY KEY (id_attribution),
    KEY idx_agents_avantages_agent (id_agent),
    KEY idx_agents_avantages_avantage (id_avantage),
    CONSTRAINT fk_agents_avantages_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE,
    CONSTRAINT fk_agents_avantages_avantage FOREIGN KEY (id_avantage)
        REFERENCES avantages(id_avantage) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Situation courante dénormalisée et maintenue par triggers pour accélérer
-- les listes et tableaux de bord sans créer de vue SQL.
CREATE TABLE agents_actuels (
    id_agent BIGINT UNSIGNED NOT NULL,
    id_periode BIGINT UNSIGNED NOT NULL,
    id_poste BIGINT UNSIGNED DEFAULT NULL,
    id_structure BIGINT UNSIGNED DEFAULT NULL,
    id_contrat SMALLINT UNSIGNED DEFAULT NULL,
    id_affectation BIGINT UNSIGNED DEFAULT NULL,
    id_statut SMALLINT UNSIGNED DEFAULT NULL,
    date_debut DATE NOT NULL,
    date_fin DATE DEFAULT NULL,
    libelle_type_contrat VARCHAR(100) DEFAULT NULL,
    libelle_poste VARCHAR(150) DEFAULT NULL,
    libelle_statut VARCHAR(100) DEFAULT NULL,
    nom_service VARCHAR(150) DEFAULT NULL,
    lieu_affectation VARCHAR(150) DEFAULT NULL,
    PRIMARY KEY (id_agent),
    KEY idx_agents_actuels_poste (id_poste),
    KEY idx_agents_actuels_structure (id_structure),
    KEY idx_agents_actuels_contrat (id_contrat),
    KEY idx_agents_actuels_affectation (id_affectation),
    KEY idx_agents_actuels_statut (id_statut),
    KEY idx_agents_actuels_dates (date_debut, date_fin),
    CONSTRAINT fk_agents_actuels_agent FOREIGN KEY (id_agent)
        REFERENCES agents(id_agent) ON DELETE CASCADE
) ENGINE=InnoDB;

DELIMITER $$

CREATE PROCEDURE actualiser_agent_actuel(IN p_id_agent BIGINT UNSIGNED)
BEGIN
    DELETE FROM agents_actuels WHERE id_agent = p_id_agent;

    INSERT INTO agents_actuels (
        id_agent, id_periode, id_poste, id_structure, id_contrat, id_affectation,
        id_statut, date_debut, date_fin, libelle_type_contrat, libelle_poste,
        libelle_statut, nom_service, lieu_affectation
    )
    SELECT pa.id_agent, pa.id_periode, pa.id_poste, pa.id_structure,
           pa.id_type_contrat, pa.id_lieu, pa.id_statut, pa.date_debut,
           pa.date_fin, tc.libelle, p.intitule, sa.libelle,
           CASE WHEN s.type = 'service' THEN s.nom ELSE NULL END, la.nom
    FROM periodes_agent AS pa
    LEFT JOIN types_contrat AS tc ON tc.id_type_contrat = pa.id_type_contrat
    LEFT JOIN postes AS p ON p.id_poste = pa.id_poste
    LEFT JOIN statuts_agent AS sa ON sa.id_statut = pa.id_statut
    LEFT JOIN structures AS s ON s.id_structure = pa.id_structure
    LEFT JOIN lieux_affectation AS la ON la.id_lieu = pa.id_lieu
    WHERE pa.id_agent = p_id_agent AND pa.date_fin IS NULL
    ORDER BY (pa.id_structure IS NOT NULL OR pa.id_poste IS NOT NULL
              OR pa.id_type_contrat IS NOT NULL OR pa.id_lieu IS NOT NULL) DESC,
             pa.date_debut DESC, pa.id_periode DESC
    LIMIT 1;
END$$

CREATE PROCEDURE reconstruire_agents_actuels()
BEGIN
    DELETE FROM agents_actuels;

    INSERT INTO agents_actuels (
        id_agent, id_periode, id_poste, id_structure, id_contrat, id_affectation,
        id_statut, date_debut, date_fin, libelle_type_contrat, libelle_poste,
        libelle_statut, nom_service, lieu_affectation
    )
    SELECT pa.id_agent, pa.id_periode, pa.id_poste, pa.id_structure,
           pa.id_type_contrat, pa.id_lieu, pa.id_statut, pa.date_debut,
           pa.date_fin, tc.libelle, p.intitule, sa.libelle,
           CASE WHEN s.type = 'service' THEN s.nom ELSE NULL END, la.nom
    FROM (
        SELECT periode.*,
               ROW_NUMBER() OVER (
                   PARTITION BY periode.id_agent
                   ORDER BY (periode.id_structure IS NOT NULL
                             OR periode.id_poste IS NOT NULL
                             OR periode.id_type_contrat IS NOT NULL
                             OR periode.id_lieu IS NOT NULL) DESC,
                            periode.date_debut DESC, periode.id_periode DESC
               ) AS rang
        FROM periodes_agent AS periode
        WHERE periode.date_fin IS NULL
    ) AS pa
    LEFT JOIN types_contrat AS tc ON tc.id_type_contrat = pa.id_type_contrat
    LEFT JOIN postes AS p ON p.id_poste = pa.id_poste
    LEFT JOIN statuts_agent AS sa ON sa.id_statut = pa.id_statut
    LEFT JOIN structures AS s ON s.id_structure = pa.id_structure
    LEFT JOIN lieux_affectation AS la ON la.id_lieu = pa.id_lieu
    WHERE pa.rang = 1;
END$$

CREATE TRIGGER periodes_agent_apres_insertion
AFTER INSERT ON periodes_agent
FOR EACH ROW
BEGIN
    CALL actualiser_agent_actuel(NEW.id_agent);
END$$

CREATE TRIGGER periodes_agent_apres_modification
AFTER UPDATE ON periodes_agent
FOR EACH ROW
BEGIN
    CALL actualiser_agent_actuel(NEW.id_agent);
    IF OLD.id_agent <> NEW.id_agent THEN
        CALL actualiser_agent_actuel(OLD.id_agent);
    END IF;
END$$

CREATE TRIGGER periodes_agent_apres_suppression
AFTER DELETE ON periodes_agent
FOR EACH ROW
BEGIN
    CALL actualiser_agent_actuel(OLD.id_agent);
END$$

CREATE TRIGGER postes_apres_modification
AFTER UPDATE ON postes
FOR EACH ROW
BEGIN
    IF NOT (NEW.intitule <=> OLD.intitule) THEN
        UPDATE agents_actuels SET libelle_poste = NEW.intitule
        WHERE id_poste = NEW.id_poste;
    END IF;
END$$

CREATE TRIGGER contrats_apres_modification
AFTER UPDATE ON types_contrat
FOR EACH ROW
BEGIN
    IF NOT (NEW.libelle <=> OLD.libelle) THEN
        UPDATE agents_actuels SET libelle_type_contrat = NEW.libelle
        WHERE id_contrat = NEW.id_type_contrat;
    END IF;
END$$

CREATE TRIGGER statuts_agent_apres_modification
AFTER UPDATE ON statuts_agent
FOR EACH ROW
BEGIN
    IF NOT (NEW.libelle <=> OLD.libelle) THEN
        UPDATE agents_actuels SET libelle_statut = NEW.libelle
        WHERE id_statut = NEW.id_statut;
    END IF;
END$$

CREATE TRIGGER lieux_affectation_apres_modification
AFTER UPDATE ON lieux_affectation
FOR EACH ROW
BEGIN
    IF NOT (NEW.nom <=> OLD.nom) THEN
        UPDATE agents_actuels SET lieu_affectation = NEW.nom
        WHERE id_affectation = NEW.id_lieu;
    END IF;
END$$

CREATE TRIGGER structures_apres_modification
AFTER UPDATE ON structures
FOR EACH ROW
BEGIN
    IF NOT (NEW.nom <=> OLD.nom) OR NOT (NEW.type <=> OLD.type) THEN
        UPDATE agents_actuels
        SET nom_service = CASE WHEN NEW.type = 'service' THEN NEW.nom ELSE NULL END
        WHERE id_structure = NEW.id_structure;
    END IF;
END$$

DELIMITER ;
