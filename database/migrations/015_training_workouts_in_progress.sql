-- La sesión en curso de cada usuario (bounded context Training): la que se empezó y todavía no se ha terminado,
-- guardada para continuarla en otro dispositivo. Va después de la 013 (usa el mismo ENUM de lado) y de la 010.
--
-- training_workouts_in_progress: una por usuario como mucho (índice único en ownerId). workoutId lo genera el navegador
-- al pulsar "Iniciar rutina" y será el de la sesión terminada (training_workouts). version sube con cada guardado: un
-- dispositivo que guarda partiendo de una vieja recibe un conflicto. startedAt lo mide el navegador, en UTC. Al borrar
-- la rutina se borra su sesión en curso (ya no se podría terminar); al borrar la cuenta, también.
CREATE TABLE training_workouts_in_progress (
    workoutId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    routineId CHAR(36) NOT NULL,
    startedAt TIMESTAMP NOT NULL,
    version INT UNSIGNED NOT NULL,
    updatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT PK_training_workouts_in_progress PRIMARY KEY (workoutId),
    CONSTRAINT UQK_training_workouts_in_progress_owner UNIQUE KEY (ownerId),
    INDEX IDX_training_workouts_in_progress_routine (routineId),
    CONSTRAINT FK_training_workouts_in_progress_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE,
    CONSTRAINT FK_training_workouts_in_progress_routines FOREIGN KEY (routineId) REFERENCES training_routines(routineId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- training_workout_in_progress_sets: las casillas marcadas, tal como las manda el navegador. position y setIndex
-- empiezan en 0. exerciseId es el ejercicio que el navegador cree que hay en esa entrada (se contrasta con la rutina al
-- terminar); no lleva clave foránea, para no impedir que se borre un ejercicio que se quitó de la rutina mientras tanto.
-- side como en training_workout_sets ('both' en un bilateral), dentro de la clave primaria. reps y weightKg NULL = sin
-- escribir.
CREATE TABLE training_workout_in_progress_sets (
    workoutId CHAR(36) NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    setIndex TINYINT UNSIGNED NOT NULL,
    side ENUM('both', 'left', 'right') NOT NULL,
    exerciseId CHAR(36) NOT NULL,
    reps TINYINT UNSIGNED NULL,
    weightKg DECIMAL(6,2) NULL,
    CONSTRAINT PK_training_workout_in_progress_sets PRIMARY KEY (workoutId, position, setIndex, side),
    CONSTRAINT FK_training_workout_in_progress_sets_workouts FOREIGN KEY (workoutId) REFERENCES training_workouts_in_progress(workoutId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
