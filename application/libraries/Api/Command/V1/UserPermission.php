<?php

namespace LimeSurvey\Api\Command\V1;

use Permission;
use LimeSurvey\Api\Command\{CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory};
use LimeSurvey\Api\Command\V1\Transformer\Output\TransformerOutputUserPermissions;
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;

class UserPermission implements CommandInterface
{
    use AuthPermissionTrait;

    protected Permission $permission;
    protected TransformerOutputUserPermissions $transformOutputUserPermissions;
    protected ResponseFactory $responseFactory;

    /**
     * Creates the user permission command.
     *
     * @param Permission $permission The permission model used for the lookups.
     * @param TransformerOutputUserPermissions $transformOutputUserPermissions Transforms the user's permission rows for the response.
     * @param ResponseFactory $responseFactory Builds the command response.
     */
    public function __construct(
        Permission $permission,
        TransformerOutputUserPermissions $transformOutputUserPermissions,
        ResponseFactory $responseFactory
    ) {
        $this->permission = $permission;
        $this->transformOutputUserPermissions = $transformOutputUserPermissions;
        $this->responseFactory = $responseFactory;
    }

    /**
     * Returns the current user's permissions, plus the effective permissions on a survey when a surveyId is given.
     *
     * @param Request $request The request, optionally with a surveyId.
     * @return Response The success response with the permissions.
     */
    public function run(Request $request)
    {
        $userId = App()->user->getId();

        $permissions = $this->permission->getPermissions($userId);
        $responseData = $this->transformOutputUserPermissions->transform($permissions);

        $surveyId = (int) $request->getData('surveyId');
        if ($surveyId > 0) {
            $responseData['effective'] = $this->getEffectiveSurveyPermissions($surveyId);
        }

        return $this->responseFactory
            ->makeSuccess(['permissions' => $responseData]);
    }

    /**
     * Resolves the current user's effective permissions on a survey, including
     * owner, global and survey group inheritance.
     *
     * The survey-level "Survey" permission has no update right. The editor
     * locks each area by the permission the server checks for it:
     * surveyContentUpdate/Create/Delete (questions, groups, conditions),
     * surveySettingsUpdate (survey settings), surveyLocaleUpdate (survey texts)
     * and themeOptionsUpdate (survey settings or global theme update).
     * surveyUpdate is true when the user has one of the survey-level update
     * rights; the global theme right alone doesn't count. tokensCreate and
     * tokensDelete are needed to switch the access mode. participantsAccess
     * opens the participant list page, with the rights that page accepts.
     *
     * The export and import flags match the checks of the classic export and the
     * survey import: Exporting the structure needs survey content export, the
     * archive also needs response export (and participant export with a
     * participant table), importing creates a survey (global survey create).
     *
     * surveyActivation is the right to activate and deactivate the survey, which
     * the server checks on its own, independent of surveyUpdate. responsesList
     * lists the responses, responsesExport exports them, responsesDelete
     * deletes them, statisticsRead opens the results overview and the statistics.
     *
     * @param int $surveyId The survey to resolve the permissions for.
     * @return array<string, bool> The flags surveyRead, surveyUpdate, the area flags, tokensCreate,
     *   tokensDelete, participantsAccess, responsesRead, responsesUpdate, responsesList, responsesExport,
     *   responsesDelete, statisticsRead, responsesCreate, surveyActivation, surveyExport, surveyArchiveExport
     *   and surveyCreate.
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
            'surveyExport' => $can('surveycontent', 'export'),
            'surveyArchiveExport' => $can('surveycontent', 'export')
                && $can('responses', 'export')
                && (!$this->surveyHasTokensTable($surveyId) || $can('tokens', 'export')),
            'surveyCreate' => $this->permission->hasGlobalPermission('surveys', 'create'),
        ];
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
