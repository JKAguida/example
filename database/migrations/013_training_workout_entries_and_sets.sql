-- Lo que se hizo en cada sesión de entrenamiento (bounded context Training). Va después de la 011 y la 012.
--
-- training_workout_entries: la copia de cada entrada de la rutina tal como era el día que se entrenó (nombre del
-- ejercicio, si era unilateral y lo planeado), para que el historial no cambie si la rutina o el ejercicio cambian.
-- position empieza en 0 y sigue el orden de la rutina. Si el ejercicio se borra, exerciseId se queda en NULL y la
-- entrada conserva el nombre. weightKg NULL = peso corporal. Las sesiones guardadas antes de esta migración no
-- tienen entradas.
CREATE TABLE training_workout_entries (
    workoutId CHAR(36) NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    exerciseId CHAR(36) NULL,
    exerciseName VARCHAR(60) NOT NULL,
    unilateral TINYINT(1) NOT NULL,
    sets TINYINT UNSIGNED NOT NULL,
    repsMin TINYINT UNSIGNED NOT NULL,
    repsMax TINYINT UNSIGNED NOT NULL,
    weightKg DECIMAL(6,2) NULL,
    CONSTRAINT PK_training_workout_entries PRIMARY KEY (workoutId, position),
    INDEX IDX_training_workout_entries_exercise (exerciseId),
    CONSTRAINT FK_training_workout_entries_workouts FOREIGN KEY (workoutId) REFERENCES training_workouts(workoutId) ON DELETE CASCADE,
    CONSTRAINT FK_training_workout_entries_exercises FOREIGN KEY (exerciseId) REFERENCES training_exercises(exerciseId) ON DELETE SET NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- training_workout_sets: las series marcadas como hechas. setIndex empieza en 0. side es 'left' o 'right' en un
-- ejercicio unilateral y 'both' en uno bilateral; va en la clave primaria, así una serie no se marca dos veces.
-- reps NULL = marcada sin escribir las repeticiones.
CREATE TABLE training_workout_sets (
    workoutId CHAR(36) NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    setIndex TINYINT UNSIGNED NOT NULL,
    side ENUM('both', 'left', 'right') NOT NULL,
    reps TINYINT UNSIGNED NULL,
    CONSTRAINT PK_training_workout_sets PRIMARY KEY (workoutId, position, setIndex, side),
    CONSTRAINT FK_training_workout_sets_entries FOREIGN KEY (workoutId, position) REFERENCES training_workout_entries(workoutId, position) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
