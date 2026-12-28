<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\ResponseMappingTrait;
use LimeSurvey\Models\Services\SurveyAnswerCache;
use ls\tests\TestBaseClass;

class ResponseMappingTraitTest extends TestBaseClass
{
    /**
     * An encrypted answer that can't be decrypted (saved with another key)
     * is shown as empty, and the other answers are still decrypted.
     */
    public function testUndecryptableAnswerIsEmptyAndDoesNotBreakTheList(): void
    {
        $mapper = $this->mapper();
        $readable = \LSActiveRecord::encryptSingle('Bob');
        $unreadable = base64_encode(str_repeat('x', 40));
        $responses = [
            ['id' => 1, 'answers' => [['key' => 'Q1', 'value' => $unreadable], ['key' => 'Q2', 'value' => 'plain']]],
            ['id' => 2, 'answers' => [['key' => 'Q1', 'value' => $readable], ['key' => 'Q2', 'value' => 'plain']]],
        ];
        $questions = [
            'Q1' => ['qid' => 1, 'scaleid' => 0, 'encrypted' => 'Y'],
            'Q2' => ['qid' => 2, 'scaleid' => 0, 'encrypted' => 'N'],
        ];

        $mapped = $mapper->map($responses, $questions);

        $this->assertSame('', $mapped[0]['answers'][0]['value']);
        $this->assertSame('plain', $mapped[0]['answers'][1]['value']);
        $this->assertSame('Bob', $mapped[1]['answers'][0]['value']);
    }

    /**
     * A class using the trait, with an answer cache that knows no answers.
     *
     * @return object Exposes the trait's mapping as map()
     */
    private function mapper(): object
    {
        $cache = $this->createMock(SurveyAnswerCache::class);
        $cache->method('getAid')->willReturn(null);
        $cache->method('getLabel')->willReturn(null);

        return new class ($cache) {
            use ResponseMappingTrait;

            /** @var SurveyAnswerCache */
            protected $answerCache;

            /**
             * @param SurveyAnswerCache $answerCache Answer lookups
             */
            public function __construct(SurveyAnswerCache $answerCache)
            {
                $this->answerCache = $answerCache;
            }

            /**
             * @param array $responses Responses with their answers
             * @param array $questions Question field map
             * @return array The mapped responses
             */
            public function map(array $responses, array $questions): array
            {
                return $this->mapResponsesToQuestions($responses, $questions);
            }
        };
    }
}
