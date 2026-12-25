<?php

namespace LimeSurvey\Models\Services;

use CDbException;
use InvalidArgumentException;
use LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\FilterPatcher;
use LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\ResponseMappingTrait;
use LimeSurvey\Libraries\Api\Command\V1\Transformer\Output\TransformerOutputSurveyResponses;
use LimeSurvey\Models\Services\Export\ExportAnswerFormatter;
use LimeSurvey\Models\Services\Export\ExportWriterInterface;
use LimeSurvey\Models\Services\Export\CsvExportWriter;
use LimeSurvey\Models\Services\Export\HtmlExportWriter;
use LimeSurvey\Models\Services\SurveyAnswerCache;
use RuntimeException;
use Survey;
use SurveyDynamic;
use Yii;

/**
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) */
class ExportSurveyResultsService
{
    use ResponseMappingTrait;

    private const META_COLUMN_MAP = [
        'id'            => ['key' => 'id',             'header' => 'Response ID'],
        'submitdate'    => ['key' => 'submitDate',     'header' => 'Date submitted'],
        'lastpage'      => ['key' => 'lastPage',       'header' => 'Last page'],
        'startlanguage' => ['key' => 'language',       'header' => 'Start language'],
        'seed'          => ['key' => 'seed',            'header' => 'Seed'],
        'token'         => ['key' => 'token',           'header' => 'Token'],
        'startdate'     => ['key' => 'startDate',      'header' => 'Date started'],
        'datestamp'     => ['key' => 'dateLastAction',  'header' => 'Date last action'],
        'ipaddr'        => ['key' => 'ipAddr',         'header' => 'IP address'],
        'refurl'        => ['key' => 'refUrl',         'header' => 'Referrer URL'],
    ];

    /** Prefix of the participant field keys, so they can't clash with response field names. */
    private const PARTICIPANT_KEY_PREFIX = 'participant_';

    protected $supportedExportTypes = ['csv', 'html'];

    /**
     * @var Survey Injected model instance used for querying.
     */
    protected $survey;

    /**
     * @var Survey|null The loaded survey instance for the current export.
     */
    protected $loadedSurvey;

    /**
     * @var SurveyAnswerCache
     */
    protected $answerCache;

    /**
     * @var FilterPatcher
     */
    protected $responseFilterPatcher;

    /**
     * @var TransformerOutputSurveyResponses
     */
    protected $transformerOutputSurveyResponses;

    /**
     * @var ExportAnswerFormatter
     */
    protected $answerFormatter;

    /** @var string|null Language code for the export. Defaults to survey base language. */
    protected $language;

    /** @var string Output mode: 'memory' or 'file'. */
    protected $outputMode = 'memory';

    /** @var int Number of responses to fetch per chunk. */
    protected $chunkSize = 500;

    /** @var string[] Names of the encrypted response columns of the exported survey. */
    protected $encryptedAttributes = [];

    /** @var string 'long' for full translated answers, 'short' for raw answer codes. */
    protected $answerFormat = 'long';

    /** @var string CSV field separator character. */
    protected $csvSeparator = ',';

    /** @var array Filters used to scope which responses get exported. */
    protected $filters = [];

    /** @var \CDbCriteria|null Criteria the caller resolved, used instead of $filters. */
    protected $filterCriteria = null;

    /** @var string[] Participant table columns added after the questions, e.g. firstname or attribute_1. */
    protected $participantFields = [];

    /**
     * ExportSurveyResultsService constructor.
     *
     * @param Survey $survey
     * @param FilterPatcher $responseFilterPatcher
     * @param TransformerOutputSurveyResponses $transformerOutputSurveyResponses
     * @param ExportAnswerFormatter $answerFormatter
     * @param SurveyAnswerCache $answerCache
     */
    public function __construct(
        Survey $survey,
        FilterPatcher $responseFilterPatcher,
        TransformerOutputSurveyResponses $transformerOutputSurveyResponses,
        ExportAnswerFormatter $answerFormatter,
        SurveyAnswerCache $answerCache
    ) {
        $this->survey = $survey;
        $this->responseFilterPatcher = $responseFilterPatcher;
        $this->transformerOutputSurveyResponses = $transformerOutputSurveyResponses;
        $this->answerFormatter = $answerFormatter;
        $this->answerCache = $answerCache;
    }

