<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The whole database as one packed SQL file, kept where no web address reaches it.
 * Read back and counted before anybody relies on it.
 */
final class DatabaseCopy
{
    /** Only their shape: what is in them is made again by itself. */
    private const SHAPE_ONLY = ['cache', 'cache_locks', 'sessions'];

    /** @return array{path: string, bytes: int, rows: array<string, int>} */
    public function make(string $why): array
    {
        $dir = storage_path('app/private/backups');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('The folder for backups could not be made.');
        }
        $path = $dir.'/'.now()->format('Y-m-d_His').'_'.preg_replace('/[^a-z0-9-]+/', '-', strtolower($why)).'.sql.gz';
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        $file = gzopen($path, 'wb6');
        if ($file === false) {
            throw new RuntimeException('The backup could not be written.');
        }
        chmod($path, 0600);
        $put = function (string $words) use ($file): void {
            if (gzwrite($file, $words) !== strlen($words)) {
                throw new RuntimeException('The backup could not be written. The disk may be full.');
            }
        };
        $rows = [];
        // One moment in time for every table.
        DB::beginTransaction();
        try {
            $put($mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n" : "PRAGMA foreign_keys=OFF;\n");
            foreach ($this->tables($mysql) as $table => $shape) {
                $q = fn (string $x) => $mysql ? '`'.str_replace('`', '``', $x).'`' : '"'.str_replace('"', '""', $x).'"';
                $put("-- table {$table}\nDROP TABLE IF EXISTS {$q($table)};\n{$shape};\n");
                $rows[$table] = 0;
                if (in_array($table, self::SHAPE_ONLY, true)) {
                    continue;
                }
                $made = $mysql ? array_column(DB::select("SHOW COLUMNS FROM {$q($table)} WHERE Extra LIKE '%GENERATED%'"), 'Field') : [];
                $columns = array_values(array_diff(DB::getSchemaBuilder()->getColumnListing($table), $made));
                $all = DB::table($table)->select($columns);
                $lot = [];
                $names = implode(',', array_map($q, $columns));
                $flush = function () use (&$lot, $put, $q, $table, $names): void {
                    if ($lot !== []) {
                        $put("INSERT INTO {$q($table)} ({$names}) VALUES\n".implode(",\n", $lot).";\n");
                        $lot = [];
                    }
                };
                foreach (in_array('id', $columns, true) ? $all->lazyById(500) : $all->orderBy($columns[0])->lazy(500) as $row) {
                    $lot[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : DB::getPdo()->quote((string) $v)), array_values((array) $row))).')';
                    $rows[$table]++;
                    if (count($lot) >= 100) {
                        $flush();
                    }
                }
                $flush();
                $put("-- rows {$table} {$rows[$table]}\n");
            }
            $put(($mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : '').'-- whole '.count($rows)."\n");
        } finally {
            DB::rollBack();
            gzclose($file);
        }
        $this->check($path, $rows);

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $rows];
    }

    /** @return array<string, string> table => how it is made */
    private function tables(bool $mysql): array
    {
        if (! $mysql) {
            return collect(DB::select("select name, sql from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"))->pluck('sql', 'name')->all();
        }
        $out = [];
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $t) {
            $name = (string) array_values((array) $t)[0];
            $out[$name] = (string) ((array) DB::selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $name).'`'))['Create Table'];
        }

        return $out;
    }

    private function check(string $path, array $rows): void
    {
        $file = gzopen($path, 'rb');
        $said = [];
        $whole = false;
        while ($file !== false && ($line = gzgets($file)) !== false) {
            if (str_starts_with($line, '-- rows ') && preg_match('/^-- rows (\S+) (\d+)$/', rtrim($line), $m) === 1) {
                $said[$m[1]] = (int) $m[2];
            }
            $whole = rtrim($line) === '-- whole '.count($rows);
        }
        $file === false || gzclose($file);
        if (! $whole || array_diff_assoc(array_diff_key($rows, array_flip(self::SHAPE_ONLY)), $said) !== []) {
            throw new RuntimeException('The backup is not whole.');
        }
    }
}
