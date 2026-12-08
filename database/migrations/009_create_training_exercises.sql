-- "Mis ejercicios" (bounded context Training). Cada ejercicio es de un usuario: si se borra la cuenta, se
-- borran sus ejercicios. ownerId lleva la collation de la tabla, la misma que users.userId (la clave foránea
-- lo exige).
-- El nombre se compara con utf8mb4_0900_as_ci: sin distinguir mayúsculas ("press" = "Press") pero sí tildes
-- ("Extension" y "Extensión" son dos), y sin rellenar con espacios (NO PAD). El índice único hace que un
-- usuario no repita nombre; usuarios distintos sí pueden.
CREATE TABLE training_exercises (
    exerciseId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    name VARCHAR(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
    notes VARCHAR(1000) NULL,
    videoUrl VARCHAR(500) NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT PK_training_exercises PRIMARY KEY (exerciseId),
    CONSTRAINT UQK_training_exercises_owner_name UNIQUE KEY (ownerId, name),
    CONSTRAINT FK_training_exercises_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
