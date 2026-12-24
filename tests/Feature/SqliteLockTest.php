<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

class SqliteLockTest extends TestCase
{
    public function test_a_transaction_takes_the_write_lock_when_it_starts(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'oflock');
        $base = ['driver' => 'sqlite', 'database' => $file, 'busy_timeout' => 200, 'journal_mode' => 'WAL',
            'transaction_mode' => 'IMMEDIATE'];
        config(['database.connections.lock_a' => $base, 'database.connections.lock_b' => $base]);

        try {
            DB::connection('lock_a')->statement('CREATE TABLE t (n integer)');
            DB::connection('lock_b')->select('SELECT * FROM t');
            DB::connection('lock_a')->beginTransaction();
            DB::connection('lock_a')->select('SELECT * FROM t');

            // A second writer must be held at the start, not fail halfway after reading.
            $this->expectException(Throwable::class);
            $this->expectExceptionMessage('database is locked');
            DB::connection('lock_b')->beginTransaction();
        } finally {
            DB::connection('lock_a')->rollBack();
            DB::purge('lock_a');
            DB::purge('lock_b');
            @unlink($file);
        }
    }
}