    /**
     * @param string|null $language
     * @return $this
     */
    public function setLanguage($language)
    {
        $this->language = $language;
        return $this;
    }

    /**
     * @return string|null
     */
    public function getLanguage()
    {
        return $this->language;
    }

    /**
     * @param string $outputMode 'memory' or 'file'
     * @return $this
     */
    public function setOutputMode($outputMode)
    {
        $this->outputMode = $outputMode;
        return $this;
    }

    /**
     * @return string
     */
    public function getOutputMode()
    {
        return $this->outputMode;
    }

    /**
     * @param int $chunkSize
     * @return $this
     */
    public function setChunkSize($chunkSize)
    {
        if (!is_int($chunkSize) || $chunkSize <= 0) {
            throw new InvalidArgumentException("Invalid chunkSize: must be a positive integer, got: " . var_export($chunkSize, true));
        }
        $this->chunkSize = $chunkSize;
        return $this;
    }

    /**
     * @return int
     */
    public function getChunkSize()
    {
        return $this->chunkSize;
    }

    /**
     * @param string $answerFormat 'long' or 'short'
     * @return $this
     */
    public function setAnswerFormat($answerFormat)
    {
        $this->answerFormat = $answerFormat;
        return $this;
    }

    /**
     * @return string
     */
    public function getAnswerFormat()
    {
        return $this->answerFormat;
    }

    /**
     * @param string $csvSeparator
     * @return $this
     */
    public function setCsvSeparator($csvSeparator)
    {
        $this->csvSeparator = $csvSeparator;
        return $this;
    }

    /**
     * @return string
     */
    public function getCsvSeparator()
    {
        return $this->csvSeparator;
    }

    /**
     * @param array $filters Same filter format as the responses list endpoint
     * @return $this
     */
    public function setFilters(array $filters)
    {
        $this->filters = $filters;
        return $this;
    }

    /**
     * The condition-designer filter is resolved against the survey field map,
     * which this service does not have, so the caller passes the criteria.
     *
     * @param \CDbCriteria|null $criteria
     * @return $this
     */
    public function setFilterCriteria($criteria)
    {
        $this->filterCriteria = $criteria;
        return $this;
    }

    /**
     * Sets the participant table columns that are exported after the questions.
     * The caller has to check that the survey has participant data the user may read.
     *
     * @param string[] $participantFields Column names, e.g. firstname, email or attribute_1
     * @return $this
     */
    public function setParticipantFields(array $participantFields)
    {
        $this->participantFields = array_values($participantFields);
        return $this;
    }

    /**
     * Export survey responses to the specified format.
     *
     * @param int $surveyId The survey ID
     * @param string $exportType The export format (csv, html)
     * @return array Export result with content/filePath and metadata
     * @throws InvalidArgumentException If the export type is not supported
     * @throws RuntimeException If survey is not found or responses cannot be fetched
     */
    public function exportResponses(
        $surveyId,
        $exportType
    ) {
        if (!in_array($exportType, $this->supportedExportTypes)) {
            throw new InvalidArgumentException("Unsupported export type: $exportType");
        }

        // Fetch the survey
        $survey = $this->survey->findByPk($surveyId);
        if ($survey === null) {
            throw new RuntimeException("Survey not found: $surveyId");
        }
        $this->loadedSurvey = $survey;

        // Use configured language or default to survey language
        $language = $this->language ?? $survey->language;

        // Prepare metadata
        $metadata = [
            'surveyId' => $surveyId,
            'language' => $language,
            'exportType' => $exportType,
            'outputMode' => $this->outputMode,
            'csvSeparator' => $this->csvSeparator,
        ];

        // Export responses using chunked writing
        return $this->exportResponsesInChunks($surveyId, $exportType, $metadata);
    }

