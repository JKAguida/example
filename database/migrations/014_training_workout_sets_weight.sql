-- El peso que se levantó de verdad en cada serie hecha (bounded context Training). Va después de la 013.
--
-- Puede no ser el de la rutina (training_workout_entries.weightKg guarda el planeado). NULL = sin peso: peso corporal
-- o que no se anotó. Mismas reglas que el peso de una rutina: más de 0, hasta 1000 kg, 2 decimales. Las series
-- guardadas antes de esta migración quedan sin peso.
ALTER TABLE training_workout_sets ADD weightKg DECIMAL(6,2) NULL AFTER reps;
