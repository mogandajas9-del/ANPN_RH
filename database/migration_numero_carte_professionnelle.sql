USE gestion_agents;

ALTER TABLE agents
    ADD COLUMN numero_carte_professionnelle VARCHAR(100) DEFAULT NULL
    AFTER nationalite;
