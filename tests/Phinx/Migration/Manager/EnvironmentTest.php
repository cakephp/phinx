<?php
declare(strict_types=1);

namespace Test\Phinx\Migration\Manager;

use PDO;
use Phinx\Config\Config;
use Phinx\Db\Adapter\AdapterFactory;
use Phinx\Db\Adapter\AdapterInterface;
use Phinx\Db\Adapter\TablePrefixAdapter;
use Phinx\Migration\AbstractMigration;
use Phinx\Migration\Manager\Environment;
use Phinx\Migration\MigrationInterface;
use Phinx\Migration\NonTransactionalMigrationInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

class EnvironmentTest extends TestCase
{
    /**
     * @var \Phinx\Migration\Manager\Environment
     */
    protected $environment;

    protected function setUp(): void
    {
        $this->environment = new Environment('test', []);
    }

    public function testConstructorWorksAsExpected()
    {
        $env = new Environment('testenv', ['foo' => 'bar']);
        $this->assertEquals('testenv', $env->getName());
        $this->assertArrayHasKey('foo', $env->getOptions());
    }

    public function testSettingTheName()
    {
        $this->environment->setName('prod123');
        $this->assertEquals('prod123', $this->environment->getName());
    }

    public function testSettingOptions()
    {
        $this->environment->setOptions(['foo' => 'bar']);
        $this->assertArrayHasKey('foo', $this->environment->getOptions());
    }

    public function testInvalidAdapter()
    {
        $this->environment->setOptions(['adapter' => 'fakeadapter']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Adapter "fakeadapter" has not been registered');

        $this->environment->getAdapter();
    }

    public function testNoAdapter()
    {
        $this->expectException(RuntimeException::class);

        $this->environment->getAdapter();
    }

    private function getPdoMock()
    {
        $pdoMock = $this->getMockBuilder(PDO::class)->disableOriginalConstructor()->getMock();
        $attributes = [];
        $pdoMock->method('setAttribute')->will($this->returnCallback(function ($attribute, $value) use (&$attributes) {
            $attributes[$attribute] = $value;

            return true;
        }));
        $pdoMock->method('getAttribute')->will($this->returnCallback(function ($attribute) use (&$attributes) {
            return $attributes[$attribute] ?? 'pdomock';
        }));

        return $pdoMock;
    }

    public function testGetAdapterWithExistingPdoInstance()
    {
        $adapter = $this->getMockForAbstractClass('\Phinx\Db\Adapter\PdoAdapter', [['foo' => 'bar']]);
        AdapterFactory::instance()->registerAdapter('pdomock', $adapter);
        $this->environment->setOptions(['connection' => $this->getPdoMock()]);
        $options = $this->environment->getAdapter()->getOptions();
        $this->assertEquals('pdomock', $options['adapter']);
    }

    public function testSetPdoAttributeToErrmodeException()
    {
        $adapter = $this->getMockForAbstractClass('\Phinx\Db\Adapter\PdoAdapter', [['foo' => 'bar']]);
        AdapterFactory::instance()->registerAdapter('pdomock', $adapter);
        $this->environment->setOptions(['connection' => $this->getPdoMock()]);
        $options = $this->environment->getAdapter()->getOptions();
        $this->assertEquals(PDO::ERRMODE_EXCEPTION, $options['connection']->getAttribute(PDO::ATTR_ERRMODE));
    }

    public function testGetAdapterWithBadExistingPdoInstance()
    {
        $this->environment->setOptions(['connection' => new stdClass()]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The specified connection is not a PDO instance');

        $this->environment->getAdapter();
    }

    public function testTablePrefixAdapter()
    {
        $this->environment->setOptions(['table_prefix' => 'tbl_', 'adapter' => 'mysql']);
        $this->assertInstanceOf(TablePrefixAdapter::class, $this->environment->getAdapter());

        $tablePrefixAdapter = $this->environment->getAdapter();
        $this->assertInstanceOf('Phinx\Db\Adapter\MysqlAdapter', $tablePrefixAdapter->getAdapter()->getAdapter());
    }

    public function testSchemaName()
    {
        $this->assertEquals('phinxlog', $this->environment->getSchemaTableName());

        $this->environment->setSchemaTableName('changelog');
        $this->assertEquals('changelog', $this->environment->getSchemaTableName());
    }

    public function testCurrentVersion()
    {
        $stub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $stub->expects($this->any())
             ->method('getVersions')
             ->will($this->returnValue([20110301080000]));

        $this->environment->setAdapter($stub);

        $this->assertEquals(20110301080000, $this->environment->getCurrentVersion());
    }

    public function testExecutingAMigrationUp()
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $adapterStub->expects($this->once())
                    ->method('migrated')
                    ->willReturn($adapterStub);

        $this->environment->setAdapter($adapterStub);

        // up
        $upMigration = $this->getMockForAbstractClass(
            '\Phinx\Migration\AbstractMigration',
            ['mockenv', '20110301080000'],
            '',
            true,
            true,
            true,
            ['up'],
        );
        $upMigration->expects($this->once())
                    ->method('up');

        $this->environment->executeMigration($upMigration, MigrationInterface::UP);
    }

    public function testExecutingAMigrationDown()
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $adapterStub->expects($this->once())
                    ->method('migrated')
                    ->willReturn($adapterStub);

        $this->environment->setAdapter($adapterStub);

        // down
        $downMigration = $this->getMockForAbstractClass(
            '\Phinx\Migration\AbstractMigration',
            ['mockenv', '20110301080000'],
            '',
            true,
            true,
            true,
            ['down'],
        );
        $downMigration->expects($this->once())
                      ->method('down');

        $this->environment->executeMigration($downMigration, MigrationInterface::DOWN);
    }

