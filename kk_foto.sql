CREATE TABLE kk_foto (
  id_anak   varchar(10) NOT NULL PRIMARY KEY,
  nama_file char(36)    NOT NULL,
  mime      varchar(20) NOT NULL,
  iv        char(16)    NOT NULL,
  tag       char(24)    NOT NULL,
  CONSTRAINT fk_kk_foto FOREIGN KEY (id_anak) REFERENCES anak (id_anak) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
