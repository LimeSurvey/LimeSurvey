<?php

namespace LimeSurvey\Api\Command\V1;

use Permission;
use LimeSurvey\Api\Command\{CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory};
use LimeSurvey\Api\Command\V1\Transformer\Output\TransformerOutputUserPermissions;
use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyPermissionsFingerprint;
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;
use LimeSurvey\Models\Services\LabelSetService;

class UserPermission implements CommandInterface
{
    use AuthPermissionTrait;

    protected Permission $permission;
    protected TransformerOutputUserPermissions $transformOutputUserPermissions;
    protected ResponseFactory $responseFactory;
    protected SurveyPermissionsFingerprint $surveyPermissionsFingerprint;
    protected LabelSetService $labelSetService;

    /**
     * Creates the user permission command.
     *
     * @param Permission $permission The permission model used for the lookups.
     * @param TransformerOutputUserPermissions $transformOutputUserPermissions Transforms the permission rows.
     * @param ResponseFactory $responseFactory Builds the command response.
     * @param SurveyPermissionsFingerprint $surveyPermissionsFingerprint Fingerprints the returned survey permissions.
     * @param LabelSetService $labelSetService Tells whether the user may overwrite a label set.
     */
    public function __construct(
        Permission $permission,
        TransformerOutputUserPermissions $transformOutputUserPermissions,
        ResponseFactory $responseFactory,
        SurveyPermissionsFingerprint $surveyPermissionsFingerprint,
        LabelSetService $labelSetService
    ) {
        $this->permission = $permission;
        $this->transformOutputUserPermissions = $transformOutputUserPermissions;
        $this->responseFactory = $responseFactory;
        $this->surveyPermissionsFingerprint = $surveyPermissionsFingerprint;
        $this->labelSetService = $labelSetService;
    }

    /**
     * Returns the current user's permissions, plus the effective survey and label set permissions when a
     * surveyId is given. With a survey, the answer also carries the fingerprint of the survey permissions, the
     * same one the survey detail sends: The editor compares the fingerprints of its survey checks with it, so it
     * also notices a change made before its first survey check.
     *
     * @param Request $request The request, optionally with a surveyId.
     * @return Response The success response with the permissions, and with a survey their fingerprint.
     */
    public function run(Request $request)
    {
        $userId = App()->user->getId();

        $permissions = $this->permission->getPermissions($userId);
        $responseData = $this->transformOutputUserPermissions->transform($permissions);

        $result = [];
        $surveyId = (int) $request->getData('surveyId');
        if ($surveyId > 0) {
            // Before the permissions: A change in between is then reported by the next survey check
            $survey = $this->findSurvey($surveyId);
            if ($survey) {
                $result['permissionsHash'] = $this->surveyPermissionsFingerprint->get($survey, (int) $userId);
            }
            $responseData['effective'] = array_merge(
                $this->getEffectiveSurveyPermissions($surveyId),
                $this->getEffectiveLabelSetPermissions()
            );
        }

        return $this->responseFactory
            ->makeSuccess(['permissions' => $responseData] + $result);
    }

    /**
     * Whether the user may save the question editor's answers as a new label set,
     * or overwrite at least one existing label set.
     *
     * Update rights can also be granted per label set, and the global right is no use without
     * a set to overwrite, so the sets are checked as well: In one query, without asking
     * permission plugins per set, as this runs on every editor load (see
     * LabelSetService::hasUpdatableLabelSet()).
     *
     * @return array<string, bool> "labelSetsCreate" and "labelSetsUpdate", true when the user may do it
     */
    private function getEffectiveLabelSetPermissions(): array
    {
        return [
            'labelSetsCreate' => $this->permission->hasGlobalPermission('labelsets', 'create'),
            'labelSetsUpdate' => $this->labelSetService->hasUpdatableLabelSet(),
        ];
    }

    /**
     * Finds a survey.
     *
     * @param int $surveyId The survey to find.
     * @return \Survey|null The survey, or null if it doesn't exist.
     */
    protected function findSurvey(int $surveyId): ?\Survey
    {
        return \Survey::model()->findByPk($surveyId);
    }

