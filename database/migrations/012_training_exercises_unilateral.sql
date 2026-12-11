-- Ejercicios unilaterales (bounded context Training): los que se hacen con un lado y después con el otro (curl a
-- una mano, zancada). Una rutina guarda sus series por lado; al entrenar, cada serie se marca una vez por lado.
-- Los ejercicios que ya existían quedan bilaterales (DEFAULT 0). Solo 0 o 1: la app trata otro valor como dato
-- corrupto. Independiente de la 010 y la 011; va después de la 009, que crea la tabla.
ALTER TABLE training_exercises
    ADD COLUMN unilateral TINYINT(1) NOT NULL DEFAULT 0 AFTER videoUrl;
