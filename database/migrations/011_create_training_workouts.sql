-- Sesiones de entrenamiento (bounded context Training): cuándo se entrenó una rutina, de principio a fin. Las
-- fechas las mide el navegador y llegan en UTC; la conexión de la app va en UTC (MySqlConnection).
-- routineName es una copia del nombre al entrenarla: si la rutina cambia de nombre o se borra, el historial se
-- sigue leyendo. Al borrar la rutina, routineId se queda en NULL (la sesión no se borra); al borrar la cuenta,
-- se borran sus sesiones. Va después de la 010 (apunta a training_routines).
CREATE TABLE training_workouts (
    workoutId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    routineId CHAR(36) NULL,
    routineName VARCHAR(60) NOT NULL,
    startedAt TIMESTAMP NOT NULL,
    endedAt TIMESTAMP NOT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT PK_training_workouts PRIMARY KEY (workoutId),
    INDEX IDX_training_workouts_owner_started (ownerId, startedAt),
    CONSTRAINT FK_training_workouts_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE,
    CONSTRAINT FK_training_workouts_routines FOREIGN KEY (routineId) REFERENCES training_routines(routineId) ON DELETE SET NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
