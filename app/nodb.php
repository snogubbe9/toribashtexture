<?php
declare(strict_types=1);

// Preview without a database ('no_database' => true in config.php and no db.env): every query finds nothing,
// so all pages open with their empty state. Nothing is saved; index.php turns every form away.
final class NoDb {
    public function prepare($sql) { return new NoDbResult(); }
    public function query($sql) { return new NoDbResult(); }
    public function exec($sql) { return 0; }
    public function lastInsertId() { return '0'; }
    public function quote($s) { return "''"; }
    public function beginTransaction() { return true; }
    public function commit() { return true; }
    public function rollBack() { return true; }
    public function inTransaction() { return false; }
    public function getAttribute($a) { return ''; }
}
final class NoDbResult implements IteratorAggregate {
    public function execute($args = null) { return true; }
    public function bindValue(...$a) { return true; }
    public function fetch(...$a) { return false; }
    public function fetchColumn(...$a) { return false; }
    public function fetchAll(...$a) { return []; }
    public function rowCount() { return 0; }
    public function getIterator(): Traversable { return new ArrayIterator([]); }
}
