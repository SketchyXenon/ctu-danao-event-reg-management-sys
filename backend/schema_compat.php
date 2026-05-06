<?php
// ============================================================
//  schema_compat.php
//  Small helpers for feature detection against older databases
// ============================================================

if (!function_exists('schema_table_exists')) {
    function schema_table_exists(PDO $pdo, string $table): bool
    {
        static $cache = [];
        $key = strtolower($table);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*)
                   FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = ?"
            );
            $stmt->execute([$table]);
            return $cache[$key] = ((int) $stmt->fetchColumn() > 0);
        } catch (PDOException $e) {
            error_log('schema_table_exists failed for ' . $table . ': ' . $e->getMessage());
            return $cache[$key] = false;
        }
    }
}

if (!function_exists('schema_column_exists')) {
    function schema_column_exists(PDO $pdo, string $table, string $column): bool
    {
        static $cache = [];
        $key = strtolower($table . '.' . $column);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*)
                   FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = ?
                    AND COLUMN_NAME = ?"
            );
            $stmt->execute([$table, $column]);
            return $cache[$key] = ((int) $stmt->fetchColumn() > 0);
        } catch (PDOException $e) {
            error_log('schema_column_exists failed for ' . $table . '.' . $column . ': ' . $e->getMessage());
            return $cache[$key] = false;
        }
    }
}

if (!function_exists('schema_columns_exist')) {
    /**
     * @param string[] $columns
     */
    function schema_columns_exist(PDO $pdo, string $table, array $columns): bool
    {
        foreach ($columns as $column) {
            if (!schema_column_exists($pdo, $table, $column)) {
                return false;
            }
        }

        return true;
    }
}
