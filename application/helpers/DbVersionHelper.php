<?php

/*
 * LimeSurvey
 * Copyright (C) 2007-2026 The LimeSurvey Project Team
 * All rights reserved.
 * License: GNU/GPL License v2 or later, see LICENSE.php
 * LimeSurvey is free software. This version may have been modified pursuant
 * to the GNU General Public License, and as distributed it includes or
 * is derivative of works licensed under the GNU General Public License or
 * other free or open source software licenses.
 * See COPYRIGHT.php for copyright notices and details.
 *
 */

namespace LimeSurvey\Helpers;

/**
 * Helper to verify that the connected database server meets the documented
 * minimum version requirements for LimeSurvey.
 *
 * @link https://www.limesurvey.org/manual/Installation_-_LimeSurvey_CE
 */
class DbVersionHelper
{
    /** @var string Minimum supported MariaDB version */
    public const MINIMUM_MARIADB_VERSION = '10.3.38';

    /** @var string Minimum supported MySQL version */
    public const MINIMUM_MYSQL_VERSION = '8.0.0';

    /** @var string Minimum supported PostgreSQL version */
    public const MINIMUM_PGSQL_VERSION = '14';

    /** @var string Minimum supported Microsoft SQL Server version (comparison value) */
    public const MINIMUM_MSSQL_VERSION = '15.0';
    /** @var string Minimum supported Microsoft SQL Server version (shown to the user) */
    public const MINIMUM_MSSQL_LABEL = '2019';

    /** @var int SERVERPROPERTY('EngineEdition') value of Azure SQL Database */
    public const MSSQL_ENGINE_EDITION_AZURE_SQL_DATABASE = 5;
    /** @var int SERVERPROPERTY('EngineEdition') value of Azure SQL Managed Instance */
    public const MSSQL_ENGINE_EDITION_AZURE_SQL_MANAGED_INSTANCE = 8;

    /** @var string[] PDO driver names used for Microsoft SQL Server */
    private const MSSQL_DRIVERS = ['sqlsrv', 'dblib', 'mssql'];

    /**
     * Returns the minimum requirement details for the server behind the given
     * database connection.
     *
     * For Microsoft SQL Server the engine edition is read as well, because
     * Azure SQL Database and Azure SQL Managed Instance always report engine
     * version 12.x although they run a current database engine.
     *
     * @param \CDbConnection $db the database connection to inspect
     * @return array{type:string, minimum:string, minimumLabel:string, current:string, supported:bool}
     * @throws \CDbException if the server version can't be read
     */
    public static function getConnectionRequirement(\CDbConnection $db)
    {
        $driverName = $db->getDriverName();
        $serverVersion = $db->getServerVersion();
        $engineEdition = null;
        if (in_array(strtolower((string)$driverName), self::MSSQL_DRIVERS)) {
            $engineEdition = self::getMssqlEngineEdition($db);
        }
        return self::getRequirement($driverName, $serverVersion, $engineEdition);
    }

