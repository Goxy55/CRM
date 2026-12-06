<?php
/**
 * Šema baze i migracije. Svaka migracija se izvršava tačno jednom, redom;
 * izvršene se pamte u opciji crm_platforma_db_version.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const DB_VERSION_OPTION = 'crm_platforma_db_version';

/** @return array<int,callable> Migracije po rednom broju. */
function migrations(): array
{
    return [
        1 => __NAMESPACE__ . '\\migration_1',
    ];
}

function migrate(): void
{
    $current = (int) get_option(DB_VERSION_OPTION, 0);
    foreach (migrations() as $version => $migration) {
        if ($version <= $current) {
            continue;
        }
        $migration();
        update_option(DB_VERSION_OPTION, $version, true);
    }
}

function migration_1(): void
{
    $c = wpdb()->get_charset_collate();
    $statements = [
        "CREATE TABLE IF NOT EXISTS " . table('members') . " (
          user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
          role VARCHAR(12) NOT NULL DEFAULT 'user',
          status VARCHAR(10) NOT NULL DEFAULT 'active',
          can_export TINYINT(1) NOT NULL DEFAULT 0,
          can_view_sensitive TINYINT(1) NOT NULL DEFAULT 0,
          client_id BIGINT UNSIGNED NULL,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL,
          KEY status_idx (status),
          KEY client_idx (client_id),
          CONSTRAINT crm_members_role CHECK (role IN ('master', 'supervisor', 'user', 'client')),
          CONSTRAINT crm_members_client_role CHECK ((role = 'client') = (client_id IS NOT NULL)),
          CONSTRAINT crm_members_status CHECK (status IN ('active', 'inactive', 'pending'))
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('invitations') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          email VARCHAR(200) NOT NULL,
          first_name VARCHAR(80) NOT NULL,
          last_name VARCHAR(80) NOT NULL,
          role VARCHAR(12) NOT NULL DEFAULT 'user',
          can_export TINYINT(1) NOT NULL DEFAULT 0,
          can_view_sensitive TINYINT(1) NOT NULL DEFAULT 0,
          client_id BIGINT UNSIGNED NULL,
          token_hash CHAR(64) NOT NULL UNIQUE,
          expires_at DATETIME NOT NULL,
          accepted_at DATETIME NULL,
          revoked_at DATETIME NULL,
          created_by BIGINT UNSIGNED NOT NULL,
          created_at DATETIME NOT NULL,
          KEY email_idx (email)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('activities') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(120) NOT NULL UNIQUE,
          active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('productions') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(120) NOT NULL UNIQUE,
          sort_order INT NOT NULL DEFAULT 0,
          active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('services') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(160) NOT NULL UNIQUE,
          description TEXT NULL,
          category VARCHAR(120) NULL,
          active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('clients') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          type VARCHAR(20) NOT NULL,
          display_name VARCHAR(240) NOT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'potential',
          activity_id BIGINT UNSIGNED NULL,
          responsible_user_id BIGINT UNSIGNED NULL,
          linked_person_id BIGINT UNSIGNED NULL,
          phone VARCHAR(40) NULL,
          phone_digits VARCHAR(40) NULL,
          email VARCHAR(200) NULL,
          address VARCHAR(200) NULL,
          city VARCHAR(100) NULL,
          municipality VARCHAR(100) NULL,
          first_contact_date DATE NULL,
          note TEXT NULL,
          created_by BIGINT UNSIGNED NULL,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL,
          KEY status_idx (status),
          KEY updated_idx (updated_at),
          KEY created_idx (created_at),
          KEY name_idx (display_name),
          KEY municipality_idx (municipality),
          KEY email_idx (email),
          KEY phone_idx (phone_digits),
          KEY responsible_idx (responsible_user_id),
          CONSTRAINT crm_clients_type CHECK (type IN ('person', 'farm', 'entrepreneur', 'company')),
          CONSTRAINT crm_clients_status CHECK (status IN ('potential', 'contacted', 'negotiation', 'active', 'inactive', 'archived')),
          CONSTRAINT crm_clients_activity FOREIGN KEY (activity_id) REFERENCES " . table('activities') . " (id),
          CONSTRAINT crm_clients_responsible FOREIGN KEY (responsible_user_id) REFERENCES " . table('members') . " (user_id),
          CONSTRAINT crm_clients_linked FOREIGN KEY (linked_person_id) REFERENCES " . table('clients') . " (id)
        ) ENGINE=InnoDB $c",
        // Nalog uloge „klijent“ vezan je za tačno jednog klijenta.
        "ALTER TABLE " . table('members') . " ADD CONSTRAINT crm_members_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id)",
        "CREATE TABLE IF NOT EXISTS " . table('client_person') . " (
          client_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
          first_name VARCHAR(80) NOT NULL,
          last_name VARCHAR(80) NOT NULL,
          jmbg_ciphertext VARCHAR(255) NULL,
          jmbg_hash CHAR(64) NULL UNIQUE,
          KEY first_name_idx (first_name),
          KEY last_name_idx (last_name),
          CONSTRAINT crm_person_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id) ON DELETE CASCADE
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('client_business') . " (
          client_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
          company_name VARCHAR(200) NOT NULL,
          registration_number CHAR(8) NULL UNIQUE,
          tax_number CHAR(9) NULL UNIQUE,
          CONSTRAINT crm_business_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id) ON DELETE CASCADE
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('client_farm') . " (
          client_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
          bpg CHAR(12) NULL UNIQUE,
          CONSTRAINT crm_farm_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id) ON DELETE CASCADE
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('client_productions') . " (
          client_id BIGINT UNSIGNED NOT NULL,
          production_id BIGINT UNSIGNED NOT NULL,
          is_primary TINYINT(1) NOT NULL DEFAULT 0,
          PRIMARY KEY (client_id, production_id),
          KEY production_idx (production_id),
          CONSTRAINT crm_cp_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id) ON DELETE CASCADE,
          CONSTRAINT crm_cp_production FOREIGN KEY (production_id) REFERENCES " . table('productions') . " (id)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('collaborations') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          client_id BIGINT UNSIGNED NOT NULL,
          service_id BIGINT UNSIGNED NOT NULL,
          title VARCHAR(200) NOT NULL,
          description TEXT NULL,
          start_date DATE NULL,
          planned_end_date DATE NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'planned',
          contract_value DECIMAL(14,2) NULL,
          currency CHAR(3) NOT NULL DEFAULT 'RSD',
          responsible_user_id BIGINT UNSIGNED NULL,
          note TEXT NULL,
          created_by BIGINT UNSIGNED NULL,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL,
          KEY client_idx (client_id),
          KEY status_idx (status),
          KEY service_idx (service_id),
          KEY updated_idx (updated_at),
          CONSTRAINT crm_collab_status CHECK (status IN ('planned', 'negotiation', 'contracted', 'in_progress', 'completed', 'cancelled')),
          CONSTRAINT crm_collab_value CHECK (contract_value IS NULL OR contract_value >= 0),
          CONSTRAINT crm_collab_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id),
          CONSTRAINT crm_collab_service FOREIGN KEY (service_id) REFERENCES " . table('services') . " (id),
          CONSTRAINT crm_collab_responsible FOREIGN KEY (responsible_user_id) REFERENCES " . table('members') . " (user_id)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('tasks') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          title VARCHAR(200) NOT NULL,
          description TEXT NULL,
          assignee_id BIGINT UNSIGNED NOT NULL,
          created_by BIGINT UNSIGNED NOT NULL,
          client_id BIGINT UNSIGNED NULL,
          collaboration_id BIGINT UNSIGNED NULL,
          due_date DATE NULL,
          priority VARCHAR(10) NOT NULL DEFAULT 'normal',
          status VARCHAR(12) NOT NULL DEFAULT 'open',
          completed_at DATETIME NULL,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL,
          KEY assignee_idx (assignee_id, status),
          KEY client_idx (client_id),
          CONSTRAINT crm_tasks_status CHECK (status IN ('open', 'in_progress', 'done', 'cancelled')),
          CONSTRAINT crm_tasks_priority CHECK (priority IN ('low', 'normal', 'high')),
          CONSTRAINT crm_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES " . table('members') . " (user_id),
          CONSTRAINT crm_tasks_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id),
          CONSTRAINT crm_tasks_collaboration FOREIGN KEY (collaboration_id) REFERENCES " . table('collaborations') . " (id)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('messages') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          client_id BIGINT UNSIGNED NOT NULL,
          collaboration_id BIGINT UNSIGNED NULL,
          author_id BIGINT UNSIGNED NOT NULL,
          author_side VARCHAR(6) NOT NULL,
          body TEXT NOT NULL,
          read_at DATETIME NULL,
          created_at DATETIME NOT NULL,
          KEY client_idx (client_id, created_at),
          CONSTRAINT crm_messages_side CHECK (author_side IN ('client', 'staff')),
          CONSTRAINT crm_messages_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id),
          CONSTRAINT crm_messages_collaboration FOREIGN KEY (collaboration_id) REFERENCES " . table('collaborations') . " (id)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('document_requests') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          client_id BIGINT UNSIGNED NOT NULL,
          collaboration_id BIGINT UNSIGNED NULL,
          title VARCHAR(200) NOT NULL,
          description TEXT NULL,
          due_date DATE NULL,
          status VARCHAR(12) NOT NULL DEFAULT 'requested',
          review_note TEXT NULL,
          requested_by BIGINT UNSIGNED NOT NULL,
          reviewed_by BIGINT UNSIGNED NULL,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL,
          KEY client_idx (client_id, status),
          CONSTRAINT crm_requests_status CHECK (status IN ('requested', 'submitted', 'accepted', 'rejected')),
          CONSTRAINT crm_requests_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id),
          CONSTRAINT crm_requests_collaboration FOREIGN KEY (collaboration_id) REFERENCES " . table('collaborations') . " (id)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('documents') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          client_id BIGINT UNSIGNED NOT NULL,
          request_id BIGINT UNSIGNED NULL,
          message_id BIGINT UNSIGNED NULL,
          uploaded_by BIGINT UNSIGNED NOT NULL,
          uploader_side VARCHAR(6) NOT NULL,
          visible_to_client TINYINT(1) NOT NULL DEFAULT 1,
          original_name VARCHAR(200) NOT NULL,
          stored_name VARCHAR(80) NOT NULL UNIQUE,
          mime VARCHAR(100) NOT NULL,
          size INT UNSIGNED NOT NULL,
          sha256 CHAR(64) NOT NULL,
          created_at DATETIME NOT NULL,
          KEY client_idx (client_id, created_at),
          KEY request_idx (request_id),
          CONSTRAINT crm_documents_side CHECK (uploader_side IN ('client', 'staff')),
          CONSTRAINT crm_documents_client FOREIGN KEY (client_id) REFERENCES " . table('clients') . " (id),
          CONSTRAINT crm_documents_request FOREIGN KEY (request_id) REFERENCES " . table('document_requests') . " (id),
          CONSTRAINT crm_documents_message FOREIGN KEY (message_id) REFERENCES " . table('messages') . " (id)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('audit') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          user_id BIGINT UNSIGNED NULL,
          action VARCHAR(60) NOT NULL,
          entity_type VARCHAR(40) NOT NULL,
          entity_id VARCHAR(40) NULL,
          client_id BIGINT UNSIGNED NULL,
          summary TEXT NOT NULL,
          metadata LONGTEXT NULL,
          created_at DATETIME NOT NULL,
          KEY created_idx (created_at),
          KEY client_idx (client_id, created_at)
        ) ENGINE=InnoDB $c",
        "CREATE TABLE IF NOT EXISTS " . table('login_attempts') . " (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
          email VARCHAR(200) NOT NULL,
          succeeded TINYINT(1) NOT NULL,
          created_at DATETIME NOT NULL,
          KEY email_idx (email, created_at)
        ) ENGINE=InnoDB $c",
    ];
    foreach ($statements as $statement) {
        exec_sql($statement);
    }
    // Evidencija se ne može menjati ni brisati. Okidači zahtevaju pravo TRIGGER,
    // koje neki hostinzi ne daju; tada zaštita ostaje samo u kodu (bez putanja za izmenu).
    foreach (['UPDATE', 'DELETE'] as $event) {
        $name = wpdb()->prefix . 'crm_audit_no_' . strtolower($event);
        wpdb()->query("DROP TRIGGER IF EXISTS `$name`");
        wpdb()->query("CREATE TRIGGER `$name` BEFORE $event ON " . table('audit') .
            " FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'crm_audit: zapisi se ne mogu menjati niti brisati'");
        wpdb()->last_error = '';
    }
    if ((int) val('SELECT COUNT(*) FROM ' . table('activities')) === 0) {
        foreach (DEFAULT_ACTIVITIES as $name) {
            insert('activities', ['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
    if ((int) val('SELECT COUNT(*) FROM ' . table('productions')) === 0) {
        foreach (DEFAULT_PRODUCTIONS as $i => $name) {
            insert('productions', ['name' => $name, 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}

/** Tabele plugina, od zavisnih ka osnovnim (redosled za brisanje). */
function plugin_tables(): array
{
    return [
        'audit', 'documents', 'document_requests', 'messages', 'tasks', 'collaborations', 'client_productions', 'client_farm', 'client_business', 'client_person', 'clients',
        'services', 'productions', 'activities', 'invitations', 'login_attempts', 'members',
    ];
}
