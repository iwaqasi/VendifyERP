<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Database-agnostic SQL compatibility helper enabling VendifyERP to run
 * cleanly on both MySQL and PostgreSQL during and after the migration.
 */
class SqlCompat
{
    /**
     * Check whether the active (or specified) connection uses PostgreSQL.
     */
    public static function isPostgres(?string $connection = null): bool
    {
        return DB::connection($connection)->getDriverName() === 'pgsql';
    }

    /**
     * Driver-aware DATE_FORMAT / TO_CHAR expression.
     *
     * Accepts standard MySQL format tokens (%Y, %y, %m, %d, %H, %i, %s, %M, %b, %W)
     * and translates them to PostgreSQL TO_CHAR format patterns when running on pgsql.
     */
    public static function dateFormat(string $column, string $mysqlFormat, ?string $connection = null, ?bool $forcePgsql = null): string
    {
        $usePgsql = $forcePgsql ?? self::isPostgres($connection);

        if (! $usePgsql) {
            return "DATE_FORMAT({$column}, '{$mysqlFormat}')";
        }

        $pgFormat = strtr($mysqlFormat, [
            '%Y' => 'YYYY',
            '%y' => 'YY',
            '%m' => 'MM',
            '%d' => 'DD',
            '%H' => 'HH24',
            '%h' => 'HH12',
            '%i' => 'MI',
            '%s' => 'SS',
            '%M' => 'FMMonth',
            '%b' => 'Mon',
            '%W' => 'FMDay',
        ]);

        return "TO_CHAR({$column}, '{$pgFormat}')";
    }

    /**
     * Driver-aware GROUP_CONCAT / STRING_AGG expression.
     */
    public static function groupConcat(string $column, string $separator = ',', ?string $connection = null, ?bool $forcePgsql = null): string
    {
        $usePgsql = $forcePgsql ?? self::isPostgres($connection);
        $escapedSep = str_replace("'", "''", $separator);

        if (! $usePgsql) {
            return "GROUP_CONCAT({$column} SEPARATOR '{$escapedSep}')";
        }

        return "STRING_AGG(CAST({$column} AS TEXT), '{$escapedSep}')";
    }

    /**
     * Case-insensitive LIKE operator (ILIKE on PostgreSQL, LIKE on MySQL).
     */
    public static function likeOperator(?string $connection = null, ?bool $forcePgsql = null): string
    {
        $usePgsql = $forcePgsql ?? self::isPostgres($connection);

        return $usePgsql ? 'ILIKE' : 'LIKE';
    }

    /**
     * ANSI SQL COALESCE (works identically on MySQL and PostgreSQL, replacing IFNULL).
     */
    public static function coalesce(string $expression, string $fallback): string
    {
        return "COALESCE({$expression}, {$fallback})";
    }
}
