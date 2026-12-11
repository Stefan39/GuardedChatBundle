<?php

declare(strict_types=1);

namespace Stejac\GuardedChatBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\SchemaTool;
use Stejac\GuardedChatBundle\Tests\Support\KernelTestCase;

/**
 * Apps that already run the chat tables from before this bundle existed switch over by accepting only an
 * empty `doctrine:migrations:diff`. This pins the mapping to that schema through the PostgreSQL DDL it
 * generates: table, column and index names, column types, defaults and the foreign key. DBAL compares
 * columns by their declaration SQL, so equal DDL means an empty diff.
 *
 * Comparing DDL instead of DBAL's schema objects keeps the test away from their getters, which DBAL 4
 * deprecates one minor release at a time. Column order inside CREATE TABLE follows the entities.
 *
 * The test kernel keeps Doctrine's default naming strategy on purpose: the explicit column names in
 * the entities must make the result independent of whatever strategy the host app configures.
 */
final class SchemaCompatibilityTest extends KernelTestCase
{
    public function testChatSessionMatchesTheExistingTable(): void
    {
        self::assertSame([
            "CREATE TABLE chat_session (id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_message_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, message_count INT NOT NULL, history JSON DEFAULT '[]' NOT NULL, PRIMARY KEY (id))",
        ], $this->ddlFor('chat_session'));
    }

    public function testChatMessageMatchesTheExistingTable(): void
    {
        self::assertSame([
            'ALTER TABLE chat_message ADD FOREIGN KEY (session_id) REFERENCES chat_session (id) ON DELETE CASCADE NOT DEFERRABLE',
            'CREATE INDEX idx_chat_message_created_at ON chat_message (created_at)',
            'CREATE INDEX idx_chat_message_session ON chat_message (session_id)',
            'CREATE TABLE chat_message (id UUID NOT NULL, role VARCHAR(20) NOT NULL, content TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, context_snippet_ids JSONB DEFAULT NULL, session_id UUID NOT NULL, PRIMARY KEY (id))',
        ], $this->ddlFor('chat_message'));
    }

    public function testChatPromptMatchesTheExistingTableIncludingThePartialUniqueIndex(): void
    {
        self::assertSame([
            'CREATE INDEX idx_chat_prompt_active ON chat_prompt (active)',
            'CREATE TABLE chat_prompt (id UUID NOT NULL, content TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, active BOOLEAN DEFAULT false NOT NULL, PRIMARY KEY (id))',
            'CREATE UNIQUE INDEX uniq_chat_prompt_active ON chat_prompt (active) WHERE (active = true)',
        ], $this->ddlFor('chat_prompt'));
    }

    public function testChatKnowledgeSnippetMatchesTheExistingTable(): void
    {
        self::assertSame([
            'CREATE INDEX idx_chat_knowledge_active ON chat_knowledge_snippet (active)',
            'CREATE TABLE chat_knowledge_snippet (id UUID NOT NULL, title VARCHAR(200) NOT NULL, question TEXT DEFAULT NULL, content TEXT NOT NULL, priority SMALLINT DEFAULT 1 NOT NULL, source_url VARCHAR(500) DEFAULT NULL, active BOOLEAN DEFAULT true NOT NULL, source VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))',
        ], $this->ddlFor('chat_knowledge_snippet'));
    }

    public function testNoOtherTablesAreMapped(): void
    {
        $this->boot(createSchema: false);

        $names = array_map(static fn (ClassMetadata $metadata): string => $metadata->getTableName(), $this->allMetadata());
        sort($names);

        self::assertSame(['chat_knowledge_snippet', 'chat_message', 'chat_prompt', 'chat_session'], $names);
    }

    /**
     * Statements that create or alter the table, sorted, since their order is not part of the contract.
     *
     * @return list<string>
     */
    private function ddlFor(string $tableName): array
    {
        $this->boot(createSchema: false);

        $schema = (new SchemaTool($this->entityManager()))->getSchemaFromMetadata($this->allMetadata());
        $pattern = sprintf('/^(CREATE TABLE|ALTER TABLE|CREATE (UNIQUE )?INDEX \w+ ON) %s /', preg_quote($tableName, '/'));
        $statements = [];
        foreach ($schema->toSql($this->postgresPlatform()) as $statement) {
            if (1 === preg_match($pattern, $statement)) {
                // The constraint name is generated and was never part of the contract; ORM 3.8 with the
                // schema editor API leaves it to the database.
                $statements[] = (string) preg_replace('/ ADD CONSTRAINT \w+ FOREIGN KEY /', ' ADD FOREIGN KEY ', $statement);
            }
        }
        sort($statements);

        return $statements;
    }

    /** Built by a connection, which also hands it the type registry; with a server version it never connects. */
    private function postgresPlatform(): AbstractPlatform
    {
        return DriverManager::getConnection(['driver' => 'pdo_pgsql', 'serverVersion' => '16'])->getDatabasePlatform();
    }

    /** @return list<ClassMetadata<object>> */
    private function allMetadata(): array
    {
        return $this->entityManager()->getMetadataFactory()->getAllMetadata();
    }
}
