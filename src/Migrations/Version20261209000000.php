<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Migrations;

use ArchIM\Party\Infrastructure\PartyAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Party's tables that its first command may read before any projection ran: the keys of personal data and the parties
 * (`PartyAssembly::schemaSql()`, idempotent). The kernel's Ecotone tables are created by
 * `ecotone:migration:database:setup --initialize`, the projections' tables by the projections.
 *
 * A new deployment runs the whole list as it is now; a later change of these tables is one more idempotent statement
 * in `schemaSql()` and a migration of its own running it, for deployments where this one has already run.
 */
final class Version20261209000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Party: keys of personal data and parties';
    }

    public function up(Schema $schema): void
    {
        foreach (new PartyAssembly()->schemaSql() as $statement) {
            $this->addSql($statement);
        }
    }

}
