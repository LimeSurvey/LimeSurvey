<?php

namespace ls\tests;

use SettingGlobal;

/**
 * The session lifetime of the global settings limits the login of the new editor,
 * so saving them must not change it by accident (issue #21008).
 */
class SessionLifetimeSettingTest extends TestBaseClass
{
    /** @var string|null The stored setting before the test */
    private $originalSetting;

    /** @var array The POST data before the test */
    private $originalPost;

    /**
     * Remember the setting.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.admin.globalsettings', true);
        $this->originalPost = $_POST;
        $setting = SettingGlobal::model()->findByPk('iSessionExpirationTime');
        $this->originalSetting = $setting ? $setting->stg_value : null;
        SettingGlobal::setSetting('iSessionExpirationTime', 900);
    }

    /**
     * Restore the setting.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_POST = $this->originalPost;
        if ($this->originalSetting === null) {
            SettingGlobal::model()->deleteByPk('iSessionExpirationTime');
        } else {
            SettingGlobal::setSetting('iSessionExpirationTime', $this->originalSetting);
        }
        parent::tearDown();
    }

    /**
     * Save the lifetime of the submitted form.
     *
     * @param array $post The submitted form
     * @return string The stored setting
     */
    private function save(array $post): string
    {
        $_POST = $post;
        $settings = (new \ReflectionClass(\GlobalSettings::class))->newInstanceWithoutConstructor();
        (function () {
            $this->saveSessionLifetime();
        })->call($settings);
        return (string) SettingGlobal::model()->findByPk('iSessionExpirationTime')->stg_value;
    }

    /**
     * The entered value is stored.
     *
     * @return void
     */
    public function testLifetimeIsSaved(): void
    {
        $this->assertSame('600', $this->save(['iSessionExpirationTime' => '600']));
    }

    /**
     * Without the field in the form, the value is kept.
     *
     * @return void
     */
    public function testMissingFieldKeepsTheLifetime(): void
    {
        $this->assertSame('900', $this->save([]));
    }

    /**
     * A very long lifetime is limited: the database cannot store when such a login expires.
     *
     * @return void
     */
    public function testLongLifetimeIsLimited(): void
    {
        $this->assertSame('31536000', $this->save(['iSessionExpirationTime' => '999999999']));
        $this->assertSame('31536000', $this->save(['iSessionExpirationTime' => '99999999999999999999']));
    }

    /**
     * An invalid value is replaced by the default.
     *
     * @dataProvider invalidLifetimes
     *
     * @param string $value The entered value
     * @return void
     */
    public function testInvalidLifetimeBecomesTheDefault(string $value): void
    {
        $this->assertSame('7200', $this->save(['iSessionExpirationTime' => $value]));
    }

    /**
     * Values that are no lifetime.
     *
     * @return array<string, array<string>> The values
     */
    public function invalidLifetimes(): array
    {
        return ['empty' => [''], 'zero' => ['0'], 'negative' => ['-5'], 'text' => ['abc']];
    }
}
