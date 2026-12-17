-- "Mis plantillas" (bounded context Planning): plantillas de día y sus actividades. Cada plantilla es de un usuario: si se
-- borra la cuenta, se borran sus plantillas. Independiente de las tablas de Training; solo necesita users.
--
-- El nombre se compara como el de un ejercicio o una rutina (utf8mb4_0900_as_ci): sin distinguir mayúsculas pero sí tildes.
--
-- startTime y endTime son horas de reloj, sin zona ni UTC, y van las dos o ninguna (lo comprueba la app). Un fin menor que
-- el inicio es del día siguiente. Las actividades no guardan una posición: su orden sale de la hora, el título y el id.
CREATE TABLE planning_day_templates (
    templateId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    name VARCHAR(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT PK_planning_day_templates PRIMARY KEY (templateId),
    CONSTRAINT UQK_planning_day_templates_owner_name UNIQUE KEY (ownerId, name),
    CONSTRAINT FK_planning_day_templates_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE planning_template_activities (
    activityId CHAR(36) NOT NULL,
    templateId CHAR(36) NOT NULL,
    title VARCHAR(100) NOT NULL,
    notes VARCHAR(500) NULL,
    startTime TIME NULL,
    endTime TIME NULL,
    color ENUM('gray','red','orange','yellow','green','teal','blue','purple') NOT NULL,
    CONSTRAINT PK_planning_template_activities PRIMARY KEY (activityId),
    INDEX IDX_planning_template_activities_template (templateId),
    CONSTRAINT FK_planning_template_activities_templates FOREIGN KEY (templateId) REFERENCES planning_day_templates(templateId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
