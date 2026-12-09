<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261125140458 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Configuration du site, SMTP, rôles et droits, menus ; reprise des administrateurs existants.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_role (id UUID NOT NULL, code VARCHAR(64) NOT NULL, name VARCHAR(80) NOT NULL, description VARCHAR(300) NOT NULL, system BOOLEAN NOT NULL, all_permissions BOOLEAN NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5247AFCA77153098 ON app_role (code)');
        $this->addSql('CREATE TABLE app_role_permission (role_id UUID NOT NULL, permission_id UUID NOT NULL, PRIMARY KEY (role_id, permission_id))');
        $this->addSql('CREATE INDEX IDX_35A7DD0FD60322AC ON app_role_permission (role_id)');
        $this->addSql('CREATE INDEX IDX_35A7DD0FFED90CCA ON app_role_permission (permission_id)');
        $this->addSql('CREATE TABLE app_user_role (user_id UUID NOT NULL, role_id UUID NOT NULL, PRIMARY KEY (user_id, role_id))');
        $this->addSql('CREATE INDEX IDX_85879996A76ED395 ON app_user_role (user_id)');
        $this->addSql('CREATE INDEX IDX_85879996D60322AC ON app_user_role (role_id)');
        $this->addSql('CREATE TABLE menu_item (id UUID NOT NULL, sort_order INT NOT NULL, enabled BOOLEAN NOT NULL, position VARCHAR(8) NOT NULL, label VARCHAR(60) NOT NULL, kind VARCHAR(8) NOT NULL, target VARCHAR(300) NOT NULL, icon VARCHAR(40) DEFAULT NULL, permission VARCHAR(140) DEFAULT NULL, source VARCHAR(64) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_D754D550462CE4F545AFA4EA ON menu_item (position, sort_order)');
        $this->addSql('CREATE TABLE permission (id UUID NOT NULL, code VARCHAR(140) NOT NULL, label VARCHAR(120) NOT NULL, description VARCHAR(300) NOT NULL, source VARCHAR(64) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E04992AA77153098 ON permission (code)');
        $this->addSql('CREATE TABLE site_settings (id UUID NOT NULL, site_name VARCHAR(80) NOT NULL, default_theme VARCHAR(32) NOT NULL, available_themes JSON NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE smtp_settings (id UUID NOT NULL, enabled BOOLEAN NOT NULL, host VARCHAR(255) NOT NULL, port INT NOT NULL, encryption VARCHAR(8) NOT NULL, username VARCHAR(255) NOT NULL, encrypted_password TEXT DEFAULT NULL, from_address VARCHAR(180) NOT NULL, from_name VARCHAR(80) NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE app_role_permission ADD CONSTRAINT FK_35A7DD0FD60322AC FOREIGN KEY (role_id) REFERENCES app_role (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_role_permission ADD CONSTRAINT FK_35A7DD0FFED90CCA FOREIGN KEY (permission_id) REFERENCES permission (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user_role ADD CONSTRAINT FK_85879996A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user_role ADD CONSTRAINT FK_85879996D60322AC FOREIGN KEY (role_id) REFERENCES app_role (id) ON DELETE CASCADE NOT DEFERRABLE');
        // Comptes existants : valeurs par défaut, puis plus de défaut (l'application renseigne toujours ces champs).
        $this->addSql("ALTER TABLE app_user ADD display_name VARCHAR(80) DEFAULT '' NOT NULL");
        $this->addSql('ALTER TABLE app_user ADD enabled BOOLEAN DEFAULT TRUE NOT NULL');
        $this->addSql('ALTER TABLE app_user ADD theme VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql('ALTER TABLE app_user ADD last_login_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ALTER display_name DROP DEFAULT, ALTER enabled DROP DEFAULT, ALTER created_at DROP DEFAULT');

        // Rôles système (app:setup complète leurs droits) ; les anciens ROLE_ADMIN deviennent Administrateur,
        // les autres comptes Membre. Identifiants fixes : ces deux lignes sont créées une seule fois.
        $this->addSql("INSERT INTO app_role (id, code, name, description, system, all_permissions) VALUES ('019abc00-0000-7000-8000-000000000001', 'admin', 'Administrateur', 'Tous les droits, y compris ceux des plugins installés plus tard.', TRUE, TRUE)");
        $this->addSql("INSERT INTO app_role (id, code, name, description, system, all_permissions) VALUES ('019abc00-0000-7000-8000-000000000002', 'member', 'Membre', 'Rôle attribué aux nouveaux comptes.', TRUE, FALSE)");
        $this->addSql("INSERT INTO app_user_role (user_id, role_id) SELECT id, '019abc00-0000-7000-8000-000000000001' FROM app_user WHERE roles::text LIKE '%ROLE_ADMIN%'");
        $this->addSql("INSERT INTO app_user_role (user_id, role_id) SELECT id, '019abc00-0000-7000-8000-000000000002' FROM app_user WHERE roles::text NOT LIKE '%ROLE_ADMIN%'");
        $this->addSql('ALTER TABLE app_user DROP roles');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE app_user ADD roles JSON DEFAULT '[]' NOT NULL");
        $this->addSql("UPDATE app_user SET roles = '[\"ROLE_ADMIN\"]' WHERE id IN (SELECT user_id FROM app_user_role WHERE role_id = '019abc00-0000-7000-8000-000000000001')");
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_role_permission DROP CONSTRAINT FK_35A7DD0FD60322AC');
        $this->addSql('ALTER TABLE app_role_permission DROP CONSTRAINT FK_35A7DD0FFED90CCA');
        $this->addSql('ALTER TABLE app_user_role DROP CONSTRAINT FK_85879996A76ED395');
        $this->addSql('ALTER TABLE app_user_role DROP CONSTRAINT FK_85879996D60322AC');
        $this->addSql('DROP TABLE app_role');
        $this->addSql('DROP TABLE app_role_permission');
        $this->addSql('DROP TABLE app_user_role');
        $this->addSql('DROP TABLE menu_item');
        $this->addSql('DROP TABLE permission');
        $this->addSql('DROP TABLE site_settings');
        $this->addSql('DROP TABLE smtp_settings');
        $this->addSql('ALTER TABLE app_user DROP display_name');
        $this->addSql('ALTER TABLE app_user DROP enabled');
        $this->addSql('ALTER TABLE app_user DROP theme');
        $this->addSql('ALTER TABLE app_user DROP created_at');
        $this->addSql('ALTER TABLE app_user DROP last_login_at');
    }
}
