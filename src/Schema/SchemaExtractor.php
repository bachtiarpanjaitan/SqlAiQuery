<?php

namespace Btx\SqlAiQuery\Schema;

use PDO;
use Btx\SqlAiQuery\Exceptions\SqlAiQueryException;

/**
 * Extracts the database schema and converts it into a human-readable
 * description that is injected into the AI system prompt.
 *
 * Supports filtering to specific tables/views via the $only parameter.
 */
class SchemaExtractor
{
    // -------------------------------------------------------------------------
    // Build from a PDO connection (auto-introspect the live database)
    //
    // @param string[] $only  Whitelist of table/view names to include.
    //                        Empty array = include everything.
    // -------------------------------------------------------------------------

    public static function fromPdo(PDO $pdo, ?string $database = null, array $only = []): string
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        return match ($driver) {
            'mysql'  => static::fromMysql($pdo, $database, $only),
            'sqlite' => static::fromSqlite($pdo, $only),
            'pgsql'  => static::fromPostgres($pdo, $database, $only),
            default  => throw new SqlAiQueryException("Unsupported PDO driver: {$driver}"),
        };
    }

    // -------------------------------------------------------------------------
    // Build from a manually provided schema array
    //
    // @param string[] $only  Whitelist of table names to include.
    // -------------------------------------------------------------------------

    public static function fromArray(array $schema, array $only = []): string
    {
        if (!empty($only)) {
            $schema = array_intersect_key($schema, array_flip($only));

            static::assertAllFound($only, array_keys($schema));
        }

        return static::renderSchema($schema);
    }

    // -------------------------------------------------------------------------
    // Build from a raw SQL CREATE TABLE / CREATE VIEW string (DDL)
    // -------------------------------------------------------------------------

    public static function fromDdl(string $ddl): string
    {
        return "The database schema is defined by the following DDL:\n\n```sql\n{$ddl}\n```";
    }

    // -------------------------------------------------------------------------
    // Driver-specific introspection
    // -------------------------------------------------------------------------

    private static function fromMysql(PDO $pdo, ?string $database, array $only): string
    {
        if ($database === null) {
            $database = $pdo->query('SELECT DATABASE()')->fetchColumn();
        }

        // Fetch both TABLEs and VIEWs.
        $rows = $pdo->query(
            "SELECT TABLE_NAME, TABLE_TYPE
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = " . $pdo->quote($database) . "
             ORDER BY TABLE_NAME"
        )->fetchAll(PDO::FETCH_ASSOC);

        $schema = [];

        foreach ($rows as $row) {
            $table   = $row['TABLE_NAME'];
            $objType = str_contains($row['TABLE_TYPE'], 'VIEW') ? 'VIEW' : 'TABLE';

            // Apply whitelist filter.
            if (!empty($only) && !in_array($table, $only, true)) {
                continue;
            }

            $cols = $pdo->query(
                "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, COLUMN_DEFAULT, EXTRA
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = " . $pdo->quote($database) . "
                   AND TABLE_NAME   = " . $pdo->quote($table) . "
                 ORDER BY ORDINAL_POSITION"
            )->fetchAll(PDO::FETCH_ASSOC);

            foreach ($cols as $col) {
                $schema[$table][$col['COLUMN_NAME']] = [
                    'type'     => $col['COLUMN_TYPE'],
                    'nullable' => $col['IS_NULLABLE'] === 'YES',
                    'key'      => $col['COLUMN_KEY'],
                    'default'  => $col['COLUMN_DEFAULT'],
                    'extra'    => $col['EXTRA'],
                    '_objType' => $objType,
                ];
            }

            // Foreign keys (only for base tables, not views).
            if ($objType === 'TABLE') {
                $fks = $pdo->query(
                    "SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
                     FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = " . $pdo->quote($database) . "
                       AND TABLE_NAME   = " . $pdo->quote($table) . "
                       AND REFERENCED_TABLE_NAME IS NOT NULL"
                )->fetchAll(PDO::FETCH_ASSOC);

                foreach ($fks as $fk) {
                    $schema[$table][$fk['COLUMN_NAME']]['foreign_key'] =
                        "{$fk['REFERENCED_TABLE_NAME']}.{$fk['REFERENCED_COLUMN_NAME']}";
                }
            }
        }

        if (!empty($only)) {
            static::assertAllFound($only, array_keys($schema));
        }

        return static::renderSchema($schema);
    }

    private static function fromSqlite(PDO $pdo, array $only): string
    {
        // sqlite_master holds both tables and views.
        $rows = $pdo->query(
            "SELECT name, type FROM sqlite_master
             WHERE type IN ('table', 'view') AND name NOT LIKE 'sqlite_%'
             ORDER BY name"
        )->fetchAll(PDO::FETCH_ASSOC);

        $schema = [];

        foreach ($rows as $row) {
            $table   = $row['name'];
            $objType = strtoupper($row['type']); // TABLE | VIEW

            if (!empty($only) && !in_array($table, $only, true)) {
                continue;
            }

            $cols = $pdo->query("PRAGMA table_info(" . $pdo->quote($table) . ")")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($cols as $col) {
                $schema[$table][$col['name']] = [
                    'type'     => $col['type'],
                    'nullable' => $col['notnull'] === '0',
                    'key'      => $col['pk'] ? 'PRI' : '',
                    'default'  => $col['dflt_value'],
                    '_objType' => $objType,
                ];
            }
        }

        if (!empty($only)) {
            static::assertAllFound($only, array_keys($schema));
        }

        return static::renderSchema($schema);
    }

    private static function fromPostgres(PDO $pdo, ?string $database, array $only): string
    {
        $rows = $pdo->query(
            "SELECT table_name, table_type
             FROM information_schema.tables
             WHERE table_schema = 'public'
               AND table_type IN ('BASE TABLE', 'VIEW')
             ORDER BY table_name"
        )->fetchAll(PDO::FETCH_ASSOC);

        $schema = [];

        foreach ($rows as $row) {
            $table   = $row['table_name'];
            $objType = $row['table_type'] === 'VIEW' ? 'VIEW' : 'TABLE';

            if (!empty($only) && !in_array($table, $only, true)) {
                continue;
            }

            $cols = $pdo->query(
                "SELECT column_name, data_type, is_nullable, column_default
                 FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = " . $pdo->quote($table) . "
                 ORDER BY ordinal_position"
            )->fetchAll(PDO::FETCH_ASSOC);

            foreach ($cols as $col) {
                $schema[$table][$col['column_name']] = [
                    'type'     => $col['data_type'],
                    'nullable' => $col['is_nullable'] === 'YES',
                    'default'  => $col['column_default'],
                    '_objType' => $objType,
                ];
            }
        }

        if (!empty($only)) {
            static::assertAllFound($only, array_keys($schema));
        }

        return static::renderSchema($schema);
    }

    // -------------------------------------------------------------------------
    // Renderer
    // -------------------------------------------------------------------------

    private static function renderSchema(array $schema): string
    {
        if (empty($schema)) {
            return 'No tables or views found matching the given criteria.';
        }

        $lines = ["The database contains the following objects:\n"];

        foreach ($schema as $table => $columns) {
            $firstCol = reset($columns);
            $objType  = $firstCol['_objType'] ?? 'TABLE';

            $lines[] = "{$objType} `{$table}`:";

            foreach ($columns as $colName => $meta) {
                $type     = $meta['type']     ?? 'UNKNOWN';
                $nullable = ($meta['nullable'] ?? true) ? 'NULL' : 'NOT NULL';
                $key      = !empty($meta['key'])         ? "[{$meta['key']}]"             : '';
                $fk       = !empty($meta['foreign_key']) ? "→ FK({$meta['foreign_key']})" : '';
                $extra    = !empty($meta['extra'])        ? "({$meta['extra']})"           : '';

                $lines[] = "  - {$colName}: {$type} {$nullable} {$key} {$extra} {$fk}";
            }

            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    // -------------------------------------------------------------------------
    // Guard: warn if a requested table/view was not found in the DB
    // -------------------------------------------------------------------------

    private static function assertAllFound(array $requested, array $found): void
    {
        $missing = array_diff($requested, $found);

        if (!empty($missing)) {
            throw new SqlAiQueryException(
                'The following tables/views were not found in the database: ' . implode(', ', $missing)
            );
        }
    }
}
