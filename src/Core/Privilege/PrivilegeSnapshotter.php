<?php

declare(strict_types=1);

namespace Th3Mouk\MaterializedView\Core\Privilege;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Th3Mouk\MaterializedView\Core\Database\Connection;
use Th3Mouk\MaterializedView\Core\Definition\MaterializedViewName;

final readonly class PrivilegeSnapshotter
{
    private const string GRANTS_QUERY = <<<'SQL'
        SELECT CASE WHEN acl.grantee = 0 THEN 'PUBLIC' ELSE pg_get_userbyid(acl.grantee) END AS grantee,
               acl.privilege_type,
               CASE WHEN acl.is_grantable THEN 'YES' ELSE 'NO' END AS is_grantable,
               CASE WHEN acl.grantee = 0 THEN 'YES' ELSE 'NO' END AS is_public
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace
        CROSS JOIN LATERAL aclexplode(c.relacl) AS acl
        WHERE n.nspname = :schema
          AND c.relname = :name
          AND c.relkind = 'm'
        SQL;

    private LoggerInterface $logger;

    public function __construct(
        private Connection $connection,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function capture(MaterializedViewName $view): PrivilegeSnapshot
    {
        $rows = $this->connection->fetchAllAssociative(
            self::GRANTS_QUERY,
            [
                'schema' => $view->schema,
                'name' => $view->name,
            ],
        );

        $privileges = [];

        foreach ($rows as $row) {
            $privileges[] = ObjectPrivilege::fromCatalogRow(
                grantee: (string) $row['grantee'],
                privilegeType: (string) $row['privilege_type'],
                isGrantable: (string) $row['is_grantable'],
                publicGrantee: isset($row['is_public']) ? 'YES' === $row['is_public'] : null,
            );
        }

        $this->logger->debug('Snapshotted grants for materialized view "{view}".', [
            'view' => $view->qualifiedName(),
            'count' => \count($privileges),
        ]);

        return PrivilegeSnapshot::forView($view, $privileges);
    }
}
