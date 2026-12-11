<?php

namespace LimeSurvey\Models\Services;

use Permission;
use LimeSurvey\Models\Services\SurveyAggregateService\{
    LanguageSettings,
    GeneralSettings,
    UrlParams,
    TemplateConfiguration
};
use LimeSurvey\Models\Services\Proxy\ProxyExpressionManager;
use LimeSurvey\Models\Services\Exception\{
    PersistErrorException,
    NotFoundException,
    PermissionDeniedException
};

/**
 * Survey Aggregate Service
 *
 * Service class for updating survey settings.
 *
 * Dependencies are injected to enable mocking.
 */
class SurveyAggregateService
{
    private LanguageSettings $languageSettings;
    private GeneralSettings $generalSettings;
    private UrlParams $urlParams;
    private ProxyExpressionManager $proxyExpressionManager;
    private TemplateConfiguration $templateConfiguration;
    private Permission $modelPermission;
    private $restMode = false;
    private SurveyActivate $surveyActivate;
    private SurveyDeactivate $surveyDeactivate;

    public function __construct(
        LanguageSettings $languageSettings,
        GeneralSettings $generalSettings,
        UrlParams $urlParams,
        ProxyExpressionManager $proxyExpressionManager,
        TemplateConfiguration $templateConfiguration,
        Permission $modelPermission,
        SurveyActivate $surveyActivate,
        SurveyDeactivate $surveyDeactivate
    ) {
        $this->languageSettings = $languageSettings;
        $this->generalSettings = $generalSettings;
        $this->urlParams = $urlParams;
        $this->proxyExpressionManager = $proxyExpressionManager;
        $this->templateConfiguration = $templateConfiguration;
        $this->modelPermission = $modelPermission;
        $this->surveyActivate = $surveyActivate;
        $this->surveyDeactivate = $surveyDeactivate;
    }

    /**
     * Set REST Mode
     *
     * In rest mode we have different expectations about data formats.
     * For example datetime objects inputs/output
     * as UTC JSON format Y-m-d\TH:i:s.000\Z.
     *
     * @param bool $restMode
     */
    public function setRestMode($restMode)
    {
        $this->restMode = (bool)$restMode;
        $this->generalSettings->setRestMode($this->restMode);
    }

    public function getRestMode()
    {
        return $this->restMode;
    }

    /**
     * Saves the survey's general settings, and its language settings when the
     * input contains any, then refreshes the expression and theme caches.
     *
     * @param int $surveyId The survey to update.
     * @param array $input The changed settings, with language settings keyed by language code.
     * @return array The meta data of the general settings update.
     * @throws NotFoundException If the survey doesn't exist.
     * @throws PermissionDeniedException If the user may not change the settings or the texts in the input.
     * @throws PersistErrorException If saving fails.
     */
    public function update($surveyId, $input)
    {
        // Only language settings need the survey text elements permission
        if ($this->languageSettings->hasLanguageSettingsData($surveyId, $input)) {
            $this->languageSettings->update(
                $surveyId,
                $input
            );
        }

        $meta = $this->generalSettings->update(
            $surveyId,
            $input
        );

        if (!empty($input['url_params'])) {
            $this->urlParams->update(
                $surveyId,
                $input['url_params']
            );
        }

        $this->proxyExpressionManager
            ->reset($surveyId);

        $this->templateConfiguration
            ->update($surveyId);

        return $meta;
    }

    public function checkSurveySettingsUpdatePermission($surveyId)
    {
        $hasPermission = $this->modelPermission->hasSurveyPermission(
            $surveyId,
            'surveysettings',
            'update'
        );
        if (!$hasPermission) {
            throw new PermissionDeniedException(
                'Permission denied'
            );
        }
    }

    /**
     * Activate
     *
     * @param int $surveyId
     * @param array $input
     * @return array
     */
    public function activate($surveyId, $input)
    {
        return $this->surveyActivate->activate($surveyId, $input);
    }

    /**
     * Deactivate
     *
     * @param int $surveyId
     * @param array $input
     * @return array
     */
    public function deactivate($surveyId, $input)
    {
        return $this->surveyDeactivate->deactivate($surveyId, $input);
    }

    /**
     * Marks a survey as expired
     * @param mixed $surveyId
     */
    public function expire($surveyId)
    {
        return $this->surveyDeactivate->expire($surveyId);
    }
}
