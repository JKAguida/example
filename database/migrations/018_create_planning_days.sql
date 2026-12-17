-- "Mi semana" (bounded context Planning): los días planificados, las plantillas aplicadas a cada uno y sus actividades.
-- Un día es de un usuario y una fecha, sin id propio. Si se borra la cuenta, se borran sus días. Solo necesita users.
--
-- planDate, startTime y endTime son de reloj, sin zona ni UTC: "el martes a las 09:00" sigue siéndolo si la persona viaja.
--
-- templateId no tiene clave foránea a propósito: al borrar una plantilla, la app todavía tiene que encontrar los días que
-- la usaban, y los pasados o retocados conservan la referencia. Al leer, una plantilla que ya no existe se ignora.
-- En planning_activities, templateId y templateActivityId van los dos o ninguno (una actividad suelta); lo comprueba la app.
CREATE TABLE planning_days (
    ownerId CHAR(36) NOT NULL,
    planDate DATE NOT NULL,
    CONSTRAINT PK_planning_days PRIMARY KEY (ownerId, planDate),
    CONSTRAINT FK_planning_days_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE planning_applied_templates (
    ownerId CHAR(36) NOT NULL,
    planDate DATE NOT NULL,
    templateId CHAR(36) NOT NULL,
    customized TINYINT(1) NOT NULL,
    CONSTRAINT PK_planning_applied_templates PRIMARY KEY (ownerId, planDate, templateId),
    INDEX IDX_planning_applied_templates_template (ownerId, templateId, planDate),
    CONSTRAINT FK_planning_applied_templates_days FOREIGN KEY (ownerId, planDate) REFERENCES planning_days(ownerId, planDate) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE planning_activities (
    activityId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    planDate DATE NOT NULL,
    title VARCHAR(100) NOT NULL,
    notes VARCHAR(500) NULL,
    startTime TIME NULL,
    endTime TIME NULL,
    color ENUM('gray','red','orange','yellow','green','teal','blue','purple') NOT NULL,
    done TINYINT(1) NOT NULL,
    templateId CHAR(36) NULL,
    templateActivityId CHAR(36) NULL,
    CONSTRAINT PK_planning_activities PRIMARY KEY (activityId),
    INDEX IDX_planning_activities_day (ownerId, planDate),
    CONSTRAINT FK_planning_activities_days FOREIGN KEY (ownerId, planDate) REFERENCES planning_days(ownerId, planDate) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
