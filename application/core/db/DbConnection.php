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
     * @see DbConnection::quoteSafely()
     */
    public function quoteValue($str)
    {
        return $this->quoteSafely($str, function ($value) {
            return parent::quoteValue($value);
        });
    }

    /**
     * Quotes a value for use in a query using a given type. The literal is also safe in a statement with bound values.
     * @param mixed $value Value to be quoted
     * @param integer $type One of the PDO::PARAM_* constants
     * @return string The properly quoted string
     * @see DbConnection::quoteSafely()
     */
    public function quoteValueWithType($value, $type)
    {
        // PostgreSQL gets escaped bytes for binary data, the other drivers write a normal literal
        if ($type === PDO::PARAM_LOB && $this->getDriverName() === 'pgsql') {
            return parent::quoteValueWithType($value, $type);
        }
        return $this->quoteSafely($value, function ($value) use ($type) {
            return parent::quoteValueWithType($value, $type);
        });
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
     * Quotes a value, so the literal has no NUL byte and no backslash that PDO and the database read differently.
     *
     * PDO doesn't recognize a literal with a NUL byte. It would replace a placeholder name inside of it, and the text
     * could leave the literal. MySQL is not affected, its driver escapes them.
     *
     * @param mixed $value The value to be quoted
     * @param callable $quote Quotes a value with the driver
     * @return mixed The literal, or a number
     * @see DbConnection::protectBackslashes()
     */
    private function quoteSafely($value, callable $quote)
    {
        $marker = null;
        if ((is_string($value) || $value instanceof Stringable) && strpos((string) $value, "\0") !== false) {
            $value = (string) $value;
            switch ($this->getDriverName()) {
                case 'pgsql':
                    // PostgreSQL has no texts with NUL bytes
                    $value = str_replace("\0", '', $value);
                    break;
                case 'mssql':
                case 'dblib':
                case 'sqlsrv':
                    // SQL Server puts them back: Sessions stored in the database need them
                    $marker = '|' . md5("\0" . $value) . '|';
                    $value = str_replace("\0", $marker, $value);
                    break;
            }
        }
        $quoted = $quote($value);
        $literal = $this->protectBackslashes($quoted, $value);
        if ($marker === null) {
            return $literal;
        }
        // Compared by character code: Otherwise a combining character after the marker, e.g. an accent, would hide it.
        // As national character text no character gets lost, whatever the character set of the database is.
        return "CAST(REPLACE(CAST($literal AS NVARCHAR(MAX)) COLLATE Latin1_General_BIN2, '$marker', NCHAR(0))"
            . ' COLLATE DATABASE_DEFAULT AS ' . ($quoted[0] === 'N' ? 'N' : '') . 'VARCHAR(MAX))';
    }

    /**
     * Rewrites a quoted literal with a backslash before a quote, so PHP and the database agree on where it ends.
     *
     * Up to PHP 8.3, PDO looks for the placeholders of bound values with the same rules for all databases, and takes
     * a backslash in a literal for an escape character. PostgreSQL and SQL Server don't: For them the quote after it
     * counts. PDO would then replace a placeholder name inside of the literal, and the text could leave the literal.
     * MySQL does use the backslash as escape character, initConnection() makes sure of that.
     *
     * Curly braces between the backslash and the quote don't count: CDbCommand::setText() replaces "{{name}}" by the
     * table name in the whole statement, also in a literal, and removes them.
     *
     * @param mixed $quoted The literal as quoted by the driver, or a number
     * @param mixed $value The value that was quoted
     * @return mixed The literal, unchanged unless it has a backslash before a quote
     */
    private function protectBackslashes($quoted, $value)
    {
        $backslashBeforeQuote = "/\\\\(?=[{}]*+')/";
        if (!is_string($quoted) || !preg_match($backslashBeforeQuote, $quoted)) {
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
                return 'REPLACE(' . preg_replace($backslashBeforeQuote, $marker, $quoted) . ", '" . $marker . "', "
                    . ($quoted[0] === 'N' ? 'N' : '') . 'CHAR(92))';
            default:
                return $quoted;
        }
    }
}
