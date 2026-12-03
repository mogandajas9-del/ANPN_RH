-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1
-- Généré le : jeu. 03 déc. 2026 à 17:00
-- Version du serveur : 10.4.32-MariaDB
-- Version de PHP : 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `gestion_agents`
--

DELIMITER $$
--
-- Procédures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `actualiser_agent_actuel` (IN `p_id_agent` BIGINT UNSIGNED)   BEGIN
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

CREATE DEFINER=`root`@`localhost` PROCEDURE `reconstruire_agents_actuels` ()   BEGIN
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

DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `agents`
--

CREATE TABLE `agents` (
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `matricule` varchar(50) DEFAULT NULL,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) NOT NULL,
  `date_naissance` date DEFAULT NULL,
  `lieu_naissance` varchar(150) DEFAULT NULL,
  `sexe` enum('F','M','autre','non_renseigne') DEFAULT NULL,
  `nationalite` varchar(100) DEFAULT NULL,
  `numero_carte_professionnelle` varchar(100) DEFAULT NULL,
  `telephone` varchar(30) DEFAULT NULL,
  `email` varchar(254) DEFAULT NULL,
  `adresse` varchar(500) DEFAULT NULL,
  `date_entree` date DEFAULT NULL,
  `photo_chemin` varchar(1024) DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1,
  `cree_le` datetime NOT NULL DEFAULT current_timestamp(),
  `modifie_le` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `agents`
--

INSERT INTO `agents` (`id_agent`, `matricule`, `nom`, `prenom`, `date_naissance`, `lieu_naissance`, `sexe`, `nationalite`, `numero_carte_professionnelle`, `telephone`, `email`, `adresse`, `date_entree`, `photo_chemin`, `actif`, `cree_le`, `modifie_le`) VALUES
(1, NULL, 'KAMBAMONGO', 'Veronique', '1972-05-30', 'Mbigou', 'F', 'Gabonaise', NULL, '074 34 63 60', NULL, 'Libreville', '2026-12-03', NULL, 1, '2026-12-03 09:45:03', '2026-12-03 09:45:03');

-- --------------------------------------------------------

--
-- Structure de la table `agents_actuels`
--

