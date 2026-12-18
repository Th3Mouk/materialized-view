<?php

declare(strict_types=1);

namespace Th3Mouk\MaterializedView\Tests\Integration\Privilege;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Th3Mouk\MaterializedView\Core\Definition\InlineSqlSource;
use Th3Mouk\MaterializedView\Core\Definition\MaterializedViewDefinition;
use Th3Mouk\MaterializedView\Core\Definition\MaterializedViewName;
use Th3Mouk\MaterializedView\Core\MaterializedViewManager;
use Th3Mouk\MaterializedView\Core\Privilege\ObjectPrivilege;
use Th3Mouk\MaterializedView\Core\Privilege\PrivilegeSnapshotter;
use Th3Mouk\MaterializedView\Core\Registry\MaterializedViewRegistry;
use Th3Mouk\MaterializedView\Dbal\DbalConnection;

#[Group('integration')]
#[Group('privilege')]
final class MaterializedViewGrantPreservationTest extends TestCase
{
    private Connection $connection;
    private string $schema;
    private string $role;
    private bool $roleCreated = false;

    protected function setUp(): void
    {
        $dsn = getenv('MATVIEW_TEST_DATABASE_URL');
        if (false === $dsn || '' === $dsn) {
            self::markTestSkipped('MATVIEW_TEST_DATABASE_URL is not configured.');
        }

        $this->connection = DriverManager::getConnection((new DsnParser(['postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql']))->parse($dsn));
        $suffix = bin2hex(random_bytes(5));
        $this->schema = 'mv_acl_'.$suffix;
        $this->role = ' "Public" '.$suffix.' ';
        $this->connection->executeStatement('CREATE ROLE '.$this->connection->quoteIdentifier($this->role).' NOLOGIN');
        $this->roleCreated = true;
        $this->connection->executeStatement('CREATE SCHEMA '.$this->connection->quoteIdentifier($this->schema));
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            if (isset($this->schema)) {
                $this->connection->executeStatement('DROP SCHEMA IF EXISTS '.$this->connection->quoteIdentifier($this->schema).' CASCADE');
            }
            if ($this->roleCreated) {
                $this->connection->executeStatement('DROP ROLE '.$this->connection->quoteIdentifier($this->role));
            }
            $this->connection->close();
        }
    }

    public function testRebuildPreservesPublicAndEscapedRoleGrantWithGrantOption(): void
    {
        $name = $this->schema.'.report';
        $view = $this->connection->quoteIdentifier($this->schema).'.report';
        $manager = MaterializedViewManager::forConnection($this->connection);
        $first = MaterializedViewDefinition::create($name)->fromSql(InlineSqlSource::fromString('SELECT 1 AS id'));
        $manager->syncAll(MaterializedViewRegistry::fromDefinitions([$first]));

        $this->connection->executeStatement('GRANT SELECT ON '.$view.' TO PUBLIC');
        $this->connection->executeStatement('GRANT SELECT ON '.$view.' TO '.$this->connection->quoteIdentifier($this->role).' WITH GRANT OPTION');

        $changed = MaterializedViewDefinition::create($name)->fromSql(InlineSqlSource::fromString('SELECT 2 AS id'));
        $manager->syncAll(MaterializedViewRegistry::fromDefinitions([$changed]));

        $snapshot = (new PrivilegeSnapshotter(new DbalConnection($this->connection)))
            ->capture(MaterializedViewName::create($this->schema, 'report'));
        $public = ObjectPrivilege::granted('PUBLIC', 'SELECT');
        $role = ObjectPrivilege::fromCatalogRow($this->role, 'SELECT', 'YES', false);
        self::assertTrue(array_any($snapshot->all(), static fn (ObjectPrivilege $grant): bool => $grant->equals($public)));
        self::assertTrue(array_any($snapshot->all(), static fn (ObjectPrivilege $grant): bool => $grant->equals($role)));
    }
}