    /**
     * Inspects the given driver name and server version string and returns
     * the minimum requirement details for that database type.
     *
     * @param string $driverName the PDO driver name (e.g. 'mysql', 'pgsql', 'sqlsrv')
     * @param string $serverVersion the raw server version string
     * @param int|null $engineEdition Microsoft SQL Server only: SERVERPROPERTY('EngineEdition'), null if unknown
     * @return array{type:string, minimum:string, minimumLabel:string, current:string, supported:bool}
     */
    public static function getRequirement($driverName, $serverVersion, $engineEdition = null)
    {
        $driverName = strtolower((string)$driverName);
        $isMariaDb = stripos((string)$serverVersion, 'mariadb') !== false;
        // MariaDB 10+ prepends a "5.5.5-" replication compatibility prefix to its
        // reported version. Strip it so the real version can be extracted.
        $cleanVersion = preg_replace('/^5\.5\.5-/', '', (string)$serverVersion);
        // Accept both multi-segment ("10.3.38") and single-segment ("14") versions.
        $currentVersion = preg_match('/\d+(\.\d+)*/', $cleanVersion, $matches) ? $matches[0] : '';

        if (in_array($driverName, ['mysql', 'mysqli'])) {
            if ($isMariaDb) {
                return self::buildRequirement('MariaDB', self::MINIMUM_MARIADB_VERSION, $currentVersion);
            }
            return self::buildRequirement('MySQL', self::MINIMUM_MYSQL_VERSION, $currentVersion);
        }
        if ($driverName === 'pgsql') {
            return self::buildRequirement('PostgreSQL', self::MINIMUM_PGSQL_VERSION, $currentVersion);
        }
        if (in_array($driverName, self::MSSQL_DRIVERS)) {
            if (self::isAzureSqlEngineEdition($engineEdition)) {
                // Azure SQL is versionless and always runs a current engine, but
                // it reports engine version 12.x: don't compare the version.
                return [
                    'type' => 'Azure SQL',
                    'minimum' => '',
                    'minimumLabel' => '',
                    'current' => $currentVersion,
                    'supported' => true,
                ];
            }
            return self::buildRequirement('Microsoft SQL Server', self::MINIMUM_MSSQL_VERSION, $currentVersion, self::MINIMUM_MSSQL_LABEL);
        }

        // Unknown driver: do not block, treat as supported.
        return [
            'type' => $driverName,
            'minimum' => '',
            'minimumLabel' => '',
            'current' => $currentVersion,
            'supported' => true,
        ];
    }

    /**
     * Whether the given SERVERPROPERTY('EngineEdition') value is Azure SQL
     * Database or Azure SQL Managed Instance.
     *
     * @param int|null $engineEdition
     * @return bool
     */
    private static function isAzureSqlEngineEdition($engineEdition)
    {
        return in_array(
            $engineEdition,
            [
                self::MSSQL_ENGINE_EDITION_AZURE_SQL_DATABASE,
                self::MSSQL_ENGINE_EDITION_AZURE_SQL_MANAGED_INSTANCE,
            ],
            true
        );
    }

    /**
     * Reads SERVERPROPERTY('EngineEdition') from a Microsoft SQL Server connection.
     *
     * @param \CDbConnection $db
     * @return int|null the engine edition, null if it can't be read
     */
    private static function getMssqlEngineEdition(\CDbConnection $db)
    {
        try {
            $engineEdition = $db->createCommand("SELECT CAST(SERVERPROPERTY('EngineEdition') AS int)")->queryScalar();
        } catch (\Exception $e) {
            return null;
        }
        return is_numeric($engineEdition) ? (int)$engineEdition : null;
    }

    /**
     * Convenience wrapper returning only whether the version is supported.
     *
     * @param string $driverName
     * @param string $serverVersion
     * @param int|null $engineEdition Microsoft SQL Server only: SERVERPROPERTY('EngineEdition'), null if unknown
     * @return bool
     */
    public static function isSupported($driverName, $serverVersion, $engineEdition = null)
    {
        $requirement = self::getRequirement($driverName, $serverVersion, $engineEdition);
        return $requirement['supported'];
    }

    /**
     * @param string $type human readable database type
     * @param string $minimum the version used for comparison
     * @param string $currentVersion the detected server version
     * @param string|null $minimumLabel the version shown to the user, defaults to $minimum
     * @return array{type:string, minimum:string, minimumLabel:string, current:string, supported:bool}
     */
    private static function buildRequirement($type, $minimum, $currentVersion, $minimumLabel = null)
    {
        return [
            'type' => $type,
            'minimum' => $minimum,
            'minimumLabel' => $minimumLabel ?? $minimum,
            'current' => $currentVersion,
            // If the version can't be detected, don't block the connection.
            'supported' => $currentVersion === '' || version_compare($currentVersion, $minimum, '>='),
        ];
    }
}
