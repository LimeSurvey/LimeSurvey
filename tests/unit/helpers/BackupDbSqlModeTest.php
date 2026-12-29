<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * A database dump can be imported on a MySQL server that doesn't use the backslash as escape character (#21010).
 * @group mysql
 */
class BackupDbSqlModeTest extends TestBaseClass
{
    /**
     * The dump sets the SQL mode its texts need, and restores the mode of the importing client at the end.
     * @return void
     */
    public function testDumpSetsAndRestoresSqlMode(): void
    {
        $db = \Yii::app()->db;
        \Yii::app()->loadHelper('admin.backupdb');
        $file = tempnam(\Yii::app()->getConfig('tempdir'), 'dump');
        try {
            outputDatabase('', false, $file);
            $dump = file_get_contents($file);
        } finally {
            unlink($file);
        }
        preg_match_all('/^SET .*;$/m', $dump, $matches);
        $this->assertCount(2, $matches[0], 'One statement at the start, one at the end');
        [$start, $end] = $matches[0];
        $this->assertLessThan(strpos($dump, 'DROP TABLE'), strpos($dump, $start));
        $this->assertStringEndsWith($end, trim($dump));

        $client = new \PDO($db->connectionString, $db->username, $db->password);
        $client->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $client->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_BACKSLASH_ESCAPES'");
        $mode = $client->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $text = "it's in C:\\temp";

        $client->exec($start);
        $this->assertSame($text, $client->query('SELECT ' . $db->quoteValue($text))->fetchColumn());
        $client->exec($end);
        $this->assertSame($mode, $client->query('SELECT @@SESSION.sql_mode')->fetchColumn());
    }
}
