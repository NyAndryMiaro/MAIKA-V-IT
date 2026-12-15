ALTER TABLE DemandeReinitialisation
ADD COLUMN token_hash VARCHAR(255);

ALTER TABLE DemandeReinitialisation
ADD COLUMN expires_at TIMESTAMP;

ALTER TABLE DemandeReinitialisation
ADD COLUMN used_at TIMESTAMP;