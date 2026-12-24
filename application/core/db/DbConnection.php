<?php

/**
* @property boolean $active Whether the DB connection is established.
*/
class DbConnection extends \CDbConnection
{
    public function __construct($dsn = '', $username = '', $password = '')
    {
        parent::__construct($dsn, $username, $password);
        $this->driverMap = array_merge($this->driverMap, array(
            'mysql' => 'MysqlSchema',
            'mysqli' => 'MysqlSchema',
            'mssql' => 'MssqlSchema',
            'dblib' => 'MssqlSchema',
            'sqlsrv' => 'MssqlSchema',
            'pgsql' => 'PgsqlSchema'
        ));
    }

    /**
     * Creates the PDO instance, using LimeSurveyMssqlPdoAdapter instead of Yii's stock
     * CMssqlPdoAdapter for the 'mssql'/'dblib' drivers so that PDO::inTransaction()
     * correctly reflects transactions opened via BEGIN TRANSACTION (see bug #19016:
     * without this, CDbTransaction::commit()/rollback() silently skip the real
     * COMMIT/ROLLBACK TRANSACTION because the stock adapter never updates PDO's
     * transaction state, leaving the transaction open and later rolled back by the
     * server when the connection closes).
     *
     * @return PDO
     * @throws CDbException
     */
    protected function createPdoInstance()
    {
        $driver = $this->getDriverName();
        if ($driver !== 'mssql' && $driver !== 'dblib') {
            return parent::createPdoInstance();
        }

        $pdoClass = 'LimeSurveyMssqlPdoAdapter';
        if (!class_exists($pdoClass)) {
            throw new CDbException(
                Yii::t(
                    'yii',
                    'CDbConnection is unable to find PDO class "{className}". Make sure PDO is installed correctly.',
                    array('{className}' => $pdoClass)
                )
            );
        }

        @$instance = new $pdoClass($this->connectionString, $this->username, $this->password, $this->getAttributes());
        if (!$instance) {
            throw new CDbException(Yii::t('yii', 'CDbConnection failed to open the DB connection.'));
        }

        return $instance;
    }

    /**
     * Prepares a new database connection: character set, time zone and the settings LimeSurvey relies on.
     * @param PDO $pdo The new connection
     * @return void
     */
    protected function initConnection($pdo)
    {
        parent::initConnection($pdo);
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if (in_array($driver, array('mysql', 'mysqli'))) {
            $pdo->exec("SET collation_connection='utf8mb4_unicode_ci'");
            $pdo->exec("SET SESSION time_zone = '+00:00'");
            // PDO always takes a backslash in a literal for an escape character, so the server has to do the same
            $pdo->exec("SET SESSION sql_mode = REPLACE(@@SESSION.sql_mode, 'NO_BACKSLASH_ESCAPES', '')");
            if (Yii::app()->getConfig('debug') > 1) {
                $pdo->exec("SET SESSION SQL_MODE='STRICT_ALL_TABLES,IGNORE_SPACE,ONLY_FULL_GROUP_BY'");
            }
        } elseif ($driver === 'pgsql') {
            $pdo->exec("SET timezone = 'UTC'");
        } elseif (in_array($driver, array('mssql', 'dblib', 'sqlsrv'))) {
            $pdo->exec("SET DATEFIRST 7");
        }
    }

    /**
     * Quotes a string value for use in a query. The literal is also safe in a statement with bound values.
     * @param mixed $str Value to be quoted, integers and floats are returned as they are
     * @return mixed The properly quoted string, or the number
     * @see DbConnection::protectBackslashes()
     */
    public function quoteValue($str)
    {
        return $this->protectBackslashes(parent::quoteValue($str), $str);
    }

    /**
     * Quotes a value for use in a query using a given type. The literal is also safe in a statement with bound values.
     * @param mixed $value Value to be quoted
     * @param integer $type One of the PDO::PARAM_* constants
     * @return string The properly quoted string
     * @see DbConnection::protectBackslashes()
     */
    public function quoteValueWithType($value, $type)
    {
        $quoted = parent::quoteValueWithType($value, $type);
        // PostgreSQL gets escaped bytes for binary data, the other drivers write a normal literal
        if ($type === PDO::PARAM_LOB && $this->getDriverName() === 'pgsql') {
            return $quoted;
        }
        return $this->protectBackslashes($quoted, $value);
    }

    /**
     * Quotes a string value for use in a query.
     * @param string $str string to be quoted
     * @param integer $quoteParam Parameter for PDO::quote function.
     * @return string the properly quoted string
     * @see http://www.php.net/manual/en/function.PDO-quote.php
     */
    public function quoteValueExtended($str, $quoteParam)
    {
        if (is_int($str) || is_float($str)) {
                    return $str;
        }

        return $this->quoteValueWithType($str, $quoteParam);
    }

    /**
     * Rewrites a quoted literal with a backslash before a quote, so PHP and the database agree on where it ends.
     *
     * Up to PHP 8.3, PDO looks for the placeholders of bound values with the same rules for all databases, and takes
     * a backslash in a literal for an escape character. PostgreSQL and SQL Server don't: For them the quote after it
     * counts. PDO would then replace a placeholder name inside of the literal, and the text could leave the literal.
     * MySQL does use the backslash as escape character, initConnection() makes sure of that.
     *
     * @param mixed $quoted The literal as quoted by the driver, or a number
     * @param mixed $value The value that was quoted
     * @return mixed The literal, unchanged unless it has a backslash before a quote
     */
    private function protectBackslashes($quoted, $value)
    {
        if (!is_string($quoted) || strpos($quoted, "\\'") === false) {
            return $quoted;
        }
        switch ($this->getDriverName()) {
            case 'pgsql':
                // In an escape string the backslash is an escape character for PostgreSQL, too
                return "E'" . str_replace(['\\', "'"], ['\\\\', "''"], (string) $value) . "'";
            case 'mssql':
            case 'dblib':
            case 'sqlsrv':
                // There is no escape character: Write a marker instead of the backslash, SQL Server puts it back.
                // The rest of the text stays a normal literal, so its type and character set don't change.
                $marker = '|' . md5((string) $value) . '|';
                return 'REPLACE(' . str_replace("\\'", $marker . "'", $quoted) . ", '" . $marker . "', "
                    . ($quoted[0] === 'N' ? 'N' : '') . 'CHAR(92))';
            default:
                return $quoted;
        }
    }
}
