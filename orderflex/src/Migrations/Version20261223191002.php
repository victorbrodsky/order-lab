<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use App\Migration\PostgresMigration;

/**
 * Protected Time Off (faculty sick leave): vacreq_protected + vacreq_protected_period tables
 * and protected time off settings columns on vacreq_siteparameter.
 */
final class Version20261223191002 extends PostgresMigration
{
    public function getDescription(): string
    {
        return 'Protected Time Off (sick leave) tracking: vacreq_protected, vacreq_protected_period, vacreq_siteparameter protected* columns';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SEQUENCE vacreq_protected_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE SEQUENCE vacreq_protected_period_id_seq INCREMENT BY 1 MINVALUE 1 START 1');

        $this->addSql('CREATE TABLE vacreq_protected (id INT NOT NULL, createDate TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, updateDate TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, phone VARCHAR(255) DEFAULT NULL, status VARCHAR(255) DEFAULT NULL, leaveType VARCHAR(255) DEFAULT NULL, comment TEXT DEFAULT NULL, approvedRejectDate TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, approverComment TEXT DEFAULT NULL, extraStatus VARCHAR(255) DEFAULT NULL, user_id INT DEFAULT NULL, submitter_id INT DEFAULT NULL, updateAuthor INT DEFAULT NULL, institution_id INT DEFAULT NULL, approver_id INT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE TABLE vacreq_protected_period (id INT NOT NULL, startDate DATE DEFAULT NULL, startTime VARCHAR(255) DEFAULT NULL, endDate DATE DEFAULT NULL, endTime VARCHAR(255) DEFAULT NULL, quantityHours NUMERIC(6, 2) DEFAULT NULL, request_id INT DEFAULT NULL, PRIMARY KEY(id))');

        $this->addSql('CREATE INDEX IDX_FCA85B6CA76ED395 ON vacreq_protected (user_id)');
        $this->addSql('CREATE INDEX IDX_FCA85B6C919E5513 ON vacreq_protected (submitter_id)');
        $this->addSql('CREATE INDEX IDX_FCA85B6C505FD3E0 ON vacreq_protected (updateAuthor)');
        $this->addSql('CREATE INDEX IDX_FCA85B6C10405986 ON vacreq_protected (institution_id)');
        $this->addSql('CREATE INDEX IDX_FCA85B6CBB23766C ON vacreq_protected (approver_id)');
        $this->addSql('CREATE INDEX IDX_9A335AA0427EB8A5 ON vacreq_protected_period (request_id)');

        $this->addSql('ALTER TABLE vacreq_protected ADD CONSTRAINT FK_FCA85B6CA76ED395 FOREIGN KEY (user_id) REFERENCES user_fosuser (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE vacreq_protected ADD CONSTRAINT FK_FCA85B6C919E5513 FOREIGN KEY (submitter_id) REFERENCES user_fosuser (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE vacreq_protected ADD CONSTRAINT FK_FCA85B6C505FD3E0 FOREIGN KEY (updateAuthor) REFERENCES user_fosuser (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE vacreq_protected ADD CONSTRAINT FK_FCA85B6C10405986 FOREIGN KEY (institution_id) REFERENCES user_institution (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE vacreq_protected ADD CONSTRAINT FK_FCA85B6CBB23766C FOREIGN KEY (approver_id) REFERENCES user_fosuser (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE vacreq_protected_period ADD CONSTRAINT FK_9A335AA0427EB8A5 FOREIGN KEY (request_id) REFERENCES vacreq_protected (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('ALTER TABLE vacreq_siteparameter ADD enableProtectedTimeOff BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedTimeEarnedHours INT DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedTimeWorkedHours INT DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedBenefitsGuideUrl TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedMonthlyAccrualHours INT DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedAnnualCapHours INT DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedStatutoryCapHours INT DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedUnpaidHoursPerYear INT DEFAULT NULL');
        $this->addSql('ALTER TABLE vacreq_siteparameter ADD protectedCarryOverCapHours INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP enableProtectedTimeOff');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedTimeEarnedHours');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedTimeWorkedHours');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedBenefitsGuideUrl');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedMonthlyAccrualHours');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedAnnualCapHours');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedStatutoryCapHours');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedUnpaidHoursPerYear');
        $this->addSql('ALTER TABLE vacreq_siteparameter DROP protectedCarryOverCapHours');

        $this->addSql('DROP TABLE vacreq_protected_period');
        $this->addSql('DROP TABLE vacreq_protected');
        $this->addSql('DROP SEQUENCE vacreq_protected_period_id_seq CASCADE');
        $this->addSql('DROP SEQUENCE vacreq_protected_id_seq CASCADE');
    }
}
