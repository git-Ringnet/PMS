<?php

namespace Tests\Feature;

use App\Console\Commands\ResetMultiDbCommand;
use Illuminate\Console\OutputStyle;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class ResetMultiDbCommandTest extends TestCase
{
    /** @var list<string> */
    private array $registeredConnections = [];

    protected function tearDown(): void
    {
        foreach ($this->registeredConnections as $conn) {
            DB::purge($conn);
        }
        $this->registeredConnections = [];

        parent::tearDown();
    }

    public function test_reset_single_db_drops_all_stored_procedures_before_migrate_fresh_and_preserves_other_schemas(): void
    {
        $routinesBySchema = [
            'pms_test_branch' => [
                'rpt_room_type_statistics',
                'rpt_arriving_rooms',
                'proc`quoted',
            ],
            'pms_other_branch' => [
                'rpt_room_type_statistics',
            ],
        ];
        $events = [];

        $connection = $this->registerFakeConnection(
            conn: 'mysql_test_branch',
            activeDatabase: 'pms_test_branch',
            routinesBySchema: $routinesBySchema,
            events: $events,
            hasMigrationsTable: true,
            tables: ['migrations', 'report_definitions'],
        );

        $proceduresAtMigrateFresh = null;
        Artisan::shouldReceive('call')
            ->once()
            ->withArgs(function (string $command, array $params) use (&$events, &$proceduresAtMigrateFresh, $connection): bool {
                $events[] = "artisan:{$command}";
                $proceduresAtMigrateFresh = $connection->routinesFor('pms_test_branch');

                return $command === 'migrate:fresh'
                    && ($params['--database'] ?? null) === 'mysql_test_branch'
                    && ($params['--force'] ?? false) === true
                    && is_array($params['--path'] ?? null)
                    && in_array('database/migrations/2026_12_23_101000_create_frontdesk_room_type_statistics.php', $params['--path'], true);
            })
            ->andReturn(0);

        $this->invokeResetSingleDb('mysql_test_branch', 'pms_test_branch', 'Chi nhánh Test (pms_test_branch)', false, 'branch');

        $this->assertSame([], $proceduresAtMigrateFresh);
        $this->assertSame([], $connection->routinesFor('pms_test_branch'));
        $this->assertSame(['rpt_room_type_statistics'], $connection->routinesFor('pms_other_branch'));
        $this->assertSame([
            'drop:DROP PROCEDURE IF EXISTS `pms_test_branch`.`rpt_room_type_statistics`',
            'drop:DROP PROCEDURE IF EXISTS `pms_test_branch`.`rpt_arriving_rooms`',
            'drop:DROP PROCEDURE IF EXISTS `pms_test_branch`.`proc``quoted`',
            'artisan:migrate:fresh',
        ], $events);
    }

    public function test_reset_single_db_aborts_before_dropping_procedures_when_connection_targets_wrong_database(): void
    {
        $routinesBySchema = [
            'pms_test_branch' => ['rpt_room_type_statistics'],
            'pms_other_branch' => ['rpt_room_type_statistics'],
        ];
        $events = [];

        $connection = $this->registerFakeConnection(
            conn: 'mysql_wrong_target',
            activeDatabase: 'pms_other_branch',
            routinesBySchema: $routinesBySchema,
            events: $events,
            hasMigrationsTable: true,
            tables: ['migrations'],
        );

        Artisan::shouldReceive('call')->never();

        try {
            $this->invokeResetSingleDb('mysql_wrong_target', 'pms_test_branch', 'Chi nhánh Test (pms_test_branch)', false, 'branch');
            $this->fail('Expected RuntimeException when active database does not match target database.');
        } catch (RuntimeException $e) {
            $this->assertSame('Kết nối mysql_wrong_target không trỏ tới database pms_test_branch.', $e->getMessage());
        }

        $this->assertSame([], $events);
        $this->assertSame(['rpt_room_type_statistics'], $connection->routinesFor('pms_test_branch'));
        $this->assertSame(['rpt_room_type_statistics'], $connection->routinesFor('pms_other_branch'));
    }

    public function test_reset_single_db_drops_procedures_and_wipes_tables_when_migrations_table_is_missing(): void
    {
        $routinesBySchema = [
            'pms_legacy_branch' => ['rpt_room_type_statistics'],
        ];
        $events = [];

        $connection = $this->registerFakeConnection(
            conn: 'mysql_legacy_branch',
            activeDatabase: 'pms_legacy_branch',
            routinesBySchema: $routinesBySchema,
            events: $events,
            hasMigrationsTable: false,
            tables: ['legacy_rooms'],
            driver: 'mariadb',
        );

        $proceduresAtWipe = null;
        $proceduresAtMigrateFresh = null;

        Artisan::shouldReceive('call')
            ->once()
            ->with('db:wipe', [
                '--database' => 'mysql_legacy_branch',
                '--force' => true,
            ])
            ->andReturnUsing(function () use (&$events, &$proceduresAtWipe, $connection): int {
                $events[] = 'artisan:db:wipe';
                $proceduresAtWipe = $connection->routinesFor('pms_legacy_branch');

                return 0;
            });

        Artisan::shouldReceive('call')
            ->once()
            ->withArgs(function (string $command, array $params) use (&$events, &$proceduresAtMigrateFresh, $connection): bool {
                $events[] = "artisan:{$command}";
                $proceduresAtMigrateFresh = $connection->routinesFor('pms_legacy_branch');

                return $command === 'migrate:fresh' && ($params['--database'] ?? null) === 'mysql_legacy_branch';
            })
            ->andReturn(0);

        $this->invokeResetSingleDb('mysql_legacy_branch', 'pms_legacy_branch', 'Chi nhánh Legacy (pms_legacy_branch)', false, 'branch');

        $this->assertSame([], $proceduresAtWipe);
        $this->assertSame([], $proceduresAtMigrateFresh);
        $this->assertSame([
            'drop:DROP PROCEDURE IF EXISTS `pms_legacy_branch`.`rpt_room_type_statistics`',
            'artisan:db:wipe',
            'artisan:migrate:fresh',
        ], $events);
    }

    public function test_reset_single_db_handles_database_with_no_stored_procedures(): void
    {
        $routinesBySchema = [
            'pms_clean_branch' => [],
        ];
        $events = [];

        $this->registerFakeConnection(
            conn: 'mysql_clean_branch',
            activeDatabase: 'pms_clean_branch',
            routinesBySchema: $routinesBySchema,
            events: $events,
            hasMigrationsTable: true,
            tables: ['migrations'],
        );

        Artisan::shouldReceive('call')
            ->once()
            ->withArgs(function (string $command, array $params) use (&$events): bool {
                $events[] = "artisan:{$command}";

                return $command === 'migrate:fresh' && ($params['--database'] ?? null) === 'mysql_clean_branch';
            })
            ->andReturn(0);

        $this->invokeResetSingleDb('mysql_clean_branch', 'pms_clean_branch', 'Chi nhánh Clean (pms_clean_branch)', false, 'branch');

        $this->assertSame(['artisan:migrate:fresh'], $events);
    }

    private function invokeResetSingleDb(string $conn, string $dbName, string $name, bool $shouldSeed, string $type): void
    {
        $command = new ResetMultiDbCommand();
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        $method = new ReflectionMethod($command, 'resetSingleDb');
        $method->invoke($command, $conn, $dbName, $name, $shouldSeed, $type);
    }

    /**
     * @param  array<string, list<string>>  $routinesBySchema
     * @param  list<string>  $events
     * @param  list<string>  $tables
     */
    private function registerFakeConnection(
        string $conn,
        string $activeDatabase,
        array &$routinesBySchema,
        array &$events,
        bool $hasMigrationsTable,
        array $tables,
        string $driver = 'mysql',
    ): Connection {
        $driverKey = 'fake_reset_' . $conn;

        $connection = new class(
            $activeDatabase,
            $routinesBySchema,
            $events,
            $hasMigrationsTable,
            $tables,
            $driver,
        ) extends Connection {
            /** @var array<string, list<string>> */
            private array $routinesBySchema;

            /** @var list<string> */
            private array $recordedEvents;

            /**
             * @param  array<string, list<string>>  $routinesBySchema
             * @param  list<string>  $events
             * @param  list<string>  $tables
             */
            public function __construct(
                private string $activeDatabase,
                array &$routinesBySchema,
                array &$events,
                private bool $hasMigrationsTable,
                private array $tables,
                private string $fakeDriver,
            ) {
                parent::__construct(fn () => null, $activeDatabase, '', ['driver' => $fakeDriver, 'database' => $activeDatabase]);
                $this->routinesBySchema = &$routinesBySchema;
                $this->recordedEvents = &$events;
            }

            public function getDriverName(): string
            {
                return $this->fakeDriver;
            }

            public function selectOne($query, $bindings = [], $useReadPdo = true)
            {
                if (stripos($query, 'SELECT DATABASE()') !== false) {
                    return (object) ['active_database' => $this->activeDatabase];
                }

                return null;
            }

            public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
            {
                if (stripos($query, 'information_schema.ROUTINES') !== false) {
                    if ($useReadPdo !== false) {
                        throw new RuntimeException('Expected write PDO when listing routines.');
                    }

                    $schema = (string) ($bindings[0] ?? '');
                    $type = strtoupper((string) ($bindings[1] ?? ''));
                    if ($type !== 'PROCEDURE') {
                        return [];
                    }

                    return array_map(
                        fn (string $name) => (object) ['routine_name' => $name],
                        $this->routinesBySchema[$schema] ?? []
                    );
                }

                return [];
            }

            public function unprepared($query): bool
            {
                $this->recordedEvents[] = 'drop:' . trim($query);

                if (preg_match('/^DROP\s+PROCEDURE\s+IF\s+EXISTS\s+`((?:[^`]|``)+)`\.`((?:[^`]|``)+)`$/i', trim($query), $matches)) {
                    $schema = str_replace('``', '`', $matches[1]);
                    $proc = str_replace('``', '`', $matches[2]);
                    $this->routinesBySchema[$schema] = array_values(array_filter(
                        $this->routinesBySchema[$schema] ?? [],
                        fn (string $item): bool => $item !== $proc
                    ));
                }

                return true;
            }

            public function getSchemaBuilder()
            {
                return new class($this->hasMigrationsTable, $this->tables) {
                    /** @param list<string> $tables */
                    public function __construct(
                        private bool $hasMigrationsTable,
                        private array $tables,
                    ) {
                    }

                    public function hasTable(string $table): bool
                    {
                        return $table === 'migrations' ? $this->hasMigrationsTable : in_array($table, $this->tables, true);
                    }

                    public function getTableListing($schema = null): array
                    {
                        return $this->tables;
                    }
                };
            }

            /** @return list<string> */
            public function routinesFor(string $schema): array
            {
                return $this->routinesBySchema[$schema] ?? [];
            }
        };

        DB::extend($driverKey, fn () => $connection);
        Config::set("database.connections.{$conn}", [
            'driver' => $driverKey,
            'database' => $activeDatabase,
        ]);
        DB::purge($conn);
        $this->registeredConnections[] = $conn;

        return $connection;
    }
}
