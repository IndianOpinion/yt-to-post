<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Jobs;

/**
 * Lock rows in the options table, written with single SQL statements so
 * each step is atomic in the database: INSERT IGNORE on the unique
 * option_name, and UPDATE or DELETE conditional on the stored value. Core
 * add_option() is check-then-insert and is not used for this. Reads go to
 * the database, not the object cache.
 */
final class WpdbLockStore implements LockStore
{
    public function __construct(private readonly \wpdb $db)
    {
    }

    public function get(string $name): ?string
    {
        $sql = $this->db->prepare("SELECT option_value FROM {$this->db->options} WHERE option_name = %s LIMIT 1", $name);
        $v = is_string($sql) ? $this->db->get_var($sql) : null;
        return is_scalar($v) ? (string) $v : null;
    }

    public function insertIfAbsent(string $name, string $value): bool
    {
        $sql = $this->db->prepare("INSERT IGNORE INTO {$this->db->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $value);
        return $this->changed(is_string($sql) ? $this->db->query($sql) : false, $name);
    }

    public function replaceIf(string $name, string $expected, string $value): bool
    {
        $sql = $this->db->prepare("UPDATE {$this->db->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $expected);
        return $this->changed(is_string($sql) ? $this->db->query($sql) : false, $name);
    }

    public function deleteIf(string $name, string $expected): bool
    {
        $sql = $this->db->prepare("DELETE FROM {$this->db->options} WHERE option_name = %s AND option_value = %s", $name, $expected);
        return $this->changed(is_string($sql) ? $this->db->query($sql) : false, $name);
    }

    private function changed(mixed $rows, string $name): bool
    {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($name, 'options');
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
        }
        return $rows === 1;
    }
}