    /**
     * Export survey responses in chunks, writing directly to the export writer.
     *
     * @param int $surveyId
     * @param string $exportType
     * @param array $metadata
     * @return array Export result from the writer
     * @throws RuntimeException If responses cannot be fetched
     */
    protected function exportResponsesInChunks($surveyId, $exportType, array $metadata)
    {
        $language = $metadata['language'] ?? $this->loadedSurvey->language;
        // gT() calls (headers, Yes/No labels) follow the app language
        App()->setLanguage($language);

        // Generate field map for questions (do this once)
        // force_refresh = true to bypass stale session-cached field maps
        $fieldMap = createFieldMap($this->loadedSurvey, 'full', true, false, $language);
        $this->encryptedAttributes = array_keys(array_filter($fieldMap, function ($field) {
            return ($field['encrypted'] ?? 'N') === 'Y';
        }));
        $this->transformerOutputSurveyResponses->fieldMap = $this->expandRankingFieldMap($fieldMap);

        // Pre-cache token table existence for the transformer
        $this->transformerOutputSurveyResponses->hasTokenTable =
            tableExists('tokens_' . $surveyId);

        // Pre-load answer data for list/array/ranking question types
        $this->answerFormatter->loadAnswers($surveyId, $language);

        // Get question field map (do this once)
        $surveyQuestions = $this->getQuestionFieldMap();

        // Add timing columns if enabled
        $hasTimings = $this->loadedSurvey->savetimings == "Y"
            && (tableExists("survey_{$surveyId}_timings") || tableExists("timings_{$surveyId}"));
        $timingFieldKeys = [];
        if ($hasTimings) {
            $timingFieldMap = $this->getTimingFieldMap($metadata['language'] ?? null);
            $surveyQuestions = $surveyQuestions + $timingFieldMap;
            $timingFieldKeys = array_keys($timingFieldMap);
        }

        $participantFieldMap = $this->getParticipantFieldMap();
        $participantColumns = array_column($participantFieldMap, 'fieldname');
        $surveyQuestions = $surveyQuestions + $participantFieldMap;

        // Compute active meta columns from fieldMap
        $metaColumns = [];
        foreach (self::META_COLUMN_MAP as $fieldMapKey => $meta) {
            if (isset($this->transformerOutputSurveyResponses->fieldMap[$fieldMapKey])) {
                $meta['header'] = gT($meta['header']);
                $metaColumns[] = $meta;
            }
        }
        $metadata['metaColumns'] = $metaColumns;

        $writer = $this->getExportWriter($exportType);
        $writer->init($surveyQuestions, $metadata);

        $filterCriteria = $this->buildFilterCriteria((int) $surveyId);
        $totalCount = $this->getTotalResponseCount($surveyId, $filterCriteria);
        $model = SurveyDynamic::model($surveyId);

        for ($offset = 0; $offset < $totalCount; $offset += $this->chunkSize) {
            $chunk = $this->fetchResponseChunkDirect($model, $offset, $this->chunkSize, $filterCriteria);

            $timingsData = [];
            if ($hasTimings) {
                $timingsData = $this->fetchTimingsForChunk($surveyId, $chunk);
            }

            $processedChunk = $this->processResponseChunk(
                $chunk,
                $surveyQuestions,
                $timingsData,
                $timingFieldKeys
            );
            if ($participantColumns !== []) {
                $this->mergeParticipantData(
                    $processedChunk,
                    $participantColumns,
                    $this->fetchParticipantsForChunk($surveyId, $chunk, $participantColumns)
                );
            }
            $writer->writeChunk($processedChunk, $surveyQuestions);
            unset($chunk, $processedChunk, $timingsData);
        }

        return $writer->finalize();
    }

    /**
     * Removes each ranking question's base fieldmap entry ("Q{qid}", the JSON
     * array of ranked subquestion codes) so it is not exported as a column of
     * its own, and registers it with the transformer, which folds its value
     * out into the question's per-rank fieldmap entries ("Q{qid}_S{sqid}") —
     * one column per rank like in LimeSurvey 6.
     *
     * @param array $fieldMap
     * @return array
     */
    private function expandRankingFieldMap(array $fieldMap)
    {
        $rankingFields = [];
        foreach ($fieldMap as $fieldName => $field) {
            if (($field['type'] ?? null) !== \Question::QT_R_RANKING || ($field['suffix'] ?? '') === '') {
                continue;
            }
            $baseFieldName = 'Q' . $field['qid'];
            $rankingFields[$baseFieldName]['ranks'][$fieldName] = (int) $field['aid'];
        }
        foreach (array_keys($rankingFields) as $baseFieldName) {
            $rankingFields[$baseFieldName] += [
                'qid' => $fieldMap[$baseFieldName]['qid'],
                'gid' => $fieldMap[$baseFieldName]['gid'],
                'sid' => $fieldMap[$baseFieldName]['sid'],
            ];
            unset($fieldMap[$baseFieldName]);
        }
        $this->transformerOutputSurveyResponses->rankingFields = $rankingFields;
        return $fieldMap;
    }

