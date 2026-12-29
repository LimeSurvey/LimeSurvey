<?php

namespace ls\tests\core;

use ls\tests\TestBaseClass;

/**
 * Sessions stored in the database arrive unchanged, also with NUL bytes (#21010). PHP writes them into the data of
 * objects with private or protected properties.
 */
class DbHttpSessionTest extends TestBaseClass
{
    /** @var string ID of the test session */
    private const SESSION_ID = 'test21010session';

    /** @var \DbHttpSession */
    private $session;

    /**
     * Creates the session storage, without starting a session.
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.core.web.DbHttpSession', true);
        $this->session = new \DbHttpSession();
        $this->session->connectionID = 'db';
        $this->session->sessionTableName = '{{sessions}}';
    }

    /**
     * Deletes the test session.
     * @return void
     */
    protected function tearDown(): void
    {
        $this->session->destroySession(self::SESSION_ID);
        parent::tearDown();
    }

    /**
     * Session data as PHP writes it.
     * @return array<string, array{string}>
     */
    public function sessionData(): array
    {
        $object = new class {
            /** @var string */
            private $text = "it's :id";
            /** @var array */
            protected $list = ['path' => 'C:\\temp\\\'s'];

            /**
             * The data of the object, as serialize() refuses anonymous classes.
             * @return string
             */
            public function getData(): string
            {
                return serialize((array) $this);
            }
        };
        return [
            'text' => ['user|s:5:"admin";'],
            'NUL byte' => ["a\0b"],
            'private and protected properties' => ['object|' . $object->getData()],
            'long data with many NUL bytes' => ['list|' . serialize(array_fill(0, 500, (array) $object))],
        ];
    }

    /**
     * New and changed session data is read as it was written.
     * @dataProvider sessionData
     * @param string $data Session data
     * @return void
     */
    public function testSessionDataIsUnchanged(string $data): void
    {
        foreach (['new', 'changed'] as $state) {
            $this->assertTrue($this->session->writeSession(self::SESSION_ID, $data . $state), "Not saved: $state");
            // Not assertSame(): The message would hold the whole data
            $isUnchanged = $this->session->readSession(self::SESSION_ID) === $data . $state;
            $this->assertTrue($isUnchanged, "The data was changed: $state");
        }
    }
}
