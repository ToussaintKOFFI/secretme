<?php
declare(strict_types=1);

namespace SecretMe\Core;

use PDO;

final class Database
{
    private static ?PDO $connection = null;
    private static bool $momentsSchemaReady = false;
    private static bool $socialSchemaReady = false;
    private static bool $mobileApiSchemaReady = false;
    private static bool $viewOnceSchemaReady = false;
    private static bool $presenceSchemaReady = false;
    private static bool $actionTruthSchemaReady = false;
    private static bool $identificationSchemaReady = false;

    public static function connection(): PDO
    {
        if (self::$connection === null) {
            $config = require dirname(__DIR__) . '/config/database.php';
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $config['host'], $config['port'], $config['database'], $config['charset']);
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            if (!empty($config['ssl_required']) && empty($config['ssl_ca'])) {
                throw new \PDOException('DATABASE_URL exige TLS. Configure DB_SSL_CA avec le certificat CA MySQL.', 9001);
            }
            if (!empty($config['ssl_ca'])) {
                if (!defined('PDO::MYSQL_ATTR_SSL_CA')) {
                    throw new \PDOException('Le support SSL de PDO MySQL est indisponible.', 9001);
                }
                $options[constant('PDO::MYSQL_ATTR_SSL_CA')] = $config['ssl_ca'];
                if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')] = true;
                }
            }
            self::$connection = new PDO($dsn, $config['username'], $config['password'], $options);
            self::ensureMomentsSchema(self::$connection);
            self::ensureActionTruthSchema(self::$connection);
            self::ensureSocialSchema(self::$connection);
            self::ensureMobileApiSchema(self::$connection);
            self::ensureViewOnceSchema(self::$connection);
            self::ensurePresenceSchema(self::$connection);
            self::ensureIdentificationSchema(self::$connection);
        }
        return self::$connection;
    }

    private static function ensureMomentsSchema(PDO $db): void
    {
        if (self::$momentsSchemaReady) return;
        $tables = ['calendriers','membres_calendriers','evenements','participations_evenements','discussions_evenements','albums','souvenirs_albums','surprises_quotidiennes','parties_jeux','participants_jeux','tours_jeux'];
        $placeholders = implode(',', array_fill(0, count($tables), '?'));
        $check = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN (' . $placeholders . ')');
        $columnCheck = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $check->execute($tables);
        $allTablesExist = (int) $check->fetchColumn() === count($tables);
        $requiredColumns = ['evenements' => ['heure' => 'TIME NULL AFTER date_evenement'], 'souvenirs_albums' => ['media_fichier' => 'CHAR(48) NULL AFTER lieu', 'media_type' => 'VARCHAR(40) NULL AFTER media_fichier', 'media_octets' => 'INT UNSIGNED NULL AFTER media_type']];
        if ($allTablesExist && self::hasRequiredColumns($columnCheck, $requiredColumns)) { self::$momentsSchemaReady = true; return; }

        $lock = (int) $db->query("SELECT GET_LOCK('secretme_moments_schema_v1',10)")->fetchColumn();
        if ($lock !== 1) throw new \RuntimeException('La mise à jour du schéma Moments est déjà en cours. Réessaie dans quelques secondes.');
        try {
            $check->execute($tables);
            if ((int) $check->fetchColumn() !== count($tables)) {
                $path = dirname(__DIR__) . '/database/migrations/001_moments.sql';
                $sql = is_file($path) ? file_get_contents($path) : false;
                if ($sql === false) throw new \RuntimeException('La migration de schéma Moments est introuvable.');
                $sql = preg_replace('/^\s*--.*(?:\r?\n|$)/m', '', $sql) ?? $sql;
                foreach (preg_split('/;\s*(?=\r?\n|$)/', trim($sql)) ?: [] as $statement) {
                    if (trim($statement) !== '') $db->exec($statement);
                }
            }
            foreach ($requiredColumns as $table => $columns) {
                foreach ($columns as $column => $definition) {
                    $columnCheck->execute([$table,$column]);
                    if ((int) $columnCheck->fetchColumn() === 0) $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
                }
            }
            self::$momentsSchemaReady = true;
        } finally {
            $db->query("SELECT RELEASE_LOCK('secretme_moments_schema_v1')");
        }
    }

    private static function hasRequiredColumns(\PDOStatement $check, array $requiredColumns): bool
    {
        foreach ($requiredColumns as $table => $columns) {
            foreach ($columns as $column => $_definition) {
                $check->execute([$table,$column]);
                if ((int) $check->fetchColumn() === 0) return false;
            }
        }
        return true;
    }

    private static function ensureSocialSchema(PDO $db): void
    {
        if (self::$socialSchemaReady) return;
        $tables = ['story_audience_users','reactions_stories','conversations','conversation_participants','chat_messages','chat_message_reads','chat_message_reactions'];
        $placeholders = implode(',', array_fill(0, count($tables), '?'));
        $tableCheck = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN (' . $placeholders . ')');
        $columnCheck = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $storyColumns = [
            'type_contenu' => "ENUM('texte','image','video') NOT NULL DEFAULT 'texte' AFTER utilisateur_id",
            'media_key' => 'CHAR(48) NULL AFTER contenu',
            'media_mime' => 'VARCHAR(100) NULL AFTER media_key',
            'media_name' => 'VARCHAR(180) NULL AFTER media_mime',
            'legende' => 'VARCHAR(500) NULL AFTER media_name',
            'audience' => "ENUM('tout_le_monde','contacts','selectionnes','masquer') NOT NULL DEFAULT 'tout_le_monde' AFTER legende",
            'couleur_fond' => "CHAR(7) NOT NULL DEFAULT '#8B16FF' AFTER audience",
            'decoration' => "VARCHAR(20) NOT NULL DEFAULT 'none' AFTER couleur_fond",
        ];
        $conversationParticipantColumns = [
            'masquee_le' => 'DATETIME NULL AFTER quitte_le',
            'messages_effaces_jusque' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER masquee_le',
        ];
        $requiredColumns = ['stories' => $storyColumns, 'conversation_participants' => $conversationParticipantColumns];
        $tableCheck->execute($tables);
        if ((int) $tableCheck->fetchColumn() === count($tables) && self::hasRequiredColumns($columnCheck, $requiredColumns)) {
            self::$socialSchemaReady = true;
            return;
        }

        $lock = (int) $db->query("SELECT GET_LOCK('secretme_social_schema_v1',10)")->fetchColumn();
        if ($lock !== 1) throw new \RuntimeException('La mise à jour du schéma social est déjà en cours. Réessaie dans quelques secondes.');
        try {
            foreach ($storyColumns as $column => $definition) {
                $columnCheck->execute(['stories', $column]);
                if ((int) $columnCheck->fetchColumn() === 0) $db->exec('ALTER TABLE stories ADD COLUMN ' . $column . ' ' . $definition);
            }
            $tableCheck->execute($tables);
            if ((int) $tableCheck->fetchColumn() !== count($tables)) {
                $path = dirname(__DIR__) . '/database/migrations/002_stories_chat.sql';
                $sql = is_file($path) ? file_get_contents($path) : false;
                if ($sql === false) throw new \RuntimeException('La migration Stories et Chat est introuvable.');
                $sql = preg_replace('/^\s*--.*(?:\r?\n|$)/m', '', $sql) ?? $sql;
                foreach (preg_split('/;\s*(?=\r?\n|$)/', trim($sql)) ?: [] as $statement) {
                    if (trim($statement) !== '') $db->exec($statement);
                }
            }
            foreach ($conversationParticipantColumns as $column => $definition) {
                $columnCheck->execute(['conversation_participants', $column]);
                if ((int) $columnCheck->fetchColumn() === 0) $db->exec('ALTER TABLE conversation_participants ADD COLUMN ' . $column . ' ' . $definition);
            }
            self::$socialSchemaReady = true;
        } finally {
            $db->query("SELECT RELEASE_LOCK('secretme_social_schema_v1')");
        }
    }

    private static function ensureMobileApiSchema(PDO $db): void
    {
        if (self::$mobileApiSchemaReady) return;
        $check = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='api_idempotency_keys'");
        $check->execute();
        if ((int) $check->fetchColumn() > 0) {
            self::$mobileApiSchemaReady = true;
            return;
        }

        $path = dirname(__DIR__) . '/database/migrations/006_mobile_api.sql';
        $sql = is_file($path) ? file_get_contents($path) : false;
        if ($sql === false) throw new \RuntimeException('La migration de synchronisation mobile est introuvable.');
        $sql = preg_replace('/^\s*--.*(?:\r?\n|$)/m', '', $sql) ?? $sql;
        if (trim($sql) !== '') $db->exec($sql);
        self::$mobileApiSchemaReady = true;
    }

    private static function ensureViewOnceSchema(PDO $db): void
    {
        if (self::$viewOnceSchemaReady) return;

        $columnCheck = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $columnCheck->execute(['chat_messages', 'vue_unique']);
        $tableCheck = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $tableCheck->execute(['chat_message_view_once']);
        if ((int) $columnCheck->fetchColumn() === 1 && (int) $tableCheck->fetchColumn() === 1) {
            self::$viewOnceSchemaReady = true;
            return;
        }

        $lock = (int) $db->query("SELECT GET_LOCK('secretme_chat_view_once_schema_v1',10)")->fetchColumn();
        if ($lock !== 1) throw new \RuntimeException('La mise à jour des messages à vue unique est déjà en cours. Réessaie dans quelques secondes.');
        try {
            $columnCheck->execute(['chat_messages', 'vue_unique']);
            if ((int) $columnCheck->fetchColumn() === 0) {
                $db->exec('ALTER TABLE chat_messages ADD COLUMN vue_unique TINYINT(1) NOT NULL DEFAULT 0 AFTER media_octets');
            }

        $path = dirname(__DIR__) . '/database/migrations/005_chat_view_once.sql';
            $sql = is_file($path) ? file_get_contents($path) : false;
            if ($sql === false) throw new \RuntimeException('La migration des messages à vue unique est introuvable.');
            $sql = preg_replace('/^\s*--.*(?:\r?\n|$)/m', '', $sql) ?? $sql;
            foreach (preg_split('/;\s*(?=\r?\n|$)/', trim($sql)) ?: [] as $statement) {
                if (trim($statement) !== '') $db->exec($statement);
            }
            self::$viewOnceSchemaReady = true;
        } finally {
            $db->query("SELECT RELEASE_LOCK('secretme_chat_view_once_schema_v1')");
        }
    }

    private static function ensurePresenceSchema(PDO $db): void
    {
        if (self::$presenceSchemaReady) return;
        $check = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $columns = [
            'avatar_mime' => 'VARCHAR(100) NULL AFTER avatar',
            'presence_visible' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER messages_ouverts',
            'derniere_activite_le' => 'DATETIME NULL AFTER presence_visible',
        ];
        $ready = true;
        foreach ($columns as $name => $_definition) {
            $check->execute(['profils', $name]);
            if ((int) $check->fetchColumn() === 0) { $ready = false; break; }
        }

        if ($ready) { self::$presenceSchemaReady = true; return; }

        $lock = (int) $db->query("SELECT GET_LOCK('secretme_presence_schema_v1',10)")->fetchColumn();
        if ($lock !== 1) throw new \RuntimeException('La mise à jour du schéma de présence est déjà en cours. Réessaie dans quelques secondes.');
        try {
            foreach ($columns as $name => $definition) {
                $check->execute(['profils', $name]);
                if ((int) $check->fetchColumn() === 0) $db->exec('ALTER TABLE profils ADD COLUMN ' . $name . ' ' . $definition);
            }
            self::$presenceSchemaReady = true;
        } finally {
            $db->query("SELECT RELEASE_LOCK('secretme_presence_schema_v1')");
        }
    }

    private static function ensureIdentificationSchema(PDO $db): void
    {
        if (self::$identificationSchemaReady) return;
        $tables = ['feature_quotas','identifications','preferences_identifications','signalements_identifications','conversations_epinglees'];
        $placeholders = implode(',', array_fill(0, count($tables), '?'));
        $check = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN (' . $placeholders . ')');
        $check->execute($tables);
        if ((int) $check->fetchColumn() === count($tables)) {
            self::$identificationSchemaReady = true;
            return;
        }

        $lock = (int) $db->query("SELECT GET_LOCK('secretme_identification_schema_v1',10)")->fetchColumn();
        if ($lock !== 1) throw new \RuntimeException('La mise à jour des identifications et épinglages est déjà en cours. Réessaie dans quelques secondes.');
        try {
                $path = dirname(__DIR__) . '/database/migrations/004_identifications_epinglages.sql';
            $sql = is_file($path) ? file_get_contents($path) : false;
            if ($sql === false) throw new \RuntimeException('La migration Identifications et épinglages est introuvable.');
            $sql = preg_replace('/^\s*--.*(?:\r?\n|$)/m', '', $sql) ?? $sql;
            foreach (preg_split('/;\s*(?=\r?\n|$)/', trim($sql)) ?: [] as $statement) {
                if (trim($statement) !== '') $db->exec($statement);
            }
            self::$identificationSchemaReady = true;
        } finally {
            $db->query("SELECT RELEASE_LOCK('secretme_identification_schema_v1')");
        }
    }

    private static function ensureActionTruthSchema(PDO $db): void
    {
        if(self::$actionTruthSchemaReady)return;
        $path=dirname(__DIR__).'/database/migrations/003_action_verite.sql';$sql=is_file($path)?file_get_contents($path):false;
        if($sql===false)throw new \RuntimeException('La migration Action ou Vérité est introuvable.');
        $sql=preg_replace('/^\s*--.*(?:\r?\n|$)/m','',$sql)??$sql;
        foreach(preg_split('/;\s*(?=\r?\n|$)/',trim($sql))?:[] as $statement)if(trim($statement)!=='')$db->exec($statement);

        $columnCheck=$db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $columnType=$db->prepare('SELECT COLUMN_TYPE,CHARACTER_MAXIMUM_LENGTH FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $columns=[
            'parties_jeux'=>[
                'categorie'=>"ENUM('couple','amitie','mixte') NOT NULL DEFAULT 'mixte' AFTER mode",
                'format_partie'=>"ENUM('duel','groupe') NOT NULL DEFAULT 'duel' AFTER categorie",
                'organisation_id'=>'BIGINT UNSIGNED NULL AFTER format_partie',
                'demarree_le'=>'DATETIME NULL AFTER participant_actuel_id',
            ],
            'tours_jeux'=>[
                'numero_selectionne'=>'INT UNSIGNED NULL AFTER utilisateur_id',
                'choisi_par_id'=>'BIGINT UNSIGNED NULL AFTER numero_selectionne',
                'question_id'=>'BIGINT UNSIGNED NULL AFTER choisi_par_id',
                'action_accomplie'=>'TINYINT(1) NULL AFTER reponse',
                'decision'=>"ENUM('repondu','action_faite','passe','refuse') NULL AFTER action_accomplie",
            ],
        ];
        $lock=(int)$db->query("SELECT GET_LOCK('secretme_action_verite_schema_v1',10)")->fetchColumn();
        if($lock!==1)throw new \RuntimeException('La mise à jour du jeu Action ou Vérité est déjà en cours. Réessaie dans quelques secondes.');
        try{
            foreach($columns as $table=>$tableColumns)foreach($tableColumns as $column=>$definition){$columnCheck->execute([$table,$column]);if((int)$columnCheck->fetchColumn()===0)$db->exec('ALTER TABLE '.$table.' ADD COLUMN '.$column.' '.$definition);}
            $columnType->execute(['tours_jeux','type_tour']);$turnType=$columnType->fetch();
            if($turnType&&!str_contains((string)$turnType['COLUMN_TYPE'],"'choix_type'"))$db->exec("ALTER TABLE tours_jeux MODIFY COLUMN type_tour ENUM('action','verite','question','affirmations','indice','choix_type') NOT NULL DEFAULT 'choix_type'");
            $columnType->execute(['tours_jeux','question']);$questionType=$columnType->fetch();
            if($questionType&&(int)$questionType['CHARACTER_MAXIMUM_LENGTH']<1000)$db->exec('ALTER TABLE tours_jeux MODIFY COLUMN question VARCHAR(1000) NOT NULL');

            $indexCheck=$db->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?');
            foreach([['tours_jeux','uq_tour_numero_partie', 'ALTER TABLE tours_jeux ADD UNIQUE KEY uq_tour_numero_partie (partie_id,numero_selectionne)'],['tours_jeux','idx_tours_jeux_actifs','ALTER TABLE tours_jeux ADD INDEX idx_tours_jeux_actifs (partie_id,statut,id)']] as [$table,$name,$statement]){$indexCheck->execute([$table,$name]);if((int)$indexCheck->fetchColumn()===0)$db->exec($statement);}
            $constraintCheck=$db->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name=? AND constraint_name=?');
            foreach([
                ['parties_jeux','fk_parties_jeux_organisation','ALTER TABLE parties_jeux ADD CONSTRAINT fk_parties_jeux_organisation FOREIGN KEY (organisation_id) REFERENCES organisations_action_verite(id) ON DELETE RESTRICT'],
                ['tours_jeux','fk_tours_jeux_question_av','ALTER TABLE tours_jeux ADD CONSTRAINT fk_tours_jeux_question_av FOREIGN KEY (question_id) REFERENCES questions_action_verite(id) ON DELETE RESTRICT'],
                ['tours_jeux','fk_tours_jeux_choisi_par','ALTER TABLE tours_jeux ADD CONSTRAINT fk_tours_jeux_choisi_par FOREIGN KEY (choisi_par_id) REFERENCES utilisateurs(id) ON DELETE SET NULL'],
            ] as [$table,$name,$statement]){$constraintCheck->execute([$table,$name]);if((int)$constraintCheck->fetchColumn()===0)$db->exec($statement);}
            self::$actionTruthSchemaReady=true;
        }finally{$db->query("SELECT RELEASE_LOCK('secretme_action_verite_schema_v1')");}
    }
}