    /**
     * @param array $filters
     * @param array $validColumns Real response table columns
     * @throws InvalidArgumentException If a filter is malformed or unsupported
     */
    public function validateFilters(array $filters, array $validColumns)
    {
        $this->responseFilterPatcher->validate(
            $filters,
            $this->transformerOutputSurveyResponses->getDataMap(),
            $validColumns
        );
    }

    /**
     * Builds the filter criteria using the same FilterPatcher the responses list uses.
     *
     * @param int|null $surveyId The exported survey, so contain filters on
     *   encrypted columns match the decrypted answers like the responses list.
     *   Null when unknown: Every column is then searched as stored.
     * @return \LSDbCriteria|null Null when there are no filters
     */
    public function buildFilterCriteria(?int $surveyId = null)
    {
        $criteria = null;

        if (!empty($this->filters)) {
            $dataMap = $this->transformerOutputSurveyResponses->getDataMap();
            $sort = new \CSort();
            $criteria = new \LSDbCriteria();
            $this->responseFilterPatcher->apply(
                ['filters' => $this->filters],
                $criteria,
                $sort,
                $dataMap,
                [],
                $surveyId
            );
        }

        if ($this->filterCriteria === null) {
            return $criteria;
        }

        if ($criteria === null) {
            return $this->filterCriteria;
        }

        $criteria->mergeWith($this->filterCriteria);

        return $criteria;
    }

    /**
     * Get the total number of responses for a survey.
     *
     * @param int $surveyId
     * @param \CDbCriteria|null $filterCriteria
     * @return int
     * @throws RuntimeException
     */
    protected function getTotalResponseCount($surveyId, $filterCriteria = null)
    {
        $model = SurveyDynamic::model($surveyId);
        try {
            return (int) $model->count($filterCriteria);
        } catch (CDbException $e) {
            Yii::log($e->getMessage(), 'error', 'application.api.export');
            throw new RuntimeException('Unable to get response count');
        }
    }

    /**
     * Fetch a chunk of responses directly using CDbCriteria.
     *
     * @param SurveyDynamic $model
     * @param int $offset
     * @param int $limit
     * @param \CDbCriteria|null $filterCriteria
     * @return SurveyDynamic[]
     * @throws RuntimeException
     */
    protected function fetchResponseChunkDirect($model, $offset, $limit, $filterCriteria = null)
    {
        $criteria = new \CDbCriteria();
        $criteria->order = $model->primaryKey() . ' ASC';
        $criteria->limit = $limit;
        $criteria->offset = $offset;

        if ($filterCriteria !== null) {
            $criteria->mergeWith($filterCriteria);
        }

        try {
            return $model->findAll($criteria);
        } catch (CDbException $e) {
            Yii::log($e->getMessage(), 'error', 'application.api.export');
            throw new RuntimeException('Unable to fetch survey responses');
        }
    }

    /**
     * Process a chunk of SurveyDynamic responses through the transformer,
     * override dates with raw values, format answers, and merge timing data.
     *
     * @param array $chunk Array of SurveyDynamic objects
     * @param array $surveyQuestions The survey questions field map
     * @param array $timingsData Timing data indexed by response ID
     * @param array $timingFieldKeys Array of timing field keys
     * @return array Processed responses ready for the writer
     */
    protected function processResponseChunk(
        array $chunk,
        array $surveyQuestions,
        array $timingsData = [],
        array $timingFieldKeys = []
    ) {
        $this->decryptResponses($chunk);
        $transformedResponses = $this->transformerOutputSurveyResponses->transform(
            $chunk,
            ['survey' => $this->loadedSurvey]
        );

        foreach ($transformedResponses as $index => &$response) {
            if (isset($chunk[$index]) && $chunk[$index] instanceof SurveyDynamic) {
                $this->overrideDateFields($response, $chunk[$index]->attributes);
            }

            if (isset($response['answers'])) {
                foreach ($response['answers'] as &$answer) {
                    $key = $answer['key'] ?? null;
                    if ($key !== null && isset($surveyQuestions[$key])) {
                        $question = $surveyQuestions[$key];
                        $answer['qid'] = $question['qid'];
                        if ($this->answerFormat === 'long') {
                            $answer['value'] = $this->answerFormatter->formatFullAnswer(
                                $answer['value'],
                                $question['type'] ?? null,
                                $key,
                                $question['qid']
                            );
                        }
                    }
                }
                $this->mergeTimingData($response, $timingsData, $timingFieldKeys);
            }
        }

        return $transformedResponses;
    }

