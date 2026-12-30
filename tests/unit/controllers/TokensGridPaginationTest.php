<?php

namespace ls\tests\controllers;

use ls\tests\DummyController;
use ls\tests\TestBaseClass;
use Token;
use TokenDynamic;
use Yii;

class TokensGridPaginationTest extends TestBaseClass
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.controllers.admin.Tokens', true);
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_854771.lss', 1, 191042);
        self::assertNotEmpty(Token::createTable(self::$surveyId));
        Yii::app()->db->schema->refresh();
        self::assertTrue(self::$testSurvey->hasTokensTable);
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $lastname) {
            $token = Token::create(self::$surveyId);
            $token->lastname = $lastname;
            $token->firstname = $lastname === 'Delta' ? 'Other' : 'Grid';
            $token->token = strtolower($lastname);
            self::assertTrue($token->encryptSave(true));
        }
    }

    public static function requests(): array
    {
        return [
            'full page' => [[], false, true, ['Charlie', 'Bravo']],
            'full page with grid marker' => [['ajax' => 'token-grid'], false, true, ['Charlie', 'Bravo']],
            'AJAX for another widget' => [['ajax' => 'other-grid'], true, true, ['Charlie', 'Bravo']],
            'grid update to first page' => [['ajax' => 'token-grid'], true, false, ['Charlie', 'Bravo']],
            'grid update to second page' => [['ajax' => 'token-grid', 'TokenDynamic_page' => 2], true, false, ['Alpha']],
        ];
    }

    /**
     * @dataProvider requests
     */
    public function testGridCountsOnlyWhatItDisplays(array $query, bool $isAjax, bool $showSummary, array $expectedRows): void
    {
        $app = Yii::app();
        $db = $app->db;
        $previousController = $app->getController();
        $previousPageSize = $app->user->getState('pageSizeTokenView');
        $previousProfiling = $db->enableProfiling;
        $previousGet = $_GET;
        $previousPost = $_POST;
        $previousServer = $_SERVER;
        $controller = $this->createMock(DummyController::class);
        $controller->method('renderPartial')->willReturn('');
        $action = new class ($controller) extends \Tokens {
            public array $viewData = [];

            protected function renderWrappedTemplate($sAction = 'token', $aViewUrls = [], $aData = [], $sRenderFile = false)
            {
                $this->viewData = $aData;
            }
        };
        $logger = Yii::getLogger();
        $logCategory = 'system.db.CDbCommand.query';
        $logOffset = count($logger->getLogs('profile', $logCategory));

        try {
            $_GET = $query + ['sort' => 'lastname.desc'];
            $_POST = ['pageSize' => '2', 'TokenDynamic' => ['firstname' => 'Grid']];
            unset($_SERVER['HTTP_X_REQUESTED_WITH']);
            if ($isAjax) {
                $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
            }
            $app->setController($controller);
            $db->enableProfiling = true;
            $action->index(self::$surveyId);

            $summary = $action->viewData['queries'];
            if ($showSummary) {
                $this->assertSame(4, (int) $summary['count']);
            } else {
                $this->assertNull($summary);
            }

            $provider = $action->viewData['model']->search();
            $this->assertSame(3, (int) $provider->getTotalItemCount());
            $this->assertSame($expectedRows, array_map(static function (TokenDynamic $participant) {
                return $participant->lastname;
            }, $provider->getData()));

            $table = $db->tablePrefix . 'tokens_' . self::$surveyId;
            $logs = array_slice($logger->getLogs('profile', $logCategory), $logOffset);
            $counts = array_filter($logs, static function (array $log) use ($table) {
                return strpos($log[0], 'begin:system.db.CDbCommand.query(SELECT COUNT(*)') === 0
                    && strpos($log[0], $table) !== false;
            });
            $this->assertCount($showSummary ? 2 : 1, $counts);
        } finally {
            $db->enableProfiling = $previousProfiling;
            $app->user->setState('pageSizeTokenView', $previousPageSize);
            $app->setController($previousController);
            TokenDynamic::model(self::$surveyId)->unsetAttributes();
            $_GET = $previousGet;
            $_POST = $previousPost;
            $_SERVER = $previousServer;
        }
    }
}
