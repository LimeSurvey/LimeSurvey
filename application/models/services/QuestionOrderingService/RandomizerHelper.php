<?php

namespace LimeSurvey\Models\Services\QuestionOrderingService;

use ls\mersenne\MersenneTwister;
use Question;
use Survey;

/**
 * Helper class for randomization operations
 */
class RandomizerHelper
{
    /**
     * Initialize the randomizer with a seed based on survey ID
     *
     * @param int $surveyId The survey ID to use for seeding
     * @param Survey|null $survey The survey object to use for seeding
     * @return void
     */
    public function initialize(int $surveyId, $survey = null): void
    {
        require_once(App()->basePath . '/libraries/MersenneTwister.php');
        \ls\mersenne\setSeed($surveyId, $survey);
    }

    /**
     * Apply random sorting to items
     *
     * @param array $groupedItems
     * @param Question $question
     * @param string $context 'answers' or 'subquestions'
     * @return array
     */
    public function applyRandomSorting(array $groupedItems, Question $question, string $context)
    {
        if ($context === 'subquestions') {
            return $this->applyRandomSortingToSubquestions($groupedItems, $question);
        }

        $keepCodes = $this->getKeepCodes($question);

        return $this->applyRandomSortingToAnswers($groupedItems, $keepCodes);
    }

    /**
     * Apply random sorting to subquestions
     *
     * The order depends on the seed of the response and on the random salt of the question: It stays the same
     * for a participant, and differs between the questions of a survey.
     *
     * @param array $groupedSubquestions The subquestions, grouped by scale ID
     * @param Question $question The parent question
     * @param null|\Survey $survey The survey of the question (for testing purposes)
     * @return array The subquestions in random order, grouped by scale ID
     */
    public function applyRandomSortingToSubquestions(
        array $groupedSubquestions,
        Question $question,
        $survey = null
    ) {
        // Only keep_codes_order pins positions; exclusive options (exclude_all_others) are randomized like any other
        return $this->applyRandomSortingToSubquestionGroups(
            $groupedSubquestions,
            $this->getKeepCodes($question),
            $this->getSubquestionTwister($question, $survey)
        );
    }

    /**
     * Returns the random number generator for the order of the subquestions of a question.
     *
     * It starts from the seed of the response combined with the random salt of the question. A question
     * without a salt (see Question::$random_salt) starts from the seed alone, as all questions did before
     * the salt existed: Such questions share their order when they have the same number of subquestions.
     *
     * @param Question $question The parent question
     * @param null|\Survey $survey The survey of the question (for testing purposes)
     * @return MersenneTwister The random number generator to shuffle the subquestions with
     */
    private function getSubquestionTwister(Question $question, $survey = null): MersenneTwister
    {
        $seed = $this->getSeed((int) $question->sid, $survey);
        // As before the salt existed, the shared twister is started again for every question:
        // Code that shuffles with it afterwards (\ls\mersenne\shuffle()) can rely on that
        MersenneTwister::init($seed);
        $salt = (int) $question->random_salt;
        if ($salt <= 0) {
            return MersenneTwister::getInstance();
        }

        return new MersenneTwister(\ls\mersenne\getSaltedSeed($seed, $salt));
    }

    /**
     * Returns the seed of the current response, see \ls\mersenne\getSeed().
     *
     * @param int $surveyId The survey ID
     * @param null|\Survey $survey The survey (for testing purposes)
     * @return int|string The seed, a number unless a broken seed was stored in the response
     */
    protected function getSeed(int $surveyId, $survey = null)
    {
        require_once(App()->basePath . '/libraries/MersenneTwister.php');
        return \ls\mersenne\getSeed($surveyId, $survey);
    }

    /**
     * Extract and normalize keep_codes_order for a question.
     *
     * @param Question $question
     * @return string[]
     */
    public function getKeepCodes(Question $question): array
    {
        return $this->splitCodes($question->getQuestionAttribute('keep_codes_order'));
    }

    /**
     * Split a semicolon-separated list of codes into trimmed, non-empty codes.
     *
     * @param string|null $codesRaw
     * @return string[]
     */
    private function splitCodes($codesRaw): array
    {
        if ($codesRaw === null || trim((string) $codesRaw) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(';', (string) $codesRaw)),
            function ($code) {
                return $code !== '';
            }
        ));
    }

    /**
     * Apply random sorting to grouped answers, respecting keep_codes_order.
     *
     * @param array $groupedItems
     * @param string[] $keepCodes
     * @return array
     */
    private function applyRandomSortingToAnswers(array $groupedItems, array $keepCodes): array
    {
        foreach ($groupedItems as $scaleId => $scaleArray) {
            if (empty($scaleArray)) {
                $groupedItems[$scaleId] = [];
                continue;
            }

            if (empty($keepCodes)) {
                $keys = array_keys($scaleArray);
                shuffle($keys);

                $sortedItems = [];
                foreach ($keys as $key) {
                    $sortedItems[] = $scaleArray[$key];
                }
                $groupedItems[$scaleId] = $sortedItems;
                continue;
            }

            $fixedByIndex = [];
            $floating = [];
            foreach ($scaleArray as $index => $answer) {
                if (in_array($answer->code, $keepCodes, true)) {
                    $fixedByIndex[$index] = $answer;
                } else {
                    $floating[] = $answer;
                }
            }

            if (!empty($floating)) {
                shuffle($floating);
            }

            $sortedItems = [];
            $floatingIndex = 0;
            $total = count($scaleArray);
            for ($i = 0; $i < $total; $i++) {
                if (array_key_exists($i, $fixedByIndex)) {
                    $sortedItems[] = $fixedByIndex[$i];
                } else {
                    $sortedItems[] = $floating[$floatingIndex++];
                }
            }

            $groupedItems[$scaleId] = $sortedItems;
        }

        return $groupedItems;
    }

    /**
     * Apply random sorting to grouped subquestions, respecting keep_codes_order.
     *
     * @param array $groupedSubquestions The subquestions, grouped by scale ID
     * @param string[] $keepCodes The codes of the subquestions that keep their position
     * @param MersenneTwister $twister The random number generator to shuffle the subquestions with
     * @return array The subquestions in random order, grouped by scale ID
     */
    private function applyRandomSortingToSubquestionGroups(
        array $groupedSubquestions,
        array $keepCodes,
        MersenneTwister $twister
    ): array {
        foreach ($groupedSubquestions as $scaleId => &$scaleArray) {
            if (empty($scaleArray)) {
                $scaleArray = [];
                continue;
            }

            if (empty($keepCodes)) {
                $scaleArray = $twister->shuffle($scaleArray);
                continue;
            }

            $fixedByIndex = [];
            $floating = [];
            foreach ($scaleArray as $index => $subquestion) {
                if (in_array($subquestion->title, $keepCodes, true)) {
                    $fixedByIndex[$index] = $subquestion;
                } else {
                    $floating[] = $subquestion;
                }
            }

            if (!empty($floating)) {
                $floating = $twister->shuffle($floating);
            }

            $sortedSubquestions = [];
            $floatingIndex = 0;
            $total = count($scaleArray);
            for ($i = 0; $i < $total; $i++) {
                if (array_key_exists($i, $fixedByIndex)) {
                    $sortedSubquestions[] = $fixedByIndex[$i];
                } else {
                    $sortedSubquestions[] = $floating[$floatingIndex++];
                }
            }

            $scaleArray = $sortedSubquestions;
        }

        return $groupedSubquestions;
    }
}