    /**
     * Decrypts the encrypted response columns of a chunk of responses in place,
     * so encrypted answers are exported as plain values.
     *
     * @param SurveyDynamic[] $chunk
     * @return void
     */
    private function decryptResponses(array $chunk)
    {
        foreach ($chunk as $response) {
            foreach ($this->encryptedAttributes as $attribute) {
                if (!$response->hasAttribute($attribute)) {
                    continue;
                }
                $value = $response->getAttribute($attribute);
                if ($value !== null && $value !== '') {
                    $response->setAttribute($attribute, \LSActiveRecord::decryptSingle($value));
                }
            }
        }
    }

    /**
     * Override date fields with raw DB values (bypass ISO 8601 formatting)
     * and merge any missing raw attributes into the response.
     *
     * @param array $response
     * @param array $rawAttributes
     */
    private function overrideDateFields(array &$response, array $rawAttributes)
    {
        $dummyDate = '1980-01-01 00:00:00';

        foreach ($rawAttributes as $key => $value) {
            if (!isset($response[$key])) {
                $response[$key] = $value;
            }
        }

        $rawSubmitDate = $rawAttributes['submitdate'] ?? null;
        $response['submitDate'] = ($rawSubmitDate === $dummyDate) ? null : $rawSubmitDate;

        $rawStartDate = $rawAttributes['startdate'] ?? null;
        $response['startDate'] = ($rawStartDate === $dummyDate) ? null : $rawStartDate;

        $rawDatestamp = $rawAttributes['datestamp'] ?? null;
        $response['dateLastAction'] = ($rawDatestamp === $dummyDate) ? null : $rawDatestamp;
    }

    /**
     * Merge timing data into the response's answers array.
     *
     * @param array $response
     * @param array $timingsData Timing data indexed by response ID
     * @param array $timingFieldKeys
     */
    private function mergeTimingData(array &$response, array $timingsData, array $timingFieldKeys)
    {
        if (empty($timingsData)) {
            return;
        }
        $responseId = $response['id'];
        if (!isset($timingsData[$responseId])) {
            return;
        }
        $timingRow = $timingsData[$responseId];
        foreach ($timingFieldKeys as $fieldKey) {
            $response['answers'][$fieldKey] = [
                'key' => $fieldKey,
                'value' => $timingRow[$fieldKey] ?? '',
            ];
        }
    }

