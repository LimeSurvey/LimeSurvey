<?php

namespace ls\tests\core;

use ls\tests\TestBaseClass;

/**
 * Quoted values must stay inside their literal when the same statement also has bound values (#21010).
 *
 * On PostgreSQL PHP itself inserts the bound values (emulatePrepare), and up to PHP 8.3 it takes a backslash
 * in a literal for an escape character, which PostgreSQL doesn't. Only PHP before 8.4 can show that problem.
 */
class DbConnectionQuoteValueTest extends TestBaseClass
{
    /**
     * Texts with backslashes, quotes and the name of the bound parameter.
     * @return array<string, array{string}>
     */
    public function quotedTexts(): array
    {
        return [
            'plain text' => ['plain'],
            'empty text' => [''],
            'quote' => ["it's :second"],
            'backslash' => ['C:\\temp\\new'],
            'backslash at the end' => ['folder\\'],
            'backslash before a quote' => ["a\\' :second b"],
            'two backslashes before a quote' => ["a\\\\' :second b"],
            'backslash before two quotes' => ["a\\'' :second b"],
            'accented letter, backslash and quote' => ["\u{e9}\\' :second b"],
            'quote, then backslash at the end' => ["it's :second \\"],
        ];
    }

    /**
     * A quoted text and a bound text in one statement both arrive unchanged.
     * @dataProvider quotedTexts
     * @param string $text Text that is written into the statement as a quoted literal
     * @return void
     */
    public function testQuotedTextNextToBoundValue(string $text): void
    {
        $db = \Yii::app()->db;
        $row = $db->createCommand('SELECT ' . $db->quoteValue($text) . ' AS firsttext, :second AS secondtext')
            ->queryRow(true, [':second' => 'bound text']);

        $this->assertSame(['firsttext' => $text, 'secondtext' => 'bound text'], $row);
    }

    /**
     * The same for a text quoted with a type, here as national character text (N'...' on SQL Server).
     * @dataProvider quotedTexts
     * @param string $text Text that is written into the statement as a quoted literal
     * @return void
     */
    public function testTextQuotedWithTypeNextToBoundValue(string $text): void
    {
        $db = \Yii::app()->db;
        $type = \PDO::PARAM_STR | \PDO::PARAM_STR_NATL;
        $this->assertSame($db->quoteValueWithType($text, $type), $db->quoteValueExtended($text, $type));
        $row = $db->createCommand('SELECT ' . $db->quoteValueWithType($text, $type) . ' AS firsttext, :second AS secondtext')
            ->queryRow(true, [':second' => 'bound text']);

        $this->assertSame(['firsttext' => $text, 'secondtext' => 'bound text'], $row);
    }

    /**
     * Texts with NUL bytes, which must not be written into a statement as they are.
     * @return array<string, array{string}>
     */
    public function textsWithNulBytes(): array
    {
        return [
            'only a NUL byte' => ["\0"],
            'NUL byte' => ["a\0 :second b"],
            'NUL byte before a quote' => ["a\0' :second b"],
            'NUL byte before a backslash and a quote' => ["a\0\\' :second b"],
            'NUL byte between backslash and quote' => ["a\\\0' :second b"],
            'NUL byte after a backslash and a quote' => ["a\\' :second b\0"],
        ];
    }

    /**
     * NUL bytes can't end the text early. They are kept, except on PostgreSQL: it has no texts with NUL bytes.
     * @dataProvider textsWithNulBytes
     * @param string $text Text that is written into the statement as a quoted literal
     * @return void
     */
    public function testTextWithNulBytesNextToBoundValue(string $text): void
    {
        $db = \Yii::app()->db;
        $expected = $db->getDriverName() === 'pgsql' ? str_replace("\0", '', $text) : $text;
        $type = \PDO::PARAM_STR | \PDO::PARAM_STR_NATL;
        foreach ([$db->quoteValue($text), $db->quoteValueWithType($text, $type)] as $literal) {
            $this->assertStringNotContainsString("\0", $literal);
            $row = $db->createCommand("SELECT $literal AS firsttext, :second AS secondtext")
                ->queryRow(true, [':second' => 'bound text']);

            $this->assertSame(['firsttext' => $expected, 'secondtext' => 'bound text'], $row);
        }
    }

    /**
     * The same if a combining character follows the NUL byte: SQL Server compares it as one character with the one
     * before. Only as national character text, as not every database can store it in a normal text.
     * @return void
     */
    public function testNulByteBeforeCombiningCharacter(): void
    {
        $db = \Yii::app()->db;
        $text = "a\0\u{301} :second b";
        $literal = $db->quoteValueWithType($text, \PDO::PARAM_STR | \PDO::PARAM_STR_NATL);
        $row = $db->createCommand("SELECT $literal AS firsttext, :second AS secondtext")
            ->queryRow(true, [':second' => 'bound text']);

        $expected = $db->getDriverName() === 'pgsql' ? str_replace("\0", '', $text) : $text;
        $this->assertSame(['firsttext' => $expected, 'secondtext' => 'bound text'], $row);
    }

    /**
     * Binary data for PostgreSQL keeps its NUL bytes, e.g. sessions stored in the database need them.
     * @dataProvider textsWithNulBytes
     * @param string $data Binary data that is written into the statement as a quoted literal
     * @return void
     */
    public function testBinaryDataKeepsNulBytesOnPostgresql(string $data): void
    {
        $db = \Yii::app()->db;
        $literal = $db->quoteValueWithType($data, \PDO::PARAM_LOB);
        if ($db->getDriverName() !== 'pgsql') {
            $this->assertStringNotContainsString("\0", $literal);
            return;
        }
        $row = $db->createCommand("SELECT encode($literal::bytea, 'hex') AS hexdata, :second AS secondtext")
            ->queryRow(true, [':second' => 'bound text']);

        $this->assertSame(['hexdata' => bin2hex($data), 'secondtext' => 'bound text'], $row);
    }

