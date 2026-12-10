<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\V1\Transformer\Output\TransformerOutputUserPermissions;
use LimeSurvey\Api\Command\V1\UserPermission;
use ls\tests\TestBaseClass;
use Mockery;
use Permission;

/**
 * Tests for the scriptUpdate flag of the user-permissions REST command,
 * which tells the editor whether the question script can be saved.
 */
class UserPermissionTest extends TestBaseClass
{
    /** @var string[] Config values changed by the tests */
    private const CHANGED_CONFIG = [
        'filterxsshtml_forcedall',
        'filterxsshtml_enablescript',
        'disablescriptwithxss',
        'forcedsuperadmin',
    ];

    /** @var array<string, mixed> The changed config values before the test */
    private array $originalConfig = [];

    /**
     * Remember the config values the tests change.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        foreach (self::CHANGED_CONFIG as $name) {
            $this->originalConfig[$name] = App()->getConfig($name);
        }
    }

    /**
     * Put back the config values the tests changed.
     *
     * @return void
     */
    public function tearDown(): void
    {
        foreach ($this->originalConfig as $name => $value) {
            App()->setConfig($name, $value);
        }
        parent::tearDown();
    }

    /**
     * Content update permission and a config that allows scripts give true.
     *
     * @return void
     */
    public function testScriptUpdateAllowed(): void
    {
        App()->setConfig('filterxsshtml_forcedall', false);
        App()->setConfig('disablescriptwithxss', false);

        $this->assertTrue($this->getScriptUpdateFlag(true));
    }

    /**
     * Without content update permission the script can't be saved.
     *
     * @return void
     */
    public function testScriptUpdateNeedsContentUpdatePermission(): void
    {
        App()->setConfig('filterxsshtml_forcedall', false);
        App()->setConfig('disablescriptwithxss', false);

        $this->assertFalse($this->getScriptUpdateFlag(false));
    }

    /**
     * A config that allows scripts only for forced superadmins gives false
     * for everybody else, even with content update permission.
     *
     * @return void
     */
    public function testScriptUpdateDeniedByXssConfig(): void
    {
        App()->setConfig('filterxsshtml_forcedall', true);
        App()->setConfig('filterxsshtml_enablescript', 'forcedsuperadmin');
        App()->setConfig('forcedsuperadmin', []);

        $this->assertFalse($this->getScriptUpdateFlag(true));
    }

    /**
     * Run the command for survey 123 and return its scriptUpdate flag.
     *
     * @param bool $hasContentUpdate Whether the user may update the survey content
     * @return bool Whether the command says the user may update the script
     */
    private function getScriptUpdateFlag(bool $hasContentUpdate): bool
    {
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('getPermissions')->andReturn([]);
        $permission->shouldReceive('hasSurveyPermission')
            ->andReturnUsing(
                fn($surveyId, $name, $crud) => $name === 'surveycontent' && $crud === 'update'
                    ? $hasContentUpdate
                    : false
            );

        $command = new UserPermission(
            $permission,
            new TransformerOutputUserPermissions(),
            new ResponseFactory()
        );
        $response = $command->run(new Request(['surveyId' => 123]));

        return $response->getData()['permissions']['effective']['scriptUpdate'];
    }
}
