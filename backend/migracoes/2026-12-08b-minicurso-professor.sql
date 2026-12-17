-- ============================================================
-- 2026-12-08b — QUEM RESPONDE AS DÚVIDAS DO MINICURSO
--
-- A dúvida vai pro dono da DISCIPLINA da aula. Aula de minicurso
-- costuma ficar solta (sem disciplina), então não tinha onde
-- escolher o professor e a dúvida caía na coordenação. Agora o
-- próprio módulo (minicurso) tem dono: vale pras aulas sem
-- disciplina e pras disciplinas sem dono.
-- Pode rodar mais de uma vez? NÃO — rodar uma vez só (ADD COLUMN).
-- ============================================================
ALTER TABLE modulos
  ADD COLUMN professor_id INT NULL DEFAULT NULL AFTER carga_horaria,
  ADD CONSTRAINT fk_modulo_professor FOREIGN KEY (professor_id) REFERENCES usuarios(id) ON DELETE SET NULL;