    /**
     * The same for a text quoted as binary data. PostgreSQL gets the escaped bytes, the other databases a text.
     * @dataProvider quotedTexts
     * @param string $text Text that is written into the statement as a quoted literal
     * @return void
     */
    public function testTextQuotedAsBinaryNextToBoundValue(string $text): void
    {
        $db = \Yii::app()->db;
        $literal = $db->quoteValueWithType($text, \PDO::PARAM_LOB);
        if ($db->getDriverName() === 'pgsql') {
            $literal = "convert_from($literal::bytea, 'UTF8')";
        }
        $row = $db->createCommand("SELECT $literal AS firsttext, :second AS secondtext")
            ->queryRow(true, [':second' => 'bound text']);

        $this->assertSame(['firsttext' => $text, 'secondtext' => 'bound text'], $row);
    }

    /**
     * The same on a MySQL server that doesn't use the backslash as escape character (NO_BACKSLASH_ESCAPES).
     * @group mysql
     * @dataProvider quotedTexts
     * @param string $text Text that is written into the statement as a quoted literal
     * @return void
     */
    public function testQuotedTextWithoutBackslashEscapesOnMysql(string $text): void
    {
        $appDb = \Yii::app()->db;
        $debug = \Yii::app()->getConfig('debug');
        $db = new \DbConnection($appDb->connectionString, $appDb->username, $appDb->password);
        $db->charset = $appDb->charset;
        $db->emulatePrepare = true;
        // Stands for the setting of the server
        $db->initSQLs = ["SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_BACKSLASH_ESCAPES,NO_ENGINE_SUBSTITUTION'"];
        try {
            // The debug mode sets an SQL mode of its own
            \Yii::app()->setConfig('debug', 0);
            $db->setActive(true);
            $row = $db->createCommand('SELECT ' . $db->quoteValue($text) . ' AS firsttext, :second AS secondtext')
                ->queryRow(true, [':second' => 'bound text']);
            $modes = explode(',', $db->createCommand('SELECT @@SESSION.sql_mode')->queryScalar());
        } finally {
            \Yii::app()->setConfig('debug', $debug);
            $db->setActive(false);
        }

        $this->assertSame(['firsttext' => $text, 'secondtext' => 'bound text'], $row);
        // The other modes of the server are kept
        $this->assertContains('STRICT_TRANS_TABLES', $modes);
        $this->assertContains('NO_ENGINE_SUBSTITUTION', $modes);
    }

    /**
     * Long texts with backslashes before quotes.
     * @return array<string, array{string}>
     */
    public function longTexts(): array
    {
        return [
            'more than 8000 bytes' => [str_repeat('x', 7000) . "\\'" . str_repeat('y', 7000)],
            'many backslashes' => [str_repeat('\\', 9000) . "'"],
            'many backslashes before quotes' => [str_repeat("a\\'", 5000)],
            'characters with several bytes' => [str_repeat("\u{e4}", 3000) . "\\'"],
        ];
    }

    /**
     * A long text isn't cut or refused, also as national character text.
     * @dataProvider longTexts
     * @param string $text Text that is written into the statement as a quoted literal
     * @return void
     */
    public function testLongTextIsUnchanged(string $text): void
    {
        $db = \Yii::app()->db;
        foreach ([\PDO::PARAM_STR, \PDO::PARAM_STR | \PDO::PARAM_STR_NATL] as $type) {
            $result = $db->createCommand('SELECT ' . $db->quoteValueWithType($text, $type) . ' AS longtext_value')
                ->queryScalar();
            // Not assertSame(): The message would hold the whole text
            $this->assertTrue($text === $result, 'The text was changed');
        }
    }

    /**
     * A quoted backslash can be used as escape character of a LIKE condition.
     * @return void
     */
    public function testQuotedBackslashAsLikeEscape(): void
    {
        $db = \Yii::app()->db;
        $sql = 'SELECT CASE WHEN ' . $db->quoteValue('50%') . ' LIKE ' . $db->quoteValue('50\\%')
            . ' ESCAPE ' . $db->quoteValue('\\') . ' THEN 1 ELSE 0 END';

        $this->assertEquals(1, $db->createCommand($sql)->queryScalar());
    }

    /**
     * An attribute with a list of values is quoted, the other attributes are bound: The right record is found.
     * @return void
     */
    public function testFindAllByAttributesWithListOfTexts(): void
    {
        $identifier = "a\\' :yp1 b";
        $savedControl = new \SavedControl();
        $savedControl->setAttributes([
            'sid' => 21010,
            'srid' => 1,
            'identifier' => $identifier,
            'access_code' => 'code',
            'ip' => '',
            'saved_thisstep' => '1',
            'status' => 'S',
            'saved_date' => '2026-01-01 00:00:00',
        ], false);
        $this->assertTrue($savedControl->save(false));

        try {
            $found = \SavedControl::model()->findAllByAttributes([
                'sid' => 21010,
                'identifier' => [$identifier, 'other'],
                'access_code' => 'code',
            ]);
            $this->assertCount(1, $found);
            $this->assertSame($identifier, $found[0]->identifier);
        } finally {
            $savedControl->delete();
        }
    }
}
