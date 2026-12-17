-- ============================================================
-- 2026-12-08 — CONTA DE COORDENADOR (banco do EAD / minhasaulas)
--
-- O coordenador é criado no Minhas Apostilas (só o super) e entra
-- aqui pelo passe. Vê notas, alunos e progresso e responde as
-- dúvidas encaminhadas a ele. Trabalha em 1, 2 ou 3 unidades: a
-- lista fica em usuario_unidades (usuarios.unidade_id fica NULL).
--
-- Pode rodar mais de uma vez sem estragar nada.
-- ============================================================
ALTER TABLE usuarios
  MODIFY role ENUM('super','unidade','professor','coordenador') NOT NULL DEFAULT 'unidade';

CREATE TABLE IF NOT EXISTS usuario_unidades (
  usuario_id  INT NOT NULL,
  unidade_id  INT NOT NULL,
  PRIMARY KEY (usuario_id, unidade_id),
  CONSTRAINT fk_uu_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_uu_unidade FOREIGN KEY (unidade_id) REFERENCES unidades(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
