<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * KPK Blacklist > Company: a whole company can be blacklisted (submissionFor COMPANY).
 * The row's name is the company name; company_reg_no is the SSM / registration number.
 */
class CompanyBlacklist extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('submission_for', 'blacklist')) {
            $this->forge->addColumn('blacklist', [
                'submission_for'  => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'INDIVIDUAL', 'after' => 'id'],
                'company_reg_no'  => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'name'],
                'company_country' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'company_reg_no'],
                'business_type'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'company_country'],
            ]);
            $this->db->query('CREATE INDEX idx_blacklist_company ON blacklist (submission_for, company_reg_no)');
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('submission_for', 'blacklist')) {
            $this->db->query('DROP INDEX idx_blacklist_company ON blacklist');
            $this->forge->dropColumn('blacklist', ['submission_for', 'company_reg_no', 'company_country', 'business_type']);
        }
    }
}
