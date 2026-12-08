-- Rutinas (bounded context Training): una rutina es de un usuario y es dueña de sus entradas.
-- El nombre se compara como el de un ejercicio (utf8mb4_0900_as_ci: sin distinguir mayúsculas, sí tildes) y no
-- se repite entre las rutinas de un usuario. Si se borra la cuenta, se borran sus rutinas.
CREATE TABLE training_routines (
    routineId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    name VARCHAR(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT PK_training_routines PRIMARY KEY (routineId),
    CONSTRAINT UQK_training_routines_owner_name UNIQUE KEY (ownerId, name),
    CONSTRAINT FK_training_routines_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Las entradas, en orden (position empieza en 0). Editar una rutina las sustituye todas.
-- Un ejercicio que está en alguna entrada no se puede borrar (ON DELETE RESTRICT): la app lo mira antes y
-- responde 409 con las rutinas que lo usan; la clave foránea lo respalda si dos peticiones se cruzan.
-- weightKg NULL = peso corporal.
CREATE TABLE training_routine_entries (
    routineId CHAR(36) NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    exerciseId CHAR(36) NOT NULL,
    sets TINYINT UNSIGNED NOT NULL,
    repsMin TINYINT UNSIGNED NOT NULL,
    repsMax TINYINT UNSIGNED NOT NULL,
    weightKg DECIMAL(6,2) NULL,
    CONSTRAINT PK_training_routine_entries PRIMARY KEY (routineId, position),
    INDEX IDX_training_routine_entries_exercise (exerciseId),
    CONSTRAINT FK_training_routine_entries_routines FOREIGN KEY (routineId) REFERENCES training_routines(routineId) ON DELETE CASCADE,
    CONSTRAINT FK_training_routine_entries_exercises FOREIGN KEY (exerciseId) REFERENCES training_exercises(exerciseId) ON DELETE RESTRICT
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
