<?php

namespace LimeSurvey\Libraries\Api\Command\V1\SurveyResponses;

use LSActiveRecord;

/**
 * Trait for shared response mapping functionality
 * Used by both SurveyResponses API command and ExportSurveyResultsService
 */
trait ResponseMappingTrait
{
    /**
     * Get the question field map.
     *
     * @return array
     */
    protected function getQuestionFieldMap(): array
    {
        $fieldMap = $this->transformerOutputSurveyResponses->fieldMap;

        return array_filter(
            array_map(
                function ($item) {
                    if (!empty($item['qid'])) {
                        return [
                            'fieldname' => $item['fieldname'] ?? null,
                            'gid' => $item['gid'],
                            'qid' => $item['qid'],
                            'aid' => $item['aid'] ?? null,
                            'sqid' => $item['sqid'] ?? null,
                            'scaleid' => $item['scale_id'] ?? null,
                            'title' => $item['title'] ?? null,
                            'question' => $item['question'] ?? null,
                            'subquestion' => $item['subquestion'] ?? null,
                            'subquestion1' => $item['subquestion1'] ?? null,
                            'subquestion2' => $item['subquestion2'] ?? null,
                            'scale' => $item['scale'] ?? null,
                            'type' => $item['type'] ?? null,
                            'encrypted' => $item['encrypted'] ?? null,
                        ];
                    }
                    return null;
                },
                $fieldMap
            )
        );
    }

    /**
     * Map survey responses to survey questions.
     *
     * Encrypted answers are decrypted. One that can't be decrypted (e.g.
     * saved with another key) is shown as empty, so it can't break the list.
     *
     * @param array $responses Transformed responses, each with its answers
     * @param array $surveyQuestions Question field map, keyed by field name
     * @return array The responses with question data merged into each answer
     */
    protected function mapResponsesToQuestions(array $responses, array $surveyQuestions): array
    {
        foreach ($responses as &$response) {
            foreach ($response['answers'] as &$answer) {
                $qid = $answer['key'];
                if (isset($surveyQuestions[$qid])) {
                    $answer = array_merge(
                        $answer,
                        $surveyQuestions[$qid]
                    );

                    if (!empty($answer['encrypted']) && $answer['encrypted'] === 'Y' && !empty($answer['value'])) {
                        $answer['value'] = $this->decryptAnswerValue((string) $answer['value']);
                    }

                    $answer['actual_aid'] = $this->getActualAid(
                        $answer['qid'],
                        $answer['scale_id'] ?? $answer['scaleid'] ?? 0,
                        $answer['value'],
                    );

                    $answer['answerLabel'] = $this->answerCache->getLabel(
                        $answer['qid'],
                        $answer['scale_id'] ?? $answer['scaleid'] ?? 0,
                        $answer['value']
                    );
                }
            }
        }

        return $responses;
    }

    /**
     * Decrypt one stored answer.
     *
     * @param string $value The stored, encrypted answer
     * @return string The plain answer, or an empty string when it can't be decrypted
     */
    protected function decryptAnswerValue(string $value): string
    {
        try {
            return LSActiveRecord::decryptSingle($value);
        } catch (\SodiumException $e) {
            return '';
        }
    }

    /**
     * Get the actual answer ID using the shared answer cache.
     *
     * @param int $questionID
     * @param int $scaleId
     * @param string $value
     * @return int|null
     */
    protected function getActualAid($questionID, $scaleId, $value)
    {
        return $this->answerCache->getAid($questionID, $scaleId, $value);
    }
}