    /**
     * Resolves the current user's effective permissions on a survey, including
     * owner, global and survey group inheritance. The editor locks each area
     * (content, settings, texts, theme options, activation, participants,
     * responses, export) by the permission the server checks for it.
     *
     * @param int $surveyId The survey to resolve the permissions for.
     * @return array<string, mixed> The permission flags, by name, and under
     *     surveyPermissions each survey permission by action.
     */
    private function getEffectiveSurveyPermissions(int $surveyId): array
    {
        $can = fn(string $permission, string $crud): bool =>
            $this->permission->hasSurveyPermission($surveyId, $permission, $crud);

        $contentUpdate = $can('surveycontent', 'update');
        $settingsUpdate = $can('surveysettings', 'update');
        $localeUpdate = $can('surveylocale', 'update');
        $themeOptionsUpdate = $settingsUpdate
            || $this->permission->hasGlobalPermission('templates', 'update');

        return [
            'surveyRead' => $can('survey', 'read'),
            // Survey rights only: The global theme right alone doesn't open a survey
            'surveyUpdate' => $contentUpdate || $settingsUpdate || $localeUpdate,
            'surveyContentUpdate' => $contentUpdate,
            // Saving question scripts, like the classic question editor
            'scriptUpdate' => $contentUpdate && App()->user->isScriptUpdateAllowed(),
            'surveyContentCreate' => $can('surveycontent', 'create'),
            'surveyContentDelete' => $can('surveycontent', 'delete'),
            'surveySettingsUpdate' => $settingsUpdate,
            'surveyLocaleUpdate' => $localeUpdate,
            'themeOptionsUpdate' => $themeOptionsUpdate,
            'tokensCreate' => $can('tokens', 'create'),
            'tokensDelete' => $can('tokens', 'delete'),
            // The same rights as the classic participant list page
            'participantsAccess' => $settingsUpdate
                || $can('tokens', 'read')
                || $can('tokens', 'create')
                || $can('tokens', 'update')
                || $can('tokens', 'export')
                || $can('tokens', 'import'),
            'responsesRead' => $can('responses', 'read')
                || $can('responses', 'update')
                || $can('statistics', 'read'),
            'responsesUpdate' => $can('responses', 'update'),
            // The responses list itself, unlike responsesRead
            'responsesList' => $can('responses', 'read'),
            'responsesExport' => $can('responses', 'export'),
            'responsesDelete' => $can('responses', 'delete'),
            // The results overview and the statistics
            'statisticsRead' => $can('statistics', 'read'),
            // Keeping the archived responses on activation restores them
            'responsesCreate' => $can('responses', 'create'),
            'surveyActivation' => $can('surveyactivation', 'update'),
            // Importing texts into the survey, e.g. translation files
            'surveyContentImport' => $can('surveycontent', 'import'),
            'surveyExport' => $can('surveycontent', 'export'),
            'surveyArchiveExport' => $can('surveycontent', 'export')
                && $can('responses', 'export')
                && (!$this->surveyHasTokensTable($surveyId) || $can('tokens', 'export')),
            'surveyCreate' => $this->permission->hasGlobalPermission('surveys', 'create'),
            // For pages without a classic menu entry, e.g. the quick translations
            'surveyPermissions' => $this->getSurveyPermissionsByAction($can),
        ];
    }

    /**
     * Resolves each survey permission by action, e.g. translations read, so
     * the editor can show pages without a classic menu entry by the
     * permission the classic editor checks for them.
     *
     * @param callable(string, string): bool $can Resolves a survey permission.
     * @return array<string, array<string, bool>> The actions of each survey
     *     permission; actions a permission doesn't have are not granted.
     */
    private function getSurveyPermissionsByAction(callable $can): array
    {
        $actions = ['create', 'read', 'update', 'delete', 'import', 'export'];
        $permissions = [];
        foreach (Permission::getSurveyBasePermissions() as $name => $data) {
            foreach ($actions as $action) {
                $permissions[$name][$action] = !empty($data[$action]) && $can($name, $action);
            }
        }
        return $permissions;
    }

    /**
     * Returns whether the survey has a participant table.
     *
     * @param int $surveyId The survey to check.
     * @return bool Whether the survey exists and has a participant table.
     */
    protected function surveyHasTokensTable(int $surveyId): bool
    {
        $survey = \Survey::model()->findByPk($surveyId);
        return $survey && $survey->hasTokensTable;
    }
}