CREATE TABLE `agents_actuels` (
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `id_periode` bigint(20) UNSIGNED NOT NULL,
  `id_poste` bigint(20) UNSIGNED DEFAULT NULL,
  `id_structure` bigint(20) UNSIGNED DEFAULT NULL,
  `id_contrat` smallint(5) UNSIGNED DEFAULT NULL,
  `id_affectation` bigint(20) UNSIGNED DEFAULT NULL,
  `id_statut` smallint(5) UNSIGNED DEFAULT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date DEFAULT NULL,
  `libelle_type_contrat` varchar(100) DEFAULT NULL,
  `libelle_poste` varchar(150) DEFAULT NULL,
  `libelle_statut` varchar(100) DEFAULT NULL,
  `nom_service` varchar(150) DEFAULT NULL,
  `lieu_affectation` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `agents_actuels`
--

INSERT INTO `agents_actuels` (`id_agent`, `id_periode`, `id_poste`, `id_structure`, `id_contrat`, `id_affectation`, `id_statut`, `date_debut`, `date_fin`, `libelle_type_contrat`, `libelle_poste`, `libelle_statut`, `nom_service`, `lieu_affectation`) VALUES
(1, 1, NULL, 24, NULL, NULL, 1, '2026-12-03', NULL, NULL, NULL, 'Inactif', 'Gestion du Personnel', NULL);

-- --------------------------------------------------------

--
-- Structure de la table `agents_avantages`
--

CREATE TABLE `agents_avantages` (
  `id_attribution` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `id_avantage` bigint(20) UNSIGNED NOT NULL,
  `date_attribution` date NOT NULL,
  `date_retrait` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `avantages`
--

CREATE TABLE `avantages` (
  `id_avantage` bigint(20) UNSIGNED NOT NULL,
  `libelle_avantage` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `conjoints_agent`
--

CREATE TABLE `conjoints_agent` (
  `id_conjoint` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) NOT NULL,
  `telephone` varchar(30) DEFAULT NULL,
  `profession` varchar(150) DEFAULT NULL,
  `date_debut_union` date DEFAULT NULL,
  `date_fin_union` date DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Structure de la table `documents_agent`
--

CREATE TABLE `documents_agent` (
  `id_document` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `nom_doc` varchar(255) DEFAULT NULL,
  `type_doc` varchar(150) DEFAULT NULL,
  `id_type_document` smallint(5) UNSIGNED DEFAULT NULL,
  `nom_original` varchar(255) NOT NULL,
  `chemin_stockage` varchar(1024) NOT NULL,
  `adresse_url` varchar(1024) DEFAULT NULL,
  `type_mime` varchar(150) DEFAULT NULL,
  `taille_octets` bigint(20) UNSIGNED DEFAULT NULL,
  `empreinte_sha256` char(64) DEFAULT NULL,
  `ajoute_le` datetime NOT NULL DEFAULT current_timestamp(),
  `televerse_par` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `documents_agent`
--

INSERT INTO `documents_agent` (`id_document`, `id_agent`, `nom_doc`, `type_doc`, `id_type_document`, `nom_original`, `chemin_stockage`, `adresse_url`, `type_mime`, `taille_octets`, `empreinte_sha256`, `ajoute_le`, `televerse_par`) VALUES
(1, 1, 'Contrat physique', 'Contrat physique', 9, 'cdd.pdf', 'uploads/agents/kambamongo-veronique/contrat_physique_66ce9122d45b3e68.pdf', 'uploads/agents/kambamongo-veronique/contrat_physique_66ce9122d45b3e68.pdf', 'application/pdf', 982097, 'eef3b694eb0dcf20b868cb1796206f9ff2c757907ee9a39d552ceeb2821c92ac', '2026-12-03 13:10:05', NULL),
(2, 1, 'Contrat physique', 'Contrat physique', 9, 'cdi.pdf', 'uploads/agents/kambamongo-veronique/contrat_physique_95682b86468da8f7.pdf', 'uploads/agents/kambamongo-veronique/contrat_physique_95682b86468da8f7.pdf', 'application/pdf', 1003419, '53066bbe0375b280b2c597bd10ade818542dbe2cad28b52d908f6a5faa3c88aa', '2026-12-03 13:11:57', NULL);

-- --------------------------------------------------------

--
-- Structure de la table `enfants_agent`
--

CREATE TABLE `enfants_agent` (
  `id_enfant` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `ordre_enfant` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) NOT NULL,
  `sexe` enum('F','M','autre','non_renseigne') DEFAULT NULL,
  `date_naissance` date DEFAULT NULL,
  `lieu_naissance` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `equipements`
--

CREATE TABLE `equipements` (
  `id_equipement` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `categorie` varchar(100) NOT NULL,
  `designation` varchar(255) NOT NULL,
  `date_attribution` date DEFAULT NULL,
  `date_retrait` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `formations`
--

CREATE TABLE `formations` (
  `id_formation` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `intitule` varchar(255) NOT NULL,
  `organisme` varchar(255) DEFAULT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `historique_situation_familiale`
--

CREATE TABLE `historique_situation_familiale` (
  `id_historique` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `id_situation` smallint(5) UNSIGNED NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date DEFAULT NULL,
  `commentaire` varchar(300) DEFAULT NULL
) ;

--
-- Déchargement des données de la table `historique_situation_familiale`
--

INSERT INTO `historique_situation_familiale` (`id_historique`, `id_agent`, `id_situation`, `date_debut`, `date_fin`, `commentaire`) VALUES
(1, 1, 5, '2026-12-03', NULL, NULL);

-- --------------------------------------------------------

--
-- Structure de la table `journal_audit`
--

CREATE TABLE `journal_audit` (
  `id_evenement` bigint(20) UNSIGNED NOT NULL,
  `id_utilisateur` bigint(20) UNSIGNED DEFAULT NULL,
  `email_utilisateur` varchar(254) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `type_cible` varchar(100) DEFAULT NULL,
  `id_cible` bigint(20) UNSIGNED DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `adresse_ip` varchar(45) DEFAULT NULL,
  `agent_utilisateur` varchar(255) DEFAULT NULL,
  `cree_le` datetime NOT NULL DEFAULT current_timestamp(),
  `cle_session` char(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `journal_audit`
--

INSERT INTO `journal_audit` (`id_evenement`, `id_utilisateur`, `email_utilisateur`, `action`, `type_cible`, `id_cible`, `details`, `adresse_ip`, `agent_utilisateur`, `cree_le`, `cle_session`) VALUES
(5, NULL, NULL, 'auth.logout', 'user', NULL, '\"Déconnexion\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', '2026-12-03 01:23:25', NULL),
(9, NULL, NULL, 'auth.logout', 'user', NULL, '\"Déconnexion\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', '2026-12-03 02:07:47', NULL),
(11, NULL, NULL, 'auth.logout', 'user', NULL, '\"Déconnexion\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', '2026-12-03 06:48:02', NULL),
(63, NULL, NULL, 'auth.logout', 'user', NULL, '\"Déconnexion\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', '2026-12-03 11:38:58', NULL),
(173, 1, 'sagejason2k22@gmail.com', 'auth.login', 'user', 1, '\"Connexion réussie\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:45:47', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(174, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:45:48', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(175, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:46:56', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(177, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:48:54', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(178, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:48:58', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(179, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:50:03', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(180, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:51:04', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(181, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:51:29', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(182, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:54:30', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(183, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:55:30', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(187, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:56:30', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(188, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:57:30', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1'),
(189, 1, 'sagejason2k22@gmail.com', 'auth.activity', 'user', 1, '\"Activité de session\"', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-03 16:58:53', '583b9fed6eeccd76551e54a5ee6105c20ec56edf2858930555e1ba74f950f6f1');

-- --------------------------------------------------------

--
-- Structure de la table `lieux_affectation`
--

CREATE TABLE `lieux_affectation` (
  `id_lieu` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(150) NOT NULL,
  `latitude` decimal(9,6) DEFAULT NULL,
  `longitude` decimal(9,6) DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1,
  `couleur` varchar(7) DEFAULT NULL
) ;

--
-- Déchargement des données de la table `lieux_affectation`
--

INSERT INTO `lieux_affectation` (`id_lieu`, `nom`, `latitude`, `longitude`, `actif`, `couleur`) VALUES
(1, 'Siège de l’ANPN - Libreville', 0.390500, 9.454400, 1, '#c12525'),
(2, 'Parc National d’Akanda', 0.566700, 9.533300, 1, '#25c152'),
(3, 'Parc National de Pongara', 0.150000, 9.350000, 1, '#8025c1'),
(4, 'Parc National des Monts de Cristal', 0.750000, 10.350000, 1, '#c1ad25'),
(5, 'Parc National de l’Ivindo', 0.150000, 12.700000, 1, '#25a7c1'),
(6, 'Parc National de Minkébé', 1.900000, 12.500000, 1, '#c12579'),
(7, 'Parc National de Mwagna', 0.400000, 13.400000, 1, '#4cc125'),
(8, 'Parc National de la Lopé', -0.166700, 11.600000, 1, '#2b25c1'),
(9, 'Parc National de Waka', -1.350000, 11.200000, 1, '#c15925'),
(10, 'Parc National de Birougou', -1.750000, 11.850000, 1, '#25c186'),
(11, 'Parc National de Moukalaba-Doudou', -2.350000, 10.600000, 1, '#b425c1'),
(12, 'Parc National de Loango', -2.100000, 9.600000, 1, '#a0c125'),
(13, 'Parc National de Mayumba', -3.400000, 10.650000, 1, '#2573c1'),
(14, 'Parc National des Plateaux Batéké', -1.750000, 13.100000, 1, '#c12545');

--
-- Déclencheurs `lieux_affectation`
--
DELIMITER $$
CREATE TRIGGER `lieux_affectation_apres_modification` AFTER UPDATE ON `lieux_affectation` FOR EACH ROW BEGIN
    IF NOT (NEW.nom <=> OLD.nom) THEN
        UPDATE agents_actuels SET lieu_affectation = NEW.nom
        WHERE id_affectation = NEW.id_lieu;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `parents_agent`
--

CREATE TABLE `parents_agent` (
  `id_parent` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `lien_parent` enum('pere','mere','tuteur','autre') NOT NULL,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) NOT NULL,
  `telephone` varchar(30) DEFAULT NULL,
  `profession` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `periodes_agent`
--

CREATE TABLE `periodes_agent` (
  `id_periode` bigint(20) UNSIGNED NOT NULL,
  `id_agent` bigint(20) UNSIGNED NOT NULL,
  `id_structure` bigint(20) UNSIGNED DEFAULT NULL,
  `id_poste` bigint(20) UNSIGNED DEFAULT NULL,
  `id_type_contrat` smallint(5) UNSIGNED DEFAULT NULL,
  `id_statut` smallint(5) UNSIGNED DEFAULT NULL,
  `id_lieu` bigint(20) UNSIGNED DEFAULT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date DEFAULT NULL,
  `commentaire` varchar(500) DEFAULT NULL
) ;

--
-- Déchargement des données de la table `periodes_agent`
--

INSERT INTO `periodes_agent` (`id_periode`, `id_agent`, `id_structure`, `id_poste`, `id_type_contrat`, `id_statut`, `id_lieu`, `date_debut`, `date_fin`, `commentaire`) VALUES
(1, 1, 24, NULL, NULL, 1, NULL, '2026-12-03', NULL, NULL),
(2, 1, NULL, 2, 1, 1, 1, '2012-02-01', '2013-01-31', NULL),
(3, 1, NULL, 1, 2, 2, 1, '2013-01-31', NULL, NULL);

--
-- Déclencheurs `periodes_agent`
--
DELIMITER $$
CREATE TRIGGER `periodes_agent_apres_insertion` AFTER INSERT ON `periodes_agent` FOR EACH ROW BEGIN
    CALL actualiser_agent_actuel(NEW.id_agent);
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `periodes_agent_apres_modification` AFTER UPDATE ON `periodes_agent` FOR EACH ROW BEGIN
    CALL actualiser_agent_actuel(NEW.id_agent);
    IF OLD.id_agent <> NEW.id_agent THEN
        CALL actualiser_agent_actuel(OLD.id_agent);
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `periodes_agent_apres_suppression` AFTER DELETE ON `periodes_agent` FOR EACH ROW BEGIN
    CALL actualiser_agent_actuel(OLD.id_agent);
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `permissions`
--

CREATE TABLE `permissions` (
  `id_permission` int(10) UNSIGNED NOT NULL,
  `nom_permission` varchar(120) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `permissions`
--

INSERT INTO `permissions` (`id_permission`, `nom_permission`, `description`) VALUES
(1, 'agents.create', 'Créer des agents'),
(2, 'agents.edit', 'Modifier les agents'),
(3, 'agents.delete', 'Supprimer des agents'),
(4, 'contracts.create', 'Créer des contrats'),
(5, 'documents.upload', 'Téléverser des documents'),
(6, 'users.manage', 'Gérer les utilisateurs'),
(7, 'settings.manage', 'Gérer les paramètres'),
(8, 'audit.view', 'Consulter le journal d’audit'),
(6753, 'spaces.dashboard.view', 'Consulter le tableau de bord (lecture seule)'),
(6754, 'spaces.agents.view', 'Consulter les agents et leurs dossiers (lecture seule)'),
(6755, 'spaces.affectations.view', 'Consulter les affectations (lecture seule)'),
(6756, 'spaces.structures.view', 'Consulter les structures organisationnelles (lecture seule)'),
(6757, 'spaces.documents.view', 'Consulter les documents (lecture seule)');

-- --------------------------------------------------------

--
-- Structure de la table `postes`
--

CREATE TABLE `postes` (
  `id_poste` bigint(20) UNSIGNED NOT NULL,
  `intitule` varchar(150) NOT NULL,
  `id_structure` bigint(20) UNSIGNED DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `postes`
--

INSERT INTO `postes` (`id_poste`, `intitule`, `id_structure`, `actif`) VALUES
(1, 'Secrétaire', 15, 1),
(2, 'Technicienne de surface', 15, 1),
(3, 'Dev', 33, 1),
(4, 'Chauffeur', 27, 1),
(5, 'Eco-garde', NULL, 1),
(6, 'Maitre chien', NULL, 1),
(7, 'Chef de service', NULL, 1),
(8, 'Conseiller Scientifique', 33, 1),
(9, 'Conseiller Juridique', 37, 1),
(10, 'Conseiller Technique', 29, 1),
(12, 'Assistant Administratif', 22, 1),
(13, 'DRH', 22, 1);

--
-- Déclencheurs `postes`
--
DELIMITER $$
CREATE TRIGGER `postes_apres_modification` AFTER UPDATE ON `postes` FOR EACH ROW BEGIN
    IF NOT (NEW.intitule <=> OLD.intitule) THEN
        UPDATE agents_actuels SET libelle_poste = NEW.intitule
        WHERE id_poste = NEW.id_poste;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `revision_systeme`
--

CREATE TABLE `revision_systeme` (
  `id_revision` tinyint(3) UNSIGNED NOT NULL,
  `revision` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `modifie_le` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `revision_systeme`
--

INSERT INTO `revision_systeme` (`id_revision`, `revision`, `modifie_le`) VALUES
(1, 233, '2026-12-03 15:58:53');

-- --------------------------------------------------------

--
-- Structure de la table `roles`
--

CREATE TABLE `roles` (
  `id_role` smallint(5) UNSIGNED NOT NULL,
  `nom` varchar(80) NOT NULL,
  `description` varchar(300) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `roles`
--

INSERT INTO `roles` (`id_role`, `nom`, `description`) VALUES
(1, 'Administrateur', 'Accès total au système.'),
(2, 'Opérateur', 'Saisie, modification et suppression des données'),
(3, 'Consultant', 'Consultation unique des données');

-- --------------------------------------------------------

--
-- Structure de la table `roles_permissions`
--

CREATE TABLE `roles_permissions` (
  `id_role` smallint(5) UNSIGNED NOT NULL,
  `id_permission` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `roles_permissions`
--

INSERT INTO `roles_permissions` (`id_role`, `id_permission`) VALUES
(1, 1),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 6),
(1, 7),
(1, 8),
(2, 1),
(2, 2),
(2, 3),
(2, 4),
(2, 5),
(2, 7),
(3, 6753),
(3, 6754),
(3, 6755),
(3, 6756),
(3, 6757);

-- --------------------------------------------------------

--
-- Structure de la table `situations_familiales`
--

CREATE TABLE `situations_familiales` (
  `id_situation` smallint(5) UNSIGNED NOT NULL,
  `libelle` varchar(100) NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `situations_familiales`
--

INSERT INTO `situations_familiales` (`id_situation`, `libelle`, `actif`) VALUES
(4, 'Marié(e)', 1),
(5, 'Célibataire', 1),
(6, 'Divorcé(e)', 1);

-- --------------------------------------------------------

--
-- Structure de la table `statuts_agent`
--

CREATE TABLE `statuts_agent` (
  `id_statut` smallint(5) UNSIGNED NOT NULL,
  `libelle` varchar(100) NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `statuts_agent`
--

INSERT INTO `statuts_agent` (`id_statut`, `libelle`, `actif`) VALUES
(1, 'Inactif', 1),
(2, 'Actif', 1);

--
-- Déclencheurs `statuts_agent`
--
DELIMITER $$
CREATE TRIGGER `statuts_agent_apres_modification` AFTER UPDATE ON `statuts_agent` FOR EACH ROW BEGIN
    IF NOT (NEW.libelle <=> OLD.libelle) THEN
        UPDATE agents_actuels SET libelle_statut = NEW.libelle
        WHERE id_statut = NEW.id_statut;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `structures`
--

CREATE TABLE `structures` (
  `id_structure` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(150) NOT NULL,
  `type` enum('direction','cellule','service','parc','agence') NOT NULL,
  `parent_id` bigint(20) UNSIGNED DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `structures`
--

INSERT INTO `structures` (`id_structure`, `nom`, `type`, `parent_id`, `actif`) VALUES
(3, 'Parc National de Pongara', 'parc', NULL, 1),
(4, 'Parc National des Monts de Cristal', 'parc', NULL, 1),
(7, 'Parc National de Mwagna', 'parc', NULL, 1),
(9, 'Parc National de Waka', 'parc', NULL, 1),
(10, 'Parc National de Birougou', 'parc', NULL, 1),
(11, 'Parc National de Moukalaba-Doudou', 'parc', NULL, 1),
(12, 'Parc National de Loango', 'parc', NULL, 1),
(13, 'Parc National de Mayumba', 'parc', NULL, 1),
(15, 'Secrétariat Exécutif', 'agence', NULL, 1),
(16, 'Parc National d’Akanda', 'parc', NULL, 1),
(17, 'Parc National de l’Ivindo', 'parc', NULL, 1),
(18, 'Parc National de Minkébé', 'parc', NULL, 1),
(19, 'Parc National de la Lopé', 'parc', NULL, 1),
(20, 'Parc National des Plateaux Batéké', 'parc', NULL, 1),
(22, 'RESSOURCES HUMAINES', 'direction', NULL, 1),
(23, 'Service Paie', 'service', 22, 1),
(24, 'Gestion du Personnel', 'service', 22, 1),
(25, 'Service Formation et Gestion de Carrières', 'service', 22, 1),
(26, 'Service Affaires Sociales', 'service', 22, 1),
(27, 'Direction', 'service', 22, 1),
(28, 'Administrative et Financière', 'direction', NULL, 1),
(29, 'Technique', 'direction', NULL, 1),
(30, 'Direction des Opérations', 'direction', NULL, 1),
(31, 'Direction de la Communication', 'direction', NULL, 1),
(32, 'Audit et Contrôle Internes', 'cellule', NULL, 1),
(33, 'Scientifique', 'cellule', NULL, 1),
(34, 'Tourisme', 'cellule', NULL, 1),
(35, 'Organisation et Management', 'cellule', NULL, 1),
(36, 'Systèmes d’Informations', 'cellule', NULL, 1),
(37, 'Juridique', 'cellule', NULL, 1),
(38, 'Militaire', 'cellule', NULL, 1),
(39, 'Technique', 'cellule', NULL, 1),
(40, 'Agence comptable', 'agence', NULL, 1);

--
-- Déclencheurs `structures`
--
DELIMITER $$
CREATE TRIGGER `structures_apres_modification` AFTER UPDATE ON `structures` FOR EACH ROW BEGIN
    IF NOT (NEW.nom <=> OLD.nom) OR NOT (NEW.type <=> OLD.type) THEN
        UPDATE agents_actuels
        SET nom_service = CASE WHEN NEW.type = 'service' THEN NEW.nom ELSE NULL END
        WHERE id_structure = NEW.id_structure;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `types_contrat`
--

CREATE TABLE `types_contrat` (
  `id_type_contrat` smallint(5) UNSIGNED NOT NULL,
  `libelle` varchar(100) NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1,
  `id_poste` bigint(20) UNSIGNED DEFAULT NULL,
  `id_service` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `types_contrat`
--

INSERT INTO `types_contrat` (`id_type_contrat`, `libelle`, `actif`, `id_poste`, `id_service`) VALUES
(1, 'CDD', 1, NULL, NULL),
(2, 'CDI', 1, NULL, NULL),
(3, 'STAGE', 1, NULL, NULL),
(4, 'NOMINATION', 1, NULL, NULL),
(5, 'CONSULTANT', 1, NULL, NULL);

--
-- Déclencheurs `types_contrat`
--
DELIMITER $$
CREATE TRIGGER `contrats_apres_modification` AFTER UPDATE ON `types_contrat` FOR EACH ROW BEGIN
    IF NOT (NEW.libelle <=> OLD.libelle) THEN
        UPDATE agents_actuels SET libelle_type_contrat = NEW.libelle
        WHERE id_contrat = NEW.id_type_contrat;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `types_document`
--

CREATE TABLE `types_document` (
  `id_type_document` smallint(5) UNSIGNED NOT NULL,
  `libelle` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `types_document`
--

INSERT INTO `types_document` (`id_type_document`, `libelle`) VALUES
(2, 'Congés / Permission'),
(5, 'Contrat'),
(9, 'Contrat physique'),
(1, 'Documents de recrutement'),
(8, 'Donnée de l\'employé'),
(3, 'Dossier médical'),
(6, 'Evaluation'),
(7, 'Historique de salaire'),
(4, 'Promotion & Affectation');

-- --------------------------------------------------------

--
-- Structure de la table `utilisateurs`
--

CREATE TABLE `utilisateurs` (
  `id_utilisateur` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) NOT NULL,
  `email` varchar(254) NOT NULL,
  `mot_de_passe_hash` varchar(255) NOT NULL,
  `id_role` smallint(5) UNSIGNED NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1,
  `cree_le` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `utilisateurs`
--

INSERT INTO `utilisateurs` (`id_utilisateur`, `nom`, `prenom`, `email`, `mot_de_passe_hash`, `id_role`, `actif`, `cree_le`) VALUES
(1, 'MOGANDA', 'Sage Jason', 'sagejason2k22@gmail.com', '$2y$10$vabjVpW2iEeMd3BJYduBfub6HGsvxj49hzbxxSlXM3KzAsrChVRRO', 1, 1, '2026-12-02 23:18:23'),
(3, 'OBAME', 'Christian', 'obamechristian955@gmail.com', '$2y$10$gPZ/b7IDYLGjyI5byGN2nuEgFSb9nI/a3j/qARH8Dtm9P59yO8GUe', 1, 1, '2026-12-03 16:55:28');

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `agents`
--
ALTER TABLE `agents`
  ADD PRIMARY KEY (`id_agent`),
  ADD UNIQUE KEY `uq_agent_matricule` (`matricule`),
  ADD KEY `idx_agent_nom_prenom` (`nom`,`prenom`),
  ADD KEY `idx_agent_email` (`email`);

--
-- Index pour la table `agents_actuels`
--
ALTER TABLE `agents_actuels`
  ADD PRIMARY KEY (`id_agent`),
  ADD KEY `idx_agents_actuels_poste` (`id_poste`),
  ADD KEY `idx_agents_actuels_structure` (`id_structure`),
  ADD KEY `idx_agents_actuels_contrat` (`id_contrat`),
  ADD KEY `idx_agents_actuels_affectation` (`id_affectation`),
  ADD KEY `idx_agents_actuels_statut` (`id_statut`),
  ADD KEY `idx_agents_actuels_dates` (`date_debut`,`date_fin`);

--
-- Index pour la table `agents_avantages`
--
ALTER TABLE `agents_avantages`
  ADD PRIMARY KEY (`id_attribution`),
  ADD KEY `idx_agents_avantages_agent` (`id_agent`),
  ADD KEY `idx_agents_avantages_avantage` (`id_avantage`);

--
-- Index pour la table `avantages`
--
ALTER TABLE `avantages`
  ADD PRIMARY KEY (`id_avantage`),
  ADD UNIQUE KEY `uq_avantages_libelle` (`libelle_avantage`);

--
-- Index pour la table `conjoints_agent`
--
ALTER TABLE `conjoints_agent`
  ADD PRIMARY KEY (`id_conjoint`),
  ADD KEY `idx_conjoint_agent_dates` (`id_agent`,`date_debut_union`,`date_fin_union`);

--
-- Index pour la table `documents_agent`
--
ALTER TABLE `documents_agent`
  ADD PRIMARY KEY (`id_document`),
  ADD KEY `idx_document_agent_date` (`id_agent`,`ajoute_le`),
  ADD KEY `idx_document_type` (`id_type_document`),
  ADD KEY `idx_document_televerse_par` (`televerse_par`);

--
-- Index pour la table `enfants_agent`
--
ALTER TABLE `enfants_agent`
  ADD PRIMARY KEY (`id_enfant`),
  ADD UNIQUE KEY `uq_enfant_agent_ordre` (`id_agent`,`ordre_enfant`),
  ADD KEY `idx_enfant_agent` (`id_agent`);

--
-- Index pour la table `equipements`
--
ALTER TABLE `equipements`
  ADD PRIMARY KEY (`id_equipement`),
  ADD KEY `idx_equipements_agent_dates` (`id_agent`,`date_attribution`,`date_retrait`);

--
-- Index pour la table `formations`
--
ALTER TABLE `formations`
  ADD PRIMARY KEY (`id_formation`),
  ADD KEY `idx_formations_agent_dates` (`id_agent`,`date_debut`,`date_fin`);

--
-- Index pour la table `historique_situation_familiale`
--
ALTER TABLE `historique_situation_familiale`
  ADD PRIMARY KEY (`id_historique`),
  ADD KEY `idx_hist_familial_agent_dates` (`id_agent`,`date_debut`,`date_fin`),
  ADD KEY `idx_hist_familial_situation` (`id_situation`);

--
-- Index pour la table `journal_audit`
--
ALTER TABLE `journal_audit`
  ADD PRIMARY KEY (`id_evenement`),
  ADD KEY `idx_audit_date` (`cree_le`),
  ADD KEY `idx_audit_utilisateur_date` (`id_utilisateur`,`cree_le`),
  ADD KEY `idx_audit_cible` (`type_cible`,`id_cible`),
  ADD KEY `idx_audit_session_date` (`cle_session`,`cree_le`);

--
-- Index pour la table `lieux_affectation`
--
ALTER TABLE `lieux_affectation`
  ADD PRIMARY KEY (`id_lieu`),
  ADD UNIQUE KEY `uq_lieu_nom` (`nom`);

--
-- Index pour la table `parents_agent`
--
ALTER TABLE `parents_agent`
  ADD PRIMARY KEY (`id_parent`),
  ADD UNIQUE KEY `uq_parent_agent_lien` (`id_agent`,`lien_parent`);

--
-- Index pour la table `periodes_agent`
--
ALTER TABLE `periodes_agent`
  ADD PRIMARY KEY (`id_periode`),
  ADD KEY `idx_periode_agent_dates` (`id_agent`,`date_debut`,`date_fin`),
  ADD KEY `idx_periode_structure_dates` (`id_structure`,`date_debut`,`date_fin`),
  ADD KEY `idx_periode_poste` (`id_poste`),
  ADD KEY `idx_periode_type_contrat` (`id_type_contrat`),
  ADD KEY `idx_periode_statut` (`id_statut`),
  ADD KEY `idx_periode_lieu` (`id_lieu`);

--
-- Index pour la table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id_permission`),
  ADD UNIQUE KEY `uq_permissions_nom` (`nom_permission`);

--
-- Index pour la table `postes`
--
ALTER TABLE `postes`
  ADD PRIMARY KEY (`id_poste`),
  ADD UNIQUE KEY `uq_poste_intitule` (`intitule`),
  ADD KEY `idx_poste_structure` (`id_structure`);

--
-- Index pour la table `revision_systeme`
--
ALTER TABLE `revision_systeme`
  ADD PRIMARY KEY (`id_revision`);

--
-- Index pour la table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id_role`),
  ADD UNIQUE KEY `uq_role_nom` (`nom`);

--
-- Index pour la table `roles_permissions`
--
ALTER TABLE `roles_permissions`
  ADD PRIMARY KEY (`id_role`,`id_permission`),
  ADD KEY `idx_roles_permissions_permission` (`id_permission`);

--
-- Index pour la table `situations_familiales`
--
ALTER TABLE `situations_familiales`
  ADD PRIMARY KEY (`id_situation`),
  ADD UNIQUE KEY `uq_situation_libelle` (`libelle`);

--
-- Index pour la table `statuts_agent`
--
ALTER TABLE `statuts_agent`
  ADD PRIMARY KEY (`id_statut`),
  ADD UNIQUE KEY `uq_statut_libelle` (`libelle`);

--
-- Index pour la table `structures`
--
ALTER TABLE `structures`
  ADD PRIMARY KEY (`id_structure`),
  ADD UNIQUE KEY `uq_structure_parent_nom` (`parent_id`,`nom`),
  ADD KEY `idx_structure_parent` (`parent_id`);

--
-- Index pour la table `types_contrat`
--
ALTER TABLE `types_contrat`
  ADD PRIMARY KEY (`id_type_contrat`),
  ADD UNIQUE KEY `uq_type_contrat_libelle` (`libelle`),
  ADD KEY `idx_type_contrat_poste` (`id_poste`),
  ADD KEY `idx_type_contrat_service` (`id_service`);

--
-- Index pour la table `types_document`
--
ALTER TABLE `types_document`
  ADD PRIMARY KEY (`id_type_document`),
  ADD UNIQUE KEY `uq_type_document_libelle` (`libelle`);

--
-- Index pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  ADD PRIMARY KEY (`id_utilisateur`),
  ADD UNIQUE KEY `uq_utilisateur_email` (`email`),
  ADD KEY `idx_utilisateur_role` (`id_role`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `agents`
--
ALTER TABLE `agents`
  MODIFY `id_agent` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT pour la table `agents_avantages`
--
ALTER TABLE `agents_avantages`
  MODIFY `id_attribution` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `avantages`
--
ALTER TABLE `avantages`
  MODIFY `id_avantage` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `conjoints_agent`
--
ALTER TABLE `conjoints_agent`
  MODIFY `id_conjoint` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `documents_agent`
--
ALTER TABLE `documents_agent`
  MODIFY `id_document` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `enfants_agent`
--
ALTER TABLE `enfants_agent`
  MODIFY `id_enfant` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT pour la table `equipements`
--
ALTER TABLE `equipements`
  MODIFY `id_equipement` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `formations`
--
ALTER TABLE `formations`
  MODIFY `id_formation` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `historique_situation_familiale`
--
ALTER TABLE `historique_situation_familiale`
  MODIFY `id_historique` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `journal_audit`
--
ALTER TABLE `journal_audit`
  MODIFY `id_evenement` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=190;

--
-- AUTO_INCREMENT pour la table `lieux_affectation`
--
ALTER TABLE `lieux_affectation`
  MODIFY `id_lieu` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `parents_agent`
--
ALTER TABLE `parents_agent`
  MODIFY `id_parent` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `periodes_agent`
--
ALTER TABLE `periodes_agent`
  MODIFY `id_periode` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id_permission` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17131;

--
-- AUTO_INCREMENT pour la table `postes`
--
ALTER TABLE `postes`
  MODIFY `id_poste` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT pour la table `roles`
--
ALTER TABLE `roles`
  MODIFY `id_role` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT pour la table `situations_familiales`
--
ALTER TABLE `situations_familiales`
  MODIFY `id_situation` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT pour la table `statuts_agent`
--
ALTER TABLE `statuts_agent`
  MODIFY `id_statut` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `structures`
--
ALTER TABLE `structures`
  MODIFY `id_structure` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- AUTO_INCREMENT pour la table `types_contrat`
--
ALTER TABLE `types_contrat`
  MODIFY `id_type_contrat` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT pour la table `types_document`
--
ALTER TABLE `types_document`
  MODIFY `id_type_document` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  MODIFY `id_utilisateur` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `agents_actuels`
--
ALTER TABLE `agents_actuels`
  ADD CONSTRAINT `fk_agents_actuels_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE;

--
-- Contraintes pour la table `agents_avantages`
--
ALTER TABLE `agents_avantages`
  ADD CONSTRAINT `fk_agents_avantages_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_agents_avantages_avantage` FOREIGN KEY (`id_avantage`) REFERENCES `avantages` (`id_avantage`) ON DELETE CASCADE;

--
-- Contraintes pour la table `conjoints_agent`
--
ALTER TABLE `conjoints_agent`
  ADD CONSTRAINT `fk_conjoint_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE;

--
-- Contraintes pour la table `documents_agent`
--
ALTER TABLE `documents_agent`
  ADD CONSTRAINT `fk_document_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_document_televerse_par` FOREIGN KEY (`televerse_par`) REFERENCES `utilisateurs` (`id_utilisateur`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_document_type` FOREIGN KEY (`id_type_document`) REFERENCES `types_document` (`id_type_document`) ON DELETE SET NULL;

--
-- Contraintes pour la table `enfants_agent`
--
ALTER TABLE `enfants_agent`
  ADD CONSTRAINT `fk_enfant_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE;

--
-- Contraintes pour la table `equipements`
--
ALTER TABLE `equipements`
  ADD CONSTRAINT `fk_equipements_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE;

--
-- Contraintes pour la table `formations`
--
ALTER TABLE `formations`
  ADD CONSTRAINT `fk_formations_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE;

--
-- Contraintes pour la table `historique_situation_familiale`
--
ALTER TABLE `historique_situation_familiale`
  ADD CONSTRAINT `fk_hist_familial_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_hist_familial_situation` FOREIGN KEY (`id_situation`) REFERENCES `situations_familiales` (`id_situation`);

--
-- Contraintes pour la table `journal_audit`
--
ALTER TABLE `journal_audit`
  ADD CONSTRAINT `fk_audit_utilisateur` FOREIGN KEY (`id_utilisateur`) REFERENCES `utilisateurs` (`id_utilisateur`) ON DELETE SET NULL;

--
-- Contraintes pour la table `parents_agent`
--
ALTER TABLE `parents_agent`
  ADD CONSTRAINT `fk_parent_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE;

--
-- Contraintes pour la table `periodes_agent`
--
ALTER TABLE `periodes_agent`
  ADD CONSTRAINT `fk_periode_agent` FOREIGN KEY (`id_agent`) REFERENCES `agents` (`id_agent`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_periode_lieu` FOREIGN KEY (`id_lieu`) REFERENCES `lieux_affectation` (`id_lieu`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_periode_poste` FOREIGN KEY (`id_poste`) REFERENCES `postes` (`id_poste`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_periode_statut` FOREIGN KEY (`id_statut`) REFERENCES `statuts_agent` (`id_statut`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_periode_structure` FOREIGN KEY (`id_structure`) REFERENCES `structures` (`id_structure`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_periode_type_contrat` FOREIGN KEY (`id_type_contrat`) REFERENCES `types_contrat` (`id_type_contrat`) ON DELETE SET NULL;

--
-- Contraintes pour la table `postes`
--
ALTER TABLE `postes`
  ADD CONSTRAINT `fk_poste_structure` FOREIGN KEY (`id_structure`) REFERENCES `structures` (`id_structure`) ON DELETE SET NULL;

--
-- Contraintes pour la table `roles_permissions`
--
ALTER TABLE `roles_permissions`
  ADD CONSTRAINT `fk_roles_permissions_permission` FOREIGN KEY (`id_permission`) REFERENCES `permissions` (`id_permission`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_roles_permissions_role` FOREIGN KEY (`id_role`) REFERENCES `roles` (`id_role`) ON DELETE CASCADE;

--
-- Contraintes pour la table `structures`
--
ALTER TABLE `structures`
  ADD CONSTRAINT `fk_structure_parent` FOREIGN KEY (`parent_id`) REFERENCES `structures` (`id_structure`);

--
-- Contraintes pour la table `types_contrat`
--
ALTER TABLE `types_contrat`
  ADD CONSTRAINT `fk_type_contrat_poste` FOREIGN KEY (`id_poste`) REFERENCES `postes` (`id_poste`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_type_contrat_service` FOREIGN KEY (`id_service`) REFERENCES `structures` (`id_structure`) ON DELETE SET NULL;

--
-- Contraintes pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  ADD CONSTRAINT `fk_utilisateur_role` FOREIGN KEY (`id_role`) REFERENCES `roles` (`id_role`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
