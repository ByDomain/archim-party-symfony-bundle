<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Migrations;

use ArchIM\Party\Infrastructure\PartyAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The addresses' table, which the HTTP API lists for a party that has no address yet, before the projection ran
 * (`PartyAssembly::addressesSchemaSql()`, idempotent). A new deployment already has it from the first migration.
 */
final class Version20261210000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Party: addresses';
    }

    public function up(Schema $schema): void
    {
        foreach (new PartyAssembly()->addressesSchemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
