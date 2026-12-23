<?php

return static function (DbConnection $db): void {
    $tables = [
        "rmd_support_contact (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket_id INT NULL UNIQUE,
            email VARCHAR(254) NOT NULL, sender VARCHAR(100) NOT NULL DEFAULT '', kind VARCHAR(32) NOT NULL,
            subject VARCHAR(180) NOT NULL, message TEXT NULL, challenge CHAR(64) NULL UNIQUE,
            expires INT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL, KEY lookup (email,ticket_id),
            FOREIGN KEY (ticket_id) REFERENCES support_ticket(id) ON DELETE CASCADE)",
        "rmd_support_attachment (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NULL,
            ticket_id INT NULL, message_id INT NULL, filename VARCHAR(180) NOT NULL, mime VARCHAR(32) NOT NULL,
            contents MEDIUMBLOB NOT NULL, KEY conversation (ticket_id,message_id),
            FOREIGN KEY (contact_id) REFERENCES rmd_support_contact(id) ON DELETE CASCADE,
            FOREIGN KEY (ticket_id) REFERENCES support_ticket(id) ON DELETE CASCADE)",
        "rmd_support_rate (rate_key CHAR(64) NOT NULL, window_id INT UNSIGNED NOT NULL,
            hits SMALLINT UNSIGNED NOT NULL, PRIMARY KEY (rate_key,window_id), KEY cleanup (window_id))",
        "rmd_support_read (ticket_id INT NOT NULL PRIMARY KEY, staff_message INT NOT NULL DEFAULT 0,
            archived TINYINT NOT NULL DEFAULT 0, FOREIGN KEY (ticket_id) REFERENCES support_ticket(id) ON DELETE CASCADE)",
        "rmd_support_case (ticket_id INT NOT NULL PRIMARY KEY, assigned_admin INT UNSIGNED NULL,
            roadmap_key VARCHAR(120) NOT NULL DEFAULT '', related_ticket INT NULL, assigned_at INT UNSIGNED NULL,
            FOREIGN KEY (ticket_id) REFERENCES support_ticket(id) ON DELETE CASCADE)",
        "rmd_support_history (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket_id INT NOT NULL,
            admin_id INT UNSIGNED NOT NULL DEFAULT 0, event VARCHAR(48) NOT NULL, detail VARCHAR(255) NOT NULL,
            created_at INT UNSIGNED NOT NULL, KEY history (ticket_id,id),
            FOREIGN KEY (ticket_id) REFERENCES support_ticket(id) ON DELETE CASCADE)",
        "rmd_support_article (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, topic VARCHAR(55) NOT NULL,
            title VARCHAR(180) NOT NULL, body TEXT NOT NULL, published TINYINT NOT NULL DEFAULT 0,
            updated_at INT UNSIGNED NOT NULL, KEY public_list (published,topic,id))",
        "rmd_support_incident (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, component VARCHAR(50) NOT NULL,
            title VARCHAR(180) NOT NULL, body TEXT NOT NULL, status VARCHAR(16) NOT NULL,
            published TINYINT NOT NULL DEFAULT 0, updated_at INT UNSIGNED NOT NULL, KEY public_list (published,status,id))",
        "rmd_support_idea (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, ticket_id INT NOT NULL,
            title VARCHAR(180) NOT NULL, body TEXT NOT NULL, wants_public TINYINT NOT NULL,
            approved TINYINT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'proposed',
            roadmap_key VARCHAR(120) NOT NULL DEFAULT '', created_at INT UNSIGNED NOT NULL,
            KEY public_list (approved,id), FOREIGN KEY (ticket_id) REFERENCES support_ticket(id) ON DELETE CASCADE)",
        "rmd_support_interest (kind VARCHAR(10) NOT NULL, subject_id INT UNSIGNED NOT NULL, user_id INT NOT NULL,
            PRIMARY KEY (kind,subject_id,user_id))",
        "rmd_support_template (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(120) NOT NULL, body TEXT NOT NULL)",
        "rmd_support_contact_category (kind VARCHAR(32) PRIMARY KEY,label VARCHAR(100) NOT NULL,active TINYINT NOT NULL DEFAULT 1)",
        "rmd_support_deletion (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT NOT NULL,
            admin_id INT UNSIGNED NOT NULL,deleted_at INT UNSIGNED NOT NULL)",
    ];
    foreach ($tables as $definition) {
        $db->connection->query("CREATE TABLE IF NOT EXISTS " . $definition . " ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    $categories = $db->connection->prepare('INSERT IGNORE INTO rmd_support_contact_category (kind,label) VALUES (?,?)');
    foreach (SupportHelpService::CATEGORIES as $kind=>$label) $categories->execute([$kind,$label]);
    $categories->close();

    if ((int)$db->connection->query('SELECT COUNT(*) AS n FROM rmd_support_article')->fetch_assoc()['n'] === 0) {
        $articles = [
            ['Erste Schritte','Hilfe beim Einstieg und beim Konto','Über Hilfe & Kontakt erreichst du das RMD-Team auch ohne Spielaccount. Wähle Registrierung & Anmeldung, wenn du dich nicht einloggen oder registrieren kannst. Bestätige deine E-Mail-Adresse, damit das Team dein Anliegen erhält.'],
            ['Transfers & Verträge','Ein Problem in einer Transferverhandlung melden','Öffne die betroffene Transferverhandlung und wähle Problem melden. Beschreibe, welchen Schritt du ausführen wolltest und was du stattdessen gesehen hast. Du kannst einen Screenshot hinzufügen.'],
            ['Training & Taktik','Aufstellung und Spielvorbereitung öffnen','Öffne den Spielvorbericht zur nächsten Begegnung. Als beteiligter Manager findest du in der Übersicht den Zugang zu deiner Aufstellung und Taktik.'],
            ['Finanzen','Eine Buchung für den Support beschreiben','Öffne die Finanzübersicht und notiere die betroffene Buchung, Betrag und Zeitpunkt. Füge diese Daten in deine Anfrage ein, sofern sie für die Prüfung benötigt werden.'],
            ['Wettbewerbe','Ein Spiel oder einen Wettbewerb melden','Öffne den betroffenen Spielbericht oder die Wettbewerbsseite und wähle Problem melden. Ergänze bei Bedarf Saison und Spieltag.'],
            ['Regelwerk','Regelwerk und Rückfragen','Du findest das Regelwerk über den Link Spiel & Hilfe im Seitenfuß. Fragen zu einer konkreten Situation kannst du im Help Center an das RMD-Team richten.'],
        ];
        $stmt = $db->connection->prepare('INSERT INTO rmd_support_article (topic,title,body,published,updated_at) VALUES (?,?,?,1,?)');
        foreach ($articles as $article) $stmt->execute([...$article,time()]);
        $stmt->close();
    }
};

