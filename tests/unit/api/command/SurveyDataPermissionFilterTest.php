<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyDataPermissionFilter;
use ls\tests\TestBaseClass;
use Mockery;
use Permission;

/**
 * Tests that the survey data sent to the editor only holds what the user may
 * see in the classic editor.
 */
class SurveyDataPermissionFilterTest extends TestBaseClass
{
    /** The survey's question groups: Two with three questions. */
    private const QUESTION_GROUPS = [
        ['gid' => 1, 'questions' => [['qid' => 1], ['qid' => 2]]],
        ['gid' => 2, 'questions' => [['qid' => 3]]],
    ];

    /**
     * Filters a sample survey with the given survey permissions.
     *
     * @param array<string, string[]> $granted The granted actions, by survey permission.
     * @return array The filtered survey.
     */
    private function filterWith(array $granted): array
    {
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->andReturnUsing(function ($surveyId, $name, $crud = 'read') use ($granted) {
                return $surveyId === 123 && in_array($crud, $granted[$name] ?? [], true);
            });

        $survey = [
            'sid' => 123,
            'admin' => 'Owner',
            'adminEmail' => 'owner@example.org',
            'bounceEmail' => 'bounce@example.org',
            'bounceAccountHost' => 'mail.example.org',
            'bounceAccountUser' => 'bounces',
            'bounceAccountPass' => 'encrypted',
            'emailNotificationTo' => 'notify@example.org',
            'emailResponseTo' => 'responses@example.org',
            'googleAnalyticsApiKey' => 'UA-1',
            'googleAnalyticsStyle' => '1',
            'googleAnalyticsApiKeySetting' => 'Y',
            'showNoAnswer' => true,
            'languageSettings' => [
                'en' => [
                    'language' => 'en',
                    'title' => 'Title',
                    'alias' => 'alias',
                    'description' => 'Description',
                    'welcomeText' => 'Welcome',
                    'endText' => 'End',
                    'policyNotice' => 'Policy',
                    'policyError' => 'Policy error',
                    'policyNoticeLabel' => 'Policy label',
                    'url' => 'https://example.org',
                    'urlDescription' => 'URL description',
                    'dateFormat' => 1,
                ],
            ],
            'questionGroups' => self::QUESTION_GROUPS,
        ];

        return (new SurveyDataPermissionFilter($permission))->filter($survey, 123);
    }

    /**
     * With every read permission, nothing is removed.
     *
     * @return void
     */
    public function testKeepsEverythingWithTheReadPermissions(): void
    {
        $survey = $this->filterWith([
            'surveysettings' => ['read'],
            'surveylocale' => ['read'],
            'surveycontent' => ['read'],
            'tokens' => ['update'],
        ]);

        $this->assertSame('owner@example.org', $survey['adminEmail']);
        $this->assertSame('mail.example.org', $survey['bounceAccountHost']);
        $this->assertSame('notify@example.org', $survey['emailNotificationTo']);
        $this->assertSame('Welcome', $survey['languageSettings']['en']['welcomeText']);
        $this->assertSame(self::QUESTION_GROUPS, $survey['questionGroups']);
    }

    /**
     * The fields of the General settings page need the survey settings read
     * permission, as that page in the classic editor. The administrator and
     * their email don't: The classic survey overview shows them.
     *
     * @return void
     */
    public function testRemovesTheGeneralSettingsWithoutTheSettingsReadPermission(): void
    {
        $survey = $this->filterWith(['surveylocale' => ['read'], 'surveycontent' => ['read']]);

        $this->assertArrayNotHasKey('bounceEmail', $survey);
        $this->assertSame('Owner', $survey['admin']);
        $this->assertSame('owner@example.org', $survey['adminEmail']);
        // Needed outside the settings pages, e.g. to show the questions
        $this->assertTrue($survey['showNoAnswer']);
        // On the Notifications & data page, which needs the texts permission
        $this->assertSame('notify@example.org', $survey['emailNotificationTo']);
    }

    /**
     * The bounce mailbox needs the participants update permission, as the
     * bounce settings page in the classic editor.
     *
     * @return void
     */
    public function testRemovesTheBounceMailboxWithoutTheParticipantsUpdatePermission(): void
    {
        $survey = $this->filterWith(['surveysettings' => ['read'], 'tokens' => ['read']]);

        foreach (['bounceAccountHost', 'bounceAccountUser', 'bounceAccountPass'] as $field) {
            $this->assertArrayNotHasKey($field, $survey);
        }
        // A general setting, not part of the bounce mailbox
        $this->assertSame('bounce@example.org', $survey['bounceEmail']);
    }

    /**
     * The fields of the Notifications & data page need the survey texts read
     * permission, as that page in the classic editor. The survey texts don't:
     * The classic survey overview shows them to everyone who may read the
     * survey.
     *
     * @return void
     */
    public function testRemovesTheNotificationFieldsButNotTheTextsWithoutTheTextsReadPermission(): void
    {
        $survey = $this->filterWith(['surveysettings' => ['read'], 'surveycontent' => ['read']]);

        foreach (['emailNotificationTo', 'emailResponseTo', 'googleAnalyticsApiKey', 'googleAnalyticsStyle'] as $field) {
            $this->assertArrayNotHasKey($field, $survey);
        }
        $texts = $survey['languageSettings']['en'];
        $this->assertSame('Welcome', $texts['welcomeText']);
        $this->assertSame('End', $texts['endText']);
        $this->assertSame('Description', $texts['description']);
        $this->assertSame('Title', $texts['title']);
    }

    /**
     * The questions need the survey content read permission, or a permission
     * of the results pages, which show them too.
     *
     * @return void
     */
    public function testSendsTheQuestionsOnlyToUsersWhoMaySeeThem(): void
    {
        $this->assertSame([], $this->filterWith([])['questionGroups']);
        $this->assertSame(self::QUESTION_GROUPS, $this->filterWith(['responses' => ['read']])['questionGroups']);
        $this->assertSame(self::QUESTION_GROUPS, $this->filterWith(['statistics' => ['read']])['questionGroups']);
    }

    /**
     * Without the questions, the number of questions is still sent: The
     * classic survey overview shows it to everyone who may read the survey,
     * and the editor needs it e.g. to activate the survey.
     *
     * @return void
     */
    public function testSendsTheNumberOfQuestionsWithoutTheQuestions(): void
    {
        $this->assertSame(3, $this->filterWith([])['questionCount']);
        // Counted from the questions where they are sent: They change while editing
        $this->assertArrayNotHasKey('questionCount', $this->filterWith(['surveycontent' => ['read']]));
    }

    /**
     * A survey without questions, e.g. in the survey list, gets none added.
     *
     * @return void
     */
    public function testAddsNoQuestionsToASurveyWithout(): void
    {
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')->andReturn(false);

        $survey = (new SurveyDataPermissionFilter($permission))->filter(['sid' => 123], 123);

        $this->assertArrayNotHasKey('questionGroups', $survey);
    }
}
