<?php

namespace Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * The app of one test, with the file cache in memory. The shop keeps its catalogue there for half a minute, so on disk
     * a test saw the articles of the test before it, or of a run next to it.
     */
    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = parent::createApplication();
        $app->make(Repository::class)->set('cache.stores.file', ['driver' => 'array', 'serialize' => true]);

        return $app;
    }

    /**
     * Drops the functions an earlier run left in this database: migrate:fresh drops only tables, and then a migration that
     * creates a function stops on the second run.
     *
     * @return mixed[]
     */
    protected function setUpTraits(): array
    {
        if (! RefreshDatabaseState::$migrated && in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            DB::unprepared(<<<'SQL'
                DO $$
                DECLARE name text;
                BEGIN
                    FOR name IN
                        SELECT p.oid::regprocedure::text FROM pg_proc p
                        WHERE p.pronamespace = current_schema()::regnamespace AND p.prokind = 'f'
                          AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.classid = 'pg_proc'::regclass AND d.objid = p.oid AND d.deptype = 'e')
                    LOOP
                        EXECUTE 'DROP FUNCTION IF EXISTS '||name||' CASCADE';
                    END LOOP;
                END $$
                SQL);
        }

        return parent::setUpTraits();
    }
}
