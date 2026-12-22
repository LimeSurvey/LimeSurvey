<?php

namespace ls\tests\unit\helpers;

use LimeSurvey\Helpers\DbVersionHelper;
use ls\tests\TestBaseClass;

/**
 * Tests for the database server minimum version check.
 */
class DbVersionHelperTest extends TestBaseClass
{
    /**
     * Supported and unsupported versions are detected for each database type.
     *
     * @dataProvider versionProvider
     * @param string $driverName
     * @param string $serverVersion
     * @param bool $expected
     * @return void
     */
    public function testVersionIsCompared($driverName, $serverVersion, $expected)
    {
        $this->assertSame($expected, DbVersionHelper::isSupported($driverName, $serverVersion));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public function versionProvider()
    {
        return [
            'MySQL 8' => ['mysql', '8.0.36', true],
            'MySQL 5.7' => ['mysql', '5.7.44', false],
            'MariaDB with replication prefix' => ['mysql', '5.5.5-10.6.16-MariaDB', true],
            'Old MariaDB' => ['mysql', '5.5.5-10.2.44-MariaDB', false],
            'PostgreSQL 16' => ['pgsql', '16.2', true],
            'PostgreSQL 13' => ['pgsql', '13.14', false],
            'SQL Server 2019' => ['sqlsrv', '15.00.2000', true],
            'SQL Server 2017' => ['sqlsrv', '14.00.3456', false],
            'Unknown version is not blocked' => ['sqlsrv', '', true],
        ];
    }

    /**
     * Azure SQL Database and Azure SQL Managed Instance report engine version 12.x
     * but are accepted, while an on-premises SQL Server 2014 is still refused.
     *
     * @return void
     */
    public function testAzureSqlIsSupported()
    {
        $azureVersion = '12.00.0256';
        $this->assertTrue(DbVersionHelper::isSupported('sqlsrv', $azureVersion, DbVersionHelper::MSSQL_ENGINE_EDITION_AZURE_SQL_DATABASE));
        $this->assertTrue(DbVersionHelper::isSupported('dblib', $azureVersion, DbVersionHelper::MSSQL_ENGINE_EDITION_AZURE_SQL_MANAGED_INSTANCE));
        // Enterprise edition (3) and an unknown edition still compare the version
        $this->assertFalse(DbVersionHelper::isSupported('sqlsrv', $azureVersion, 3));
        $this->assertFalse(DbVersionHelper::isSupported('sqlsrv', $azureVersion));
        // The engine edition only matters for Microsoft SQL Server
        $this->assertFalse(DbVersionHelper::isSupported('pgsql', '12.18', DbVersionHelper::MSSQL_ENGINE_EDITION_AZURE_SQL_DATABASE));
    }

    /**
     * The engine edition is read from a Microsoft SQL Server connection.
     *
     * @return void
     */
    public function testConnectionRequirementReadsAzureEngineEdition()
    {
        $command = $this->createMock(\CDbCommand::class);
        $command->method('queryScalar')->willReturn('5');
        $db = $this->createMock(\CDbConnection::class);
        $db->method('getDriverName')->willReturn('sqlsrv');
        $db->method('getServerVersion')->willReturn('12.00.0256');
        $db->expects($this->once())
            ->method('createCommand')
            ->with($this->stringContains("SERVERPROPERTY('EngineEdition')"))
            ->willReturn($command);

        $this->assertTrue(DbVersionHelper::getConnectionRequirement($db)['supported']);
    }

    /**
     * If the engine edition can't be read, the version is compared as before.
     *
     * @return void
     */
    public function testConnectionRequirementFallsBackWhenEngineEditionFails()
    {
        $db = $this->createMock(\CDbConnection::class);
        $db->method('getDriverName')->willReturn('sqlsrv');
        $db->method('getServerVersion')->willReturn('12.00.0256');
        $db->method('createCommand')->willThrowException(new \CDbException('Query failed'));

        $requirement = DbVersionHelper::getConnectionRequirement($db);
        $this->assertFalse($requirement['supported']);
        $this->assertSame('Microsoft SQL Server', $requirement['type']);
    }

    /**
     * No extra query is run for database types other than Microsoft SQL Server.
     *
     * @return void
     */
    public function testConnectionRequirementSkipsEngineEditionForOtherDrivers()
    {
        $db = $this->createMock(\CDbConnection::class);
        $db->method('getDriverName')->willReturn('mysql');
        $db->method('getServerVersion')->willReturn('8.0.36');
        $db->expects($this->never())->method('createCommand');

        $this->assertTrue(DbVersionHelper::getConnectionRequirement($db)['supported']);
    }
}
