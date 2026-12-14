<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateMailingListNeighborhoods extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Creates the mailing_list_neighborhoods join table
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('mailing_list_neighborhoods', [
            'collation' => 'utf8mb4_unicode_ci',
            'encoding' => 'utf8mb4',
        ])
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('mailing_list_id', 'integer', [
                'null' => false,
            ])
            ->addColumn('neighborhood_id', 'integer', [
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(['mailing_list_id', 'neighborhood_id'], ['unique' => true])
            ->addIndex(['neighborhood_id'])
            ->addForeignKey('mailing_list_id', 'mailing_list', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->addForeignKey('neighborhood_id', 'neighborhoods', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->create();
    }

    /**
     * Drops the mailing_list_neighborhoods table
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('mailing_list_neighborhoods')->drop()->save();
    }
}
