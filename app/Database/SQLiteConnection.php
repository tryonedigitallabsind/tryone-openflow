<?php

namespace App\Database;

use Illuminate\Database\SQLiteConnection as BaseConnection;

/**
 * Makes transactions take the write lock when they start.
 *
 * PHP 8.2 and 8.3 can only open DEFERRED SQLite transactions. Such a transaction reads first and asks for
 * the write lock later, and SQLite then fails at once with "database is locked" instead of waiting. This
 * happened when the queue worker and the website wrote at the same time. A harmless write as the first
 * statement takes the lock up front, so busy_timeout applies. PHP 8.4+ uses BEGIN IMMEDIATE natively.
 */
class SQLiteConnection extends BaseConnection
{
    protected function executeBeginTransactionStatement()
    {
        parent::executeBeginTransactionStatement();

        if (version_compare(PHP_VERSION, '8.4.0', '<')) {
            // Write without reading first. OpenFlow does not use user_version for anything.
            $this->getPdo()->exec('PRAGMA user_version = 0');
        }
    }
}