    public static function adapterTransactionSupportProvider(): array
    {
        return [
            'supported' => [true],
            'unsupported' => [false],
        ];
    }

    #[DataProvider('adapterTransactionSupportProvider')]
    public function testDefaultMigrationTransactionBehavior(bool $supportsTransactions): void
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $adapterStub->expects($this->exactly((int)$supportsTransactions))
                    ->method('beginTransaction');

        $adapterStub->expects($this->exactly((int)$supportsTransactions))
                    ->method('commitTransaction');

        $adapterStub->expects($this->once())
                    ->method('hasTransactions')
                    ->willReturn($supportsTransactions);

        $this->environment->setAdapter($adapterStub);

        // migrate
        $migration = $this->getMockForAbstractClass(
            '\Phinx\Migration\AbstractMigration',
            ['mockenv', '20110301080000'],
            '',
            true,
            true,
            true,
            ['up'],
        );
        $migration->expects($this->once())
                  ->method('up');

        $this->environment->executeMigration($migration, MigrationInterface::UP);
    }

    public static function nonTransactionalMigrationProvider(): array
    {
        return [
            'up' => [MigrationInterface::UP, false, false],
            'down' => [MigrationInterface::DOWN, false, false],
            'change up' => [MigrationInterface::UP, true, false],
            'change down' => [MigrationInterface::DOWN, true, false],
            'fake up' => [MigrationInterface::UP, false, true],
            'fake down' => [MigrationInterface::DOWN, false, true],
        ];
    }

    #[DataProvider('nonTransactionalMigrationProvider')]
    public function testExecutingANonTransactionalMigration(string $direction, bool $change, bool $fake): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('hasTransactions')->willReturn(true);
        $adapter->expects($this->never())->method('beginTransaction');
        $adapter->expects($this->never())->method('commitTransaction');

        $migration = $change
            ? new class ('mockenv', 20110301080000) extends AbstractMigration implements NonTransactionalMigrationInterface {
                public int $executions = 0;

                public bool $checked = false;

                public function postFlightCheck(): void
                {
                    $this->checked = true;
                }

                public function change(): void
                {
                    $this->executions++;
                }
            }
            : new class ('mockenv', 20110301080000) extends AbstractMigration implements NonTransactionalMigrationInterface {
                public int $executions = 0;

                public bool $checked = false;

                public function postFlightCheck(): void
                {
                    $this->checked = true;
                }

                public function up(): void
                {
                    $this->executions++;
                }

                public function down(): void
                {
                    $this->executions++;
                }
            };

        $adapter->expects($this->once())->method('migrated')
            ->with($migration, $direction, $this->isType('string'), $this->isType('string'))
            ->willReturnCallback(function () use ($adapter, $migration, $fake) {
                $this->assertSame($fake ? 0 : 1, $migration->executions);
                $this->assertTrue($migration->checked);

                return $adapter;
            });

        $this->environment->setAdapter($adapter);
        $this->environment->executeMigration($migration, $direction, $fake);
    }

    public function testNonTransactionalMigrationFailureIsNotRecorded(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('hasTransactions')->willReturn(true);
        $adapter->expects($this->never())->method('beginTransaction');
        $adapter->expects($this->never())->method('commitTransaction');
        $adapter->expects($this->never())->method('migrated');

        $migration = new class ('mockenv', 20110301080000) extends AbstractMigration implements NonTransactionalMigrationInterface {
            public function up(): void
            {
                throw new RuntimeException('Migration failed');
            }
        };

        $this->environment->setAdapter($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Migration failed');
        $this->environment->executeMigration($migration);
    }

    public function testDefaultMigrationPostFlightCheckRunsAfterBookkeeping(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('hasTransactions')->willReturn(true);
        $recorded = false;
        $adapter->expects($this->once())->method('migrated')
            ->willReturnCallback(function () use ($adapter, &$recorded) {
                $recorded = true;

                return $adapter;
            });

        $migration = $this->getMockForAbstractClass(
            AbstractMigration::class,
            ['mockenv', 20110301080000],
            '',
            true,
            true,
            true,
            ['up', 'postFlightCheck'],
        );
        $migration->expects($this->once())->method('postFlightCheck')
            ->willReturnCallback(function () use (&$recorded) {
                $this->assertTrue($recorded);
            });

        $this->environment->setAdapter($adapter);
        $this->environment->executeMigration($migration);
    }

    public function testNonTransactionalMigrationPostFlightFailureIsNotRecorded(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('hasTransactions')->willReturn(true);
        $adapter->expects($this->never())->method('migrated');

        $migration = new class ('mockenv', 20110301080000) extends AbstractMigration implements NonTransactionalMigrationInterface {
            public function up(): void
            {
            }

            public function postFlightCheck(): void
            {
                throw new RuntimeException('Pending actions');
            }
        };

        $this->environment->setAdapter($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Pending actions');
        $this->environment->executeMigration($migration);
    }

    public function testNonTransactionalMigrationWithSQLite(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite unavailable.');
        }

        $connection = new PDO('sqlite::memory:');
        $this->environment->setOptions([
            'connection' => $connection,
            'name' => ':memory:',
            'version_order' => Config::VERSION_ORDER_CREATION_TIME,
        ]);

        $migration = new class ('mockenv', 20110301080000) extends AbstractMigration implements NonTransactionalMigrationInterface {
            public PDO $connection;

            public bool $inTransaction;

            public function getName(): string
            {
                return 'NonTransactionalSQLiteMigration';
            }

            public function up(): void
            {
                $this->inTransaction = $this->connection->inTransaction();
                $this->execute('CREATE TABLE example (id INTEGER)');
            }

            public function down(): void
            {
                $this->inTransaction = $this->connection->inTransaction();
                $this->execute('DROP TABLE example');
            }
        };
        $migration->connection = $connection;

        $this->environment->executeMigration($migration);
        $this->assertFalse($migration->inTransaction);
        $this->assertTrue($this->environment->getAdapter()->hasTable('example'));
        $this->assertSame([$migration->getVersion()], $this->environment->getAdapter()->getVersions());

        $this->environment->executeMigration($migration, MigrationInterface::DOWN);
        $this->assertFalse($migration->inTransaction);
        $this->assertFalse($this->environment->getAdapter()->hasTable('example'));
        $this->assertSame([], $this->environment->getAdapter()->getVersions());
    }

    public function testExecutingAChangeMigrationUp()
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $adapterStub->expects($this->once())
                    ->method('migrated')
                    ->willReturn($adapterStub);

        $this->environment->setAdapter($adapterStub);

        // migration
        $migration = $this->getMockForAbstractClass(
            '\Phinx\Migration\AbstractMigration',
            ['mockenv', '20130301080000'],
            '',
            true,
            true,
            true,
            ['change'],
        );
        $migration->expects($this->once())
                  ->method('change');

        $this->environment->executeMigration($migration, MigrationInterface::UP);
    }

    public function testExecutingAChangeMigrationDown()
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $adapterStub->expects($this->once())
                    ->method('migrated')
                    ->willReturn($adapterStub);

        $this->environment->setAdapter($adapterStub);

        // migration
        $migration = $this->getMockForAbstractClass(
            '\Phinx\Migration\AbstractMigration',
            ['mockenv', '20130301080000'],
            '',
            true,
            true,
            true,
            ['change'],
        );
        $migration->expects($this->once())
                  ->method('change');

        $this->environment->executeMigration($migration, MigrationInterface::DOWN);
    }

    public function testExecutingAFakeMigration()
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $adapterStub->expects($this->once())
                    ->method('migrated')
                    ->willReturn($adapterStub);

        $this->environment->setAdapter($adapterStub);

        // migration
        $migration = $this->getMockForAbstractClass(
            '\Phinx\Migration\AbstractMigration',
            ['mockenv', '20130301080000'],
            '',
            true,
            true,
            true,
            ['change'],
        );
        $migration->expects($this->never())
                  ->method('change');

        $this->environment->executeMigration($migration, MigrationInterface::UP, true);
    }

    public function testGettingInputObject()
    {
        $mock = $this->getMockBuilder('\Symfony\Component\Console\Input\InputInterface')
            ->getMock();
        $this->environment->setInput($mock);
        $inputObject = $this->environment->getInput();
        $this->assertInstanceOf('\Symfony\Component\Console\Input\InputInterface', $inputObject);
    }

    public function testExecuteMigrationCallsInit()
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();
        $adapterStub->expects($this->once())
                    ->method('migrated')
                    ->willReturn($adapterStub);

        $this->environment->setAdapter($adapterStub);

        // up
        $upMigration = $this->getMockForAbstractClass(
            '\Phinx\Migration\AbstractMigration',
            ['mockenv', '20130301080000'],
            '',
            true,
            true,
            true,
            ['up', 'init'],
        );
        $upMigration->expects($this->once())
                    ->method('up');
        $upMigration->expects($this->once())
                    ->method('init');

        $this->environment->executeMigration($upMigration, MigrationInterface::UP);
    }

    public function testExecuteSeedInit()
    {
        // stub adapter
        $adapterStub = $this->getMockBuilder('\Phinx\Db\Adapter\PdoAdapter')
            ->setConstructorArgs([[]])
            ->getMock();

        $this->environment->setAdapter($adapterStub);

        // up
        $seed = $this->getMockForAbstractClass(
            '\Phinx\Seed\AbstractSeed',
            [],
            '',
            true,
            true,
            true,
            ['run', 'init'],
        );

        $seed->expects($this->once())
                    ->method('run');
        $seed->expects($this->once())
                    ->method('init');

        $this->environment->executeSeed($seed);
    }
}
