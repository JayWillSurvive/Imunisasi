-- Jalankan sekali di database db_imunisasi
CREATE TABLE kk_anak (
  id_anak         varchar(10)  NOT NULL PRIMARY KEY,
  kk_cipher       varchar(64)  NOT NULL,
  kk_iv           char(16)     NOT NULL,
  kk_tag          char(24)     NOT NULL,
  gagal           tinyint      NOT NULL DEFAULT 0,
  terkunci_sampai datetime     DEFAULT NULL,
  CONSTRAINT fk_kk_anak FOREIGN KEY (id_anak) REFERENCES anak (id_anak) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
