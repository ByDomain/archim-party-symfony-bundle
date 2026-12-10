<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Migrations;

use ArchIM\Party\Infrastructure\PartyAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The relationships' table, which the HTTP API reads before any relationship was added, before the projection ran
 * (`PartyAssembly::relationshipsSchemaSql()`, idempotent). A new deployment already has it from the first migration.
 */
final class Version20261211000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Party: relationships';
    }

    public function up(Schema $schema): void
    {
        foreach (new PartyAssembly()->relationshipsSchemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
