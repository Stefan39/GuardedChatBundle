<?php

declare(strict_types=1);

namespace Stejac\GuardedChatBundle\Tests\Integration;

use Doctrine\ORM\Tools\SchemaTool;
use Stejac\GuardedChatBundle\Tests\Support\PostgresTestCase;

/**
 * The other half of {@see SchemaCompatibilityTest}: what PostgreSQL reports back for the created tables
 * must match the mapping again, or `doctrine:migrations:diff` would never come out empty. This covers the
 * introspection side, e.g. a JSONB column read back as JSON with the jsonb option against the JSONB type.
 */
final class PostgresSchemaDiffTest extends PostgresTestCase
{
    public function testTheCreatedSchemaNeedsNoUpdate(): void
    {
        $this->bootPostgres();
        $em = $this->entityManager();

        self::assertSame([], (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata()));
    }
}