    /**
     * Generate timing field map entries for export headers and data mapping.
     *
     * @param string|null $language
     * @return array Timing field map keyed by field name
     */
    protected function getTimingFieldMap($language = null)
    {
        $surveyId = $this->loadedSurvey->sid;
        $timingsFieldMap = createTimingsFieldMap(
            $surveyId,
            'full',
            true,
            false,
            $language ?? $this->loadedSurvey->language
        );

        $result = [];
        foreach ($timingsFieldMap as $key => $field) {
            $result[$key] = [
                'fieldname' => $field['fieldname'],
                'gid' => $field['gid'] ?? '',
                'qid' => $field['qid'] ?? '',
                'aid' => $field['aid'] ?? '',
                'sqid' => null,
                'scaleid' => null,
                'title' => $field['title'] ?? '',
                'question' => $field['question'] ?? '',
                'subquestion' => null,
                'subquestion1' => null,
                'subquestion2' => null,
                'scale' => null,
                'type' => $field['type'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Builds the field map entries of the selected participant fields, for the
     * export headings. Fields the participant table doesn't have are skipped.
     *
     * @return array Field map entries keyed by the prefixed participant field name, empty without selected fields
     */
    protected function getParticipantFieldMap()
    {
        if ($this->participantFields === []) {
            return [];
        }
        // Called after the app language was set, so the core field names are translated
        $availableFields = getTokenFieldsAndNames($this->loadedSurvey->sid);

        $result = [];
        foreach ($this->participantFields as $fieldName) {
            if (!isset($availableFields[$fieldName])) {
                continue;
            }
            $result[self::PARTICIPANT_KEY_PREFIX . $fieldName] = [
                'fieldname' => $fieldName,
                'gid' => '',
                'qid' => '',
                'aid' => '',
                'sqid' => null,
                'scaleid' => null,
                'title' => $fieldName,
                'question' => $availableFields[$fieldName]['description'] ?? $fieldName,
                'subquestion' => null,
                'subquestion1' => null,
                'subquestion2' => null,
                'scale' => null,
                'type' => null,
            ];
        }

        return $result;
    }

    /**
     * Fetches the participant columns of the participants who gave the
     * responses of a chunk, with one query per chunk.
     *
     * @param int $surveyId The exported survey
     * @param SurveyDynamic[] $chunk The responses of the chunk
     * @param string[] $columns Participant table columns to fetch
     * @return array<string, array> Decrypted participant rows keyed by access code
     */
    protected function fetchParticipantsForChunk($surveyId, array $chunk, array $columns)
    {
        $tokens = [];
        foreach ($chunk as $response) {
            if ($response instanceof SurveyDynamic && $response->hasAttribute('token')) {
                $token = (string) $response->getAttribute('token');
                if ($token !== '') {
                    $tokens[$token] = $token;
                }
            }
        }
        if ($tokens === []) {
            return [];
        }
        $encryptedColumns = array_intersect(
            $columns,
            $this->loadedSurvey->getAllEncryptedAttributes($surveyId, 'TokenDynamic')
        );

        $rows = Yii::app()->db->createCommand()
            ->select(array_merge(['token'], $columns))
            ->from($this->loadedSurvey->tokensTableName)
            ->where(['in', 'token', array_values($tokens)])
            ->order('tid')
            ->queryAll();

        $result = [];
        foreach ($rows as $row) {
            // Of several participants with the same access code, the first one is used, like in the legacy export
            if (isset($result[$row['token']])) {
                continue;
            }
            foreach ($encryptedColumns as $fieldName) {
                if (isset($row[$fieldName]) && $row[$fieldName] !== '') {
                    $row[$fieldName] = \LSActiveRecord::decryptSingle($row[$fieldName]);
                }
            }
            $result[$row['token']] = $row;
        }

        return $result;
    }

    /**
     * Adds the selected participant fields to the answers of the processed responses.
     * Responses without a matching participant get empty values.
     *
     * @param array $responses Processed responses, changed in place
     * @param string[] $columns Participant table columns to add
     * @param array<string, array> $participants Participant rows keyed by access code
     * @return void
     */
    private function mergeParticipantData(array &$responses, array $columns, array $participants)
    {
        foreach ($responses as &$response) {
            $participant = $participants[(string) ($response['token'] ?? '')] ?? [];
            foreach ($columns as $fieldName) {
                $key = self::PARTICIPANT_KEY_PREFIX . $fieldName;
                $response['answers'][$key] = [
                    'key' => $key,
                    'value' => $participant[$fieldName] ?? '',
                ];
            }
        }
    }

    /**
     * Fetch timing data for a chunk of SurveyDynamic response objects.
     *
     * @param int $surveyId
     * @param array $chunk Array of SurveyDynamic objects
     * @return array Timing rows indexed by response ID
     */
    protected function fetchTimingsForChunk($surveyId, array $chunk)
    {
        $ids = [];
        foreach ($chunk as $response) {
            if ($response instanceof SurveyDynamic) {
                $ids[] = $response->id;
            }
        }

        if (empty($ids)) {
            return [];
        }

        $tableName = tableExists("{{timings_{$surveyId}}}") ? "{{timings_{$surveyId}}}" : "{{survey_{$surveyId}_timings}}";
        $rows = \Yii::app()->db->createCommand()
            ->select('*')
            ->from($tableName)
            ->where(['in', 'id', $ids])
            ->queryAll();

        $result = [];
        foreach ($rows as $row) {
            $result[$row['id']] = $row;
        }

        return $result;
    }

    /**
     * Get the appropriate export writer for the given type.
     *
     * @param string $exportType
     * @return ExportWriterInterface
     * @throws InvalidArgumentException
     */
    protected function getExportWriter($exportType): ExportWriterInterface
    {
        switch ($exportType) {
            case 'csv':
                return new CsvExportWriter();
            case 'html':
                return new HtmlExportWriter();
            default:
                throw new InvalidArgumentException("Unsupported export type: $exportType");
        }
    }
}
