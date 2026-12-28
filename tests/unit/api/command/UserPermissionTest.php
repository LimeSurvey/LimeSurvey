<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\V1\Transformer\Output\TransformerOutputUserPermissions;
use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyPermissionsFingerprint;
use LimeSurvey\Models\Services\LabelSetService;
use LimeSurvey\Api\Command\V1\UserPermission;
use ls\tests\TestBaseClass;
use Mockery;
use Permission;
use Survey;

/**
 * Tests for the effective survey permissions returned by the user-permission REST command.
 */
class UserPermissionTest extends TestBaseClass
{
    /** @var string[] Config values changed by the question script tests */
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

        $this->assertTrue(
            $this->getEffectivePermissions(['surveycontent' => ['update']])['scriptUpdate']
        );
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

        $this->assertFalse(
            $this->getEffectivePermissions(['surveycontent' => ['read']])['scriptUpdate']
        );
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

        $this->assertFalse(
            $this->getEffectivePermissions(['surveycontent' => ['update']])['scriptUpdate']
        );
    }

    /**
     * The survey update flag is true with only the survey content update permission.
     *
     * @return void
     */
    public function testSurveyContentUpdateGivesSurveyUpdate(): void
    {
        $effective = $this->getEffectivePermissions(['surveycontent' => ['update']]);

        $this->assertTrue($effective['surveyUpdate']);
    }

    /**
     * The survey update flag is true with only the survey settings update permission.
     *
     * @return void
     */
    public function testSurveySettingsUpdateGivesSurveyUpdate(): void
    {
        $effective = $this->getEffectivePermissions(['surveysettings' => ['update']]);

        $this->assertTrue($effective['surveyUpdate']);
    }

    /**
     * The survey update flag is false with read permissions only.
     *
     * @return void
     */
    public function testReadOnlyGivesNoSurveyUpdate(): void
    {
        $effective = $this->getEffectivePermissions([
            'survey' => ['read'],
            'surveycontent' => ['read'],
            'surveysettings' => ['read'],
        ]);

        $this->assertTrue($effective['surveyRead']);
        $this->assertFalse($effective['surveyUpdate']);
    }

    /**
     * Exporting the survey structure needs the survey content export permission.
     *
     * @return void
     */
    public function testSurveyContentExportGivesSurveyExport(): void
    {
        $this->assertTrue(
            $this->getEffectivePermissions(['surveycontent' => ['read', 'export']])['surveyExport']
        );
        $this->assertFalse(
            $this->getEffectivePermissions(['surveycontent' => ['read']])['surveyExport']
        );
    }

    /**
     * Each survey permission is sent by action, as resolved: The editor shows
     * pages without a classic menu entry by them.
     *
     * @return void
     */
    public function testSurveyPermissionsAreSentByAction(): void
    {
        $permissions = $this->getEffectivePermissions([
            'surveysettings' => ['read'],
            'surveylocale' => ['read', 'update'],
        ])['surveyPermissions'];

        $this->assertTrue($permissions['surveysettings']['read']);
        $this->assertFalse($permissions['surveysettings']['update']);
        $this->assertTrue($permissions['surveylocale']['update']);
        $this->assertFalse($permissions['surveysecurity']['read']);
        $this->assertFalse($permissions['translations']['read']);
    }

    /**
     * Actions a survey permission doesn't have are sent as not granted.
     *
     * @return void
     */
    public function testUnavailableActionsAreNotGranted(): void
    {
        // Survey settings have no create action
        $permissions = $this->getEffectivePermissions([
            'surveysettings' => ['create', 'read'],
        ])['surveyPermissions'];

        $this->assertFalse($permissions['surveysettings']['create']);
    }

    /**
     * Importing texts into the survey, e.g. translation files, needs the
     * survey content import permission.
     *
     * @return void
     */
    public function testSurveyContentImportGivesSurveyContentImport(): void
    {
        $this->assertTrue(
            $this->getEffectivePermissions(['surveycontent' => ['read', 'import']])['surveyContentImport']
        );
        $this->assertFalse(
            $this->getEffectivePermissions(['surveycontent' => ['read', 'update']])['surveyContentImport']
        );
    }

    /**
     * The survey archive needs the response export permission, and the
     * participant export permission when the survey has a participant table.
     *
     * @return void
     */
    public function testArchiveExportNeedsResponsesAndParticipantsExport(): void
    {
        $responses = ['surveycontent' => ['export'], 'responses' => ['export']];
        $all = $responses + ['tokens' => ['export']];

        $this->assertTrue($this->getEffectivePermissions($responses)['surveyArchiveExport']);
        $this->assertFalse($this->getEffectivePermissions($responses, [], true)['surveyArchiveExport']);
        $this->assertTrue($this->getEffectivePermissions($all, [], true)['surveyArchiveExport']);
        $this->assertFalse(
            $this->getEffectivePermissions(['surveycontent' => ['export']])['surveyArchiveExport']
        );
    }

    /**
     * Importing a survey creates a new one, so it needs the global survey create permission.
     *
     * @return void
     */
    public function testGlobalSurveyCreateGivesSurveyCreate(): void
    {
        $this->assertTrue(
            $this->getEffectivePermissions([], ['surveys' => ['create']])['surveyCreate']
        );
        $this->assertFalse($this->getEffectivePermissions([])['surveyCreate']);
    }

    /**
     * Activating and deactivating needs the survey activation update permission,
     * independent of the content and settings update permissions.
     *
     * @return void
     */
    public function testSurveyActivationUpdateGivesSurveyActivation(): void
    {
        $activationOnly = $this->getEffectivePermissions(['surveyactivation' => ['update']]);
        $this->assertTrue($activationOnly['surveyActivation']);
        $this->assertFalse($activationOnly['surveyUpdate']);

        $this->assertFalse(
            $this->getEffectivePermissions(['surveycontent' => ['update']])['surveyActivation']
        );
    }

    /**
     * Each editor area gets its own flag: Content (update, create, delete),
     * settings, texts (surveylocale) and theme options.
     *
     * @return void
     */
    public function testEachAreaHasItsOwnFlag(): void
    {
        $settingsOnly = $this->getEffectivePermissions(['surveysettings' => ['update']]);
        $this->assertFalse($settingsOnly['surveyContentUpdate']);
        $this->assertTrue($settingsOnly['surveySettingsUpdate']);
        $this->assertFalse($settingsOnly['surveyLocaleUpdate']);
        $this->assertTrue($settingsOnly['themeOptionsUpdate']);

        $content = $this->getEffectivePermissions(['surveycontent' => ['update', 'delete']]);
        $this->assertTrue($content['surveyContentUpdate']);
        $this->assertFalse($content['surveyContentCreate']);
        $this->assertTrue($content['surveyContentDelete']);
        $this->assertFalse($content['surveySettingsUpdate']);

        $localeOnly = $this->getEffectivePermissions(['surveylocale' => ['update']]);
        $this->assertTrue($localeOnly['surveyLocaleUpdate']);
        $this->assertFalse($localeOnly['surveyContentUpdate']);
    }

    /**
     * Theme options can also be changed with the global theme update permission.
     *
     * @return void
     */
    public function testGlobalThemeUpdateGivesThemeOptionsUpdate(): void
    {
        $effective = $this->getEffectivePermissions([], ['templates' => ['update']]);
        $this->assertTrue($effective['themeOptionsUpdate']);
        $this->assertFalse($effective['surveySettingsUpdate']);
    }

    /**
     * The global theme update permission unlocks the theme options, but doesn't
     * open the editor of a survey the user has no rights on.
     *
     * @return void
     */
    public function testGlobalThemeUpdateDoesNotGiveSurveyUpdate(): void
    {
        $effective = $this->getEffectivePermissions([], ['templates' => ['update']]);
        $this->assertTrue($effective['themeOptionsUpdate']);
        $this->assertFalse($effective['surveyUpdate']);
    }

    /**
     * Switching the access mode creates or deletes the participant table, which
     * needs the participant create or delete permission.
     *
     * @return void
     */
    public function testParticipantRightsGiveTokensFlags(): void
    {
        $effective = $this->getEffectivePermissions(['tokens' => ['create']]);
        $this->assertTrue($effective['tokensCreate']);
        $this->assertFalse($effective['tokensDelete']);
    }

    /**
     * The participant list page opens with any participant right or the survey
     * settings update right, like the classic participants page.
     *
     * @return void
     */
    public function testParticipantRightsOrSettingsUpdateGiveParticipantsAccess(): void
    {
        foreach (['read', 'create', 'update', 'export', 'import'] as $crud) {
            $this->assertTrue(
                $this->getEffectivePermissions(['tokens' => [$crud]])['participantsAccess'],
                "tokens $crud"
            );
        }
        $this->assertTrue(
            $this->getEffectivePermissions(['surveysettings' => ['update']])['participantsAccess']
        );
        $this->assertFalse(
            $this->getEffectivePermissions(['tokens' => ['delete'], 'surveycontent' => ['update']])['participantsAccess']
        );
    }

    /**
     * Keeping the archived responses on activation restores them, which needs
     * the response create permission.
     *
     * @return void
     */
    public function testResponsesCreateGivesResponsesCreate(): void
    {
        $this->assertTrue(
            $this->getEffectivePermissions(['responses' => ['create']])['responsesCreate']
        );
        $this->assertFalse(
            $this->getEffectivePermissions(['surveycontent' => ['update']])['responsesCreate']
        );
    }

    /**
     * The results overview and the statistics need the statistics permission,
     * exporting the responses the response export permission: Reading the
     * responses gives neither.
     *
     * @return void
     */
    public function testStatisticsAndResponsesExportHaveTheirOwnFlags(): void
    {
        $responsesRead = $this->getEffectivePermissions(['responses' => ['read']]);
        $this->assertTrue($responsesRead['responsesRead']);
        $this->assertFalse($responsesRead['statisticsRead']);
        $this->assertFalse($responsesRead['responsesExport']);

        $this->assertTrue(
            $this->getEffectivePermissions(['statistics' => ['read']])['statisticsRead']
        );
        $this->assertTrue(
            $this->getEffectivePermissions(['responses' => ['export']])['responsesExport']
        );
    }

    /**
     * Deleting responses is a right of its own: Reading or changing the
     * responses doesn't allow deleting them.
     *
     * @return void
     */
    public function testResponsesDeleteHasItsOwnFlag(): void
    {
        $readAndUpdate = $this->getEffectivePermissions(['responses' => ['read', 'update']]);
        $this->assertFalse($readAndUpdate['responsesDelete']);

        $this->assertTrue(
            $this->getEffectivePermissions(['responses' => ['delete']])['responsesDelete']
        );
    }

    /**
     * The responses list needs the response read permission itself: The
     * update or statistics permission alone doesn't list the responses.
     *
     * @return void
     */
    public function testResponsesListNeedsResponsesReadPermission(): void
    {
        $this->assertTrue(
            $this->getEffectivePermissions(['responses' => ['read']])['responsesList']
        );
        $this->assertFalse(
            $this->getEffectivePermissions(['responses' => ['update']])['responsesList']
        );
        $this->assertFalse(
            $this->getEffectivePermissions(['statistics' => ['read']])['responsesList']
        );
    }

    /**
     * The answer carries the fingerprint of the permissions it returns: The
     * editor compares the survey checks' fingerprints with it, and so notices
     * a change made before its first survey check.
     *
     * @return void
     */
    public function testSurveyPermissionsComeWithTheirFingerprint(): void
    {
        $survey = new Survey();
        $survey->sid = 123;
        $fingerprint = Mockery::mock(SurveyPermissionsFingerprint::class);
        $fingerprint->shouldReceive('get')
            ->with($survey, Mockery::type('int'))
            ->andReturn('fingerprint-of-survey-123');

        $data = $this->runCommand([], [], false, $fingerprint, $survey, ['surveyId' => 123])->getData();

        $this->assertSame('fingerprint-of-survey-123', $data['permissionsHash']);
    }

    /**
     * Without a survey, or for a survey that doesn't exist, there is no
     * fingerprint.
     *
     * @return void
     */
    public function testNoFingerprintWithoutSurvey(): void
    {
        $fingerprint = Mockery::mock(SurveyPermissionsFingerprint::class);
        $fingerprint->shouldNotReceive('get');

        $withoutSurvey = $this->runCommand([], [], false, $fingerprint, null, [])->getData();
        $missingSurvey = $this->runCommand([], [], false, $fingerprint, null, ['surveyId' => 123])->getData();

        $this->assertArrayNotHasKey('permissionsHash', $withoutSurvey);
        $this->assertArrayNotHasKey('permissionsHash', $missingSurvey);
    }

    /**
     * Runs the command for survey 123 with the given permissions and returns its effective flags.
     *
     * @param array<string, string[]> $granted The granted survey rights per permission, e.g. ['surveycontent' => ['update']].
     * @param array<string, string[]> $global The granted global rights per permission, e.g. ['surveys' => ['create']].
     * @param bool $hasTokensTable Whether the survey has a participant table.
     * @return array<string, bool> The effective permissions of the response.
     */
    private function getEffectivePermissions(array $granted, array $global = [], bool $hasTokensTable = false): array
    {
        $fingerprint = Mockery::mock(SurveyPermissionsFingerprint::class);
        $fingerprint->shouldReceive('get')->andReturn('fingerprint');
        $response = $this->runCommand($granted, $global, $hasTokensTable, $fingerprint, new Survey(), ['surveyId' => 123]);

        return $response->getData()['permissions']['effective'];
    }

    /**
     * Runs the command with the given permissions.
     *
     * @param array<string, string[]> $granted The granted rights on survey 123 per permission.
     * @param array<string, string[]> $global The granted global rights per permission.
     * @param bool $hasTokensTable Whether the survey has a participant table.
     * @param SurveyPermissionsFingerprint $fingerprint Computes the permissions fingerprint.
     * @param Survey|null $survey The survey the command finds, null if it doesn't exist.
     * @param array<string, mixed> $requestData The request data, e.g. the surveyId.
     * @return \LimeSurvey\Api\Command\Response\Response The command's response.
     */
    private function runCommand(
        array $granted,
        array $global,
        bool $hasTokensTable,
        SurveyPermissionsFingerprint $fingerprint,
        ?Survey $survey,
        array $requestData
    ) {
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('getPermissions')->andReturn([]);
        $permission->shouldReceive('hasSurveyPermission')
            ->andReturnUsing(function ($surveyId, $name, $crud) use ($granted) {
                return $surveyId === 123 && in_array($crud, $granted[$name] ?? [], true);
            });
        $permission->shouldReceive('hasGlobalPermission')
            ->andReturnUsing(function ($name, $crud) use ($global) {
                return in_array($crud, $global[$name] ?? [], true);
            });

        $transformer = Mockery::mock(TransformerOutputUserPermissions::class);
        $transformer->shouldReceive('transform')->andReturn([]);

        // The label set flags have their own tests in LabelSetCommandsTest
        $labelSetService = Mockery::mock(LabelSetService::class);
        $labelSetService->shouldReceive('hasUpdatableLabelSet')->andReturn(false);

        $command = Mockery::mock(
            UserPermission::class,
            [$permission, $transformer, new ResponseFactory(), $fingerprint, $labelSetService]
        )->makePartial()->shouldAllowMockingProtectedMethods();
        $command->shouldReceive('surveyHasTokensTable')->andReturn($hasTokensTable);
        $command->shouldReceive('findSurvey')->andReturn($survey);

        return $command->run(new Request($requestData));
    }
}
